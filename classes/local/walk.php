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
 * The way of one person through the cards.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup\local;

use core\clock;
use core\di;
use mod_quiz\quiz_settings;
use stdClass;

/**
 * Decides which cards somebody gets, keeps the place, judges answers and ends the warm-up.
 *
 * Something is stored only while a warm-up is open: not for people who preview the quiz, not during an attempt, and not
 * after the end. Everybody else who may attempt the quiz can still read the cards.
 */
class walk {
    /** @var stdClass checked settings of the quiz. */
    public readonly stdClass $settings;
    /** @var gate where the person stands. */
    public readonly gate $gate;
    /** @var stdClass[]|null cards to go through, by id. */
    private ?array $cards = null;
    /** @var stdClass|null the pass, once it was needed. */
    private ?stdClass $pass = null;

    /**
     * The way of one person.
     *
     * @param quiz_settings $quizobj loaded for this person
     * @param int $userid
     * @param bool $all whether the person looks at all cards, without storing anything
     */
    public function __construct(
        /** @var quiz_settings the quiz. */
        private readonly quiz_settings $quizobj,
        /** @var int the person. */
        private readonly int $userid,
        /** @var bool whether all cards are wanted. */
        private readonly bool $all = false,
    ) {
        $this->settings = settings::of_quiz($quizobj->get_quiz());
        $this->gate = gate::for_user($quizobj, $userid);
    }

    /**
     * Whether the place, the answers and the end are stored.
     *
     * @return bool
     */
    public function stores(): bool {
        return !$this->all && $this->gate->is_open();
    }

    /**
     * Cards in the order of this person. Later attempts get only those that are shown each time.
     *
     * @return stdClass[] by id
     */
    public function cards(): array {
        if ($this->settings->duty === settings::DUTY_OFF) {
            // Teachers can prepare cards while the warm-up is off. Until then nobody reads them or asks for answers.
            return [];
        }
        if ($this->cards === null) {
            $quizid = (int)$this->quizobj->get_quizid();
            if ($this->gate->is_running() && !$this->gate->is_preview()) {
                // While the clock runs, this page is no way around the choice of the teacher.
                return $this->cards = $this->settings->panel ? deck::panel_cards($quizid) : [];
            }
            $this->cards = deck::cards($quizid);
            if ($this->stores() && $this->gate->is_later()) {
                $this->cards = array_filter($this->cards, fn($card) => (bool)$card->everytime);
            }
            if ($this->settings->mixed) {
                // The same order after each reload and on each device, and another one for the neighbour.
                $place = array_map(fn($card) => hash('xxh32', $card->id . '-' . $this->userid), $this->cards);
                uasort($this->cards, fn($a, $b) => [$place[$a->id], $a->id] <=> [$place[$b->id], $b->id]);
            }
        }
        return $this->cards;
    }

    /**
     * The stored pass. It begins when it is asked for.
     *
     * @return stdClass
     */
    public function pass(): stdClass {
        return $this->pass ??= passes::get_or_create(
            (int)$this->quizobj->get_quizid(),
            $this->userid,
            $this->gate->attempt_number()
        );
    }

    /**
     * Ids of the cards this person has gone through.
     *
     * @return int[]
     */
    public function seen(): array {
        return $this->stores() ? passes::seen($this->pass()) : [];
    }

    /**
     * Notes how far the person has come. Cards from two devices are added up, and ids of other quizzes are ignored.
     *
     * @param int $cardid the card on the screen, 0 for the last page
     * @param int[] $seen
     */
    public function note(int $cardid, array $seen): void {
        if (!$this->stores()) {
            return;
        }
        $ids = array_keys($this->cards());
        $seen = array_values(array_intersect($ids, [...$this->seen(), ...$seen]));
        $this->pass = passes::note($this->pass(), in_array($cardid, $ids) ? $cardid : 0, $seen);
    }

    /**
     * Seconds until the warm-up can end. Measured here, because a clock in the browser can be changed.
     *
     * @return int
     */
    public function wait(): int {
        if (!$this->settings->mintime || !$this->stores()) {
            return 0;
        }
        // Cards of an unknown kind are not on the page, so nobody waits for them.
        $shown = array_filter($this->cards(), fn($card) => cardtypes::get($card->type) !== null);
        $needed = $this->settings->mintime * count($shown);
        return max(0, $needed - (di::get(clock::class)->time() - (int)$this->pass()->timestarted));
    }

    /**
     * Judges an answer. The first one of each attempt is kept for the figures of the teacher, later ones are only counted.
     *
     * @param int $cardid
     * @param string $response
     * @return bool|null null if this is no answer to the card
     */
    public function answer(int $cardid, string $response): ?bool {
        $card = $this->cards()[$cardid] ?? null;
        $type = $card ? cardtypes::get($card->type) : null;
        if (!$type || !$type->asks()) {
            return null;
        }
        $response = \core_text::substr(trim(fix_utf8($response)), 0, 100);
        $correct = $type->judge($type->clean(cardview::config($card)), $response);
        if ($correct !== null && $this->stores()) {
            passes::note_answer($this->pass(), $cardid, $response, $correct);
        }
        return $correct;
    }

    /**
     * Ends the warm-up, if nothing is in the way.
     *
     * @param int[] $shown ids of all cards that were on the page
     * @param bool $confirmed whether the sentence of the teacher was ticked
     * @return string empty, or what is missing: confirmfirst, newcards or waitfirst
     */
    public function finish(array $shown, bool $confirmed): string {
        if (!$this->stores()) {
            return '';
        }
        // A card that was added in the meantime, for example with a rule, has to be seen too. Deleted ones do not count.
        $missing = array_diff(array_keys($this->cards()), $shown);
        if ($missing) {
            $this->note(reset($missing), $shown);
            return 'newcards';
        }
        if ($this->settings->confirmtext !== '' && !$confirmed) {
            return 'confirmfirst';
        }
        if ($this->wait()) {
            return 'waitfirst';
        }
        $this->note(0, $shown);
        passes::finish((int)$this->quizobj->get_quizid(), $this->userid, $this->gate->attempt_number());
        return '';
    }

    /**
     * Leaves the warm-up out this time, if the teacher allows it.
     *
     * @return bool whether it was allowed
     */
    public function skip(): bool {
        if (!$this->stores() || !$this->gate->can_skip()) {
            return false;
        }
        $this->gate->record_skip();
        return true;
    }

    /**
     * Why an attempt cannot start now for other reasons than the warm-up, for example because the quiz opens later.
     *
     * @return string[] HTML of the quiz
     */
    public function obstacles(): array {
        if (!$this->quizobj->has_questions()) {
            return [get_string('noquestions', 'quiz')];
        }
        if ($this->gate->is_preview()) {
            return [];
        }
        $manager = $this->quizobj->get_access_manager(di::get(clock::class)->time());
        $messages = (array)($manager->prevent_access() ?: []);
        if (!$this->gate->is_running()) {
            $finished = quiz_get_user_attempts($this->quizobj->get_quizid(), $this->userid, 'finished', true);
            $messages = [...$messages, ...(array)($manager->prevent_new_attempt(count($finished), end($finished)) ?: [])];
        }
        return array_values($messages);
    }

    /**
     * Whether the last card can start the attempt itself. Otherwise it leads to the page of the quiz.
     *
     * @return bool
     */
    public function can_start(): bool {
        // A quiz in a window of its own has to be opened by the script of the quiz page.
        return !$this->obstacles()
            && !$this->quizobj->get_access_manager(di::get(clock::class)->time())->attempt_must_be_in_popup();
    }
}
