<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Changes to the cards of a quiz.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup\local;

use context_module;
use context_user;
use core_text;
use moodle_exception;
use quizaccess_warmup\event\card_event;
use quizaccess_warmup\event\card_created;
use quizaccess_warmup\event\card_deleted;
use quizaccess_warmup\event\card_updated;
use stdClass;

/**
 * Creates, changes, orders, copies and deletes cards.
 *
 * The caller has checked the right to change the warm-up. Every method takes the quiz and looks a card up inside of it, so the
 * number of a card from another quiz finds nothing.
 */
class cards {
    /** Longest text in the large field. Pictures are files and do not count. */
    public const MAX_CONTENT = 60000;
    /** Columns that a copy takes over. */
    private const COPIED = ['type', 'title', 'everytime', 'inpanel', 'content', 'contentformat', 'config'];

    /**
     * Cards of one quiz.
     *
     * @param int $quizid
     * @param context_module $context of this quiz
     */
    public function __construct(
        /** @var int the quiz. */
        private readonly int $quizid,
        /** @var context_module of the quiz. */
        private readonly context_module $context,
    ) {
    }

    /**
     * One card of this quiz.
     *
     * @param int $cardid
     * @return stdClass
     */
    public function get(int $cardid): stdClass {
        global $DB;
        return $DB->get_record('quizaccess_warmup_card', ['id' => $cardid, 'quizid' => $this->quizid], '*', MUST_EXIST);
    }

    /**
     * Stores a card. A new one goes to the end.
     *
     * @param stdClass $card with type and the changed columns; config is an array
     * @return stdClass the stored card
     */
    public function save(stdClass $card): stdClass {
        global $DB, $USER;
        $type = cardtypes::get($card->type);
        if (!$type) {
            throw new moodle_exception('unknowntype', 'quizaccess_warmup');
        }
        $record = (object)array_intersect_key((array)$card, array_flip(self::COPIED));
        $record->title = core_text::substr(trim(fix_utf8($card->title)), 0, 255);
        $record->content = core_text::substr((string)($card->content ?? ''), 0, self::MAX_CONTENT);
        $record->config = json_encode($type->clean((array)($card->config ?? [])) + ['v' => 1], JSON_UNESCAPED_UNICODE);
        $record->everytime = (int)!empty($card->everytime);
        $record->inpanel = (int)(!empty($card->inpanel) && $type::fits_panel());
        $record->usermodified = $USER->id;
        $record->timemodified = time();
        if (empty($card->id)) {
            $this->check_room(1);
            $record->quizid = $this->quizid;
            $record->timecreated = $record->timemodified;
            $record->sortorder = $this->next_place();
            $record->id = $DB->insert_record('quizaccess_warmup_card', $record);
            $this->trigger(card_created::class, $this->get($record->id));
        } else {
            $record->id = $this->get($card->id)->id;
            $DB->update_record('quizaccess_warmup_card', $record);
            $this->trigger(card_updated::class, $this->get($record->id));
        }
        return $this->get($record->id);
    }

    /**
     * Deletes a card with its files and the answers to it.
     *
     * Somebody who is in the middle of the deck goes on with the other cards.
     *
     * @param int $cardid
     */
    public function delete(int $cardid): void {
        global $DB;
        $card = $this->get($cardid);
        $DB->delete_records('quizaccess_warmup_answer', ['cardid' => $card->id]);
        $DB->delete_records('quizaccess_warmup_card', ['id' => $card->id]);
        foreach (['content', 'film'] as $area) {
            get_file_storage()->delete_area_files($this->context->id, 'quizaccess_warmup', $area, $card->id);
        }
        $this->trigger(card_deleted::class, $card);
    }

    /**
     * Puts the cards into a new order. Cards that are missing in the list, because somebody else has just added them, keep their
     * order behind the others. Numbers that do not belong to this quiz are ignored.
     *
     * @param int[] $ids
     */
    public function sort(array $ids): void {
        global $DB;
        $cards = deck::cards($this->quizid);
        $order = array_values(array_unique(array_merge(array_intersect($ids, array_keys($cards)), array_keys($cards))));
        foreach ($order as $place => $id) {
            if ((int)$cards[$id]->sortorder !== $place + 1) {
                $DB->set_field('quizaccess_warmup_card', 'sortorder', $place + 1, ['id' => $id]);
            }
        }
    }

    /**
     * Moves a card by one place.
     *
     * @param int $cardid
     * @param int $by -1 or 1
     */
    public function move(int $cardid, int $by): void {
        $ids = array_keys(deck::cards($this->quizid));
        $from = array_search($this->get($cardid)->id, $ids);
        $to = $from + ($by < 0 ? -1 : 1);
        if (isset($ids[$to])) {
            [$ids[$from], $ids[$to]] = [$ids[$to], $ids[$from]];
            $this->sort($ids);
        }
    }

    /**
     * Makes a second card like this one, right behind it.
     *
     * @param int $cardid
     * @return stdClass the new card
     */
    public function duplicate(int $cardid): stdClass {
        $card = $this->get($cardid);
        $new = $this->copy([$card], $this->context)[0];
        $ids = array_values(array_diff(array_keys(deck::cards($this->quizid)), [$new->id]));
        array_splice($ids, array_search($card->id, $ids) + 1, 0, [$new->id]);
        $this->sort($ids);
        return $new;
    }

    /**
     * Copies cards into this quiz, also from another one. Answers stay behind.
     *
     * @param stdClass[] $cards
     * @param context_module $from where their files are
     * @return stdClass[] the new cards
     */
    public function copy(array $cards, context_module $from): array {
        global $DB, $USER;
        // All or nothing: half of a deck would look like a whole one.
        $this->check_room(count($cards));
        $new = [];
        foreach ($cards as $card) {
            $record = (object)array_intersect_key((array)$card, array_flip(self::COPIED));
            $record->quizid = $this->quizid;
            $record->sortorder = $this->next_place();
            $record->usermodified = $USER->id;
            $record->timecreated = $record->timemodified = time();
            $record->id = $DB->insert_record('quizaccess_warmup_card', $record);
            $this->copy_files($card, $from, $record->id);
            $new[] = $this->get($record->id);
            $this->trigger(card_created::class, end($new));
        }
        return $new;
    }

    /**
     * Copies the files of a card.
     *
     * @param stdClass $card
     * @param context_module $from
     * @param int $newid
     */
    private function copy_files(stdClass $card, context_module $from, int $newid): void {
        $storage = get_file_storage();
        foreach (['content', 'film'] as $area) {
            foreach ($storage->get_area_files($from->id, 'quizaccess_warmup', $area, $card->id, 'id', false) as $file) {
                $storage->create_file_from_storedfile(['contextid' => $this->context->id, 'itemid' => $newid], $file);
            }
        }
    }

    /**
     * How many cards can still be added.
     *
     * @return int
     */
    public function room(): int {
        return max(0, deck::MAX_CARDS - deck::counts($this->quizid)->total);
    }

    /**
     * Refuses more cards than a quiz can have.
     *
     * @param int $count
     */
    private function check_room(int $count): void {
        if ($count > $this->room()) {
            throw new moodle_exception('toomanycards', 'quizaccess_warmup', '', deck::MAX_CARDS);
        }
    }

    /**
     * The place behind the last card.
     *
     * @return int
     */
    private function next_place(): int {
        global $DB;
        return 1 + (int)$DB->get_field('quizaccess_warmup_card', 'MAX(sortorder)', ['quizid' => $this->quizid]);
    }

    /**
     * Writes an entry into the log.
     *
     * @param string $event class of the event
     * @param stdClass $card
     */
    private function trigger(string $event, stdClass $card): void {
        /** @var card_event $event */
        $event::of_card($card, $this->context)->trigger();
    }
}
