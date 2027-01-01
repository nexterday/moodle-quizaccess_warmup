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
 * The page with the cards.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup\output;

use core\output\named_templatable;
use core\output\renderable;
use core\output\renderer_base;
use moodle_url;
use quizaccess_warmup\local\access;
use quizaccess_warmup\local\cardview;
use quizaccess_warmup\local\settings;
use quizaccess_warmup\local\walk;

/**
 * All cards in one page. Without scripts they form a list with the start at its end; the script shows one at a time.
 */
class deckpage implements named_templatable, renderable {
    /** Name of the user preference for the look. */
    public const PREFERENCE = 'quizaccess_warmup_layout';

    /** @var array|null answer that was sent without scripts: card and correct. */
    private ?array $answered = null;

    /**
     * The page for one person.
     *
     * @param access $access
     * @param walk $walk
     * @param bool $all whether all cards are shown, also those that are not needed this time
     */
    public function __construct(
        /** @var access the quiz. */
        private readonly access $access,
        /** @var walk the way of the person. */
        private readonly walk $walk,
        /** @var bool whether all cards are shown. */
        private readonly bool $all,
    ) {
    }

    /**
     * Shows the result of an answer that was sent as a form.
     *
     * @param int $cardid
     * @param bool|null $correct null if it was no answer
     */
    public function set_answer(int $cardid, ?bool $correct): void {
        $this->answered = ['card' => $cardid, 'correct' => $correct];
    }

    #[\Override]
    public function get_template_name(renderer_base $renderer): string {
        return 'quizaccess_warmup/deck';
    }

    /**
     * Whether the cards form a list: what the person has chosen, else what the teacher has set.
     *
     * @return bool
     */
    private function is_list(): bool {
        return (int)get_user_preferences(self::PREFERENCE, $this->walk->settings->layout) === settings::LAYOUT_LIST;
    }

    /**
     * The cards with their state.
     *
     * @return array[]
     */
    private function export_cards(): array {
        global $OUTPUT;
        $view = new cardview($this->access->context, $this->access->quizobj->get_quiz());
        $seen = array_flip($this->walk->seen());
        $cards = [];
        foreach ($this->walk->cards() as $id => $card) {
            $data = $view->export($card);
            if (!$data) {
                // One broken card must not keep anybody from the exam.
                continue;
            }
            if ($this->answered && $this->answered['card'] === (int)$id) {
                $data['solution'] = $this->answered['correct'] === null
                    ? $OUTPUT->notification(get_string('noanswer', 'quizaccess_warmup'), 'warning', false)
                    : $view->solution($card, $this->answered['correct']);
            }
            $cards[] = $data + ['seen' => isset($seen[$id]), 'number' => count($cards) + 1];
        }
        return $cards;
    }

    /**
     * The card to begin with: the one of the answer, else the last one on the screen, else the first one not seen yet.
     *
     * @param array[] $cards
     * @return int place, from 0; the number of cards for the last page
     */
    private function start(array $cards): int {
        $ids = array_column($cards, 'id');
        $wanted = $this->answered['card'] ?? ($this->walk->stores() ? (int)$this->walk->pass()->cardid : 0);
        $place = array_search($wanted, $ids, true);
        if ($place === false) {
            $place = array_search(false, array_column($cards, 'seen'), true);
        }
        return $place === false ? count($cards) : $place;
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $walk = $this->walk;
        $gate = $walk->gate;
        $cmid = (int)$this->access->cm->id;
        $url = new moodle_url('/mod/quiz/accessrule/warmup/deck.php', ['cmid' => $cmid]);
        $cards = $this->export_cards();
        $start = $this->start($cards);
        foreach ($cards as $place => $card) {
            $cards[$place]['current'] = $place === $start;
        }
        $obstacles = $walk->obstacles();
        $quiz = $this->access->quizobj->get_quiz();
        $stores = $walk->stores();
        $later = $stores && $gate->is_later();
        return [
            'cmid' => $cmid,
            'sesskey' => sesskey(),
            'action' => $url->out(false),
            'quizname' => $this->access->cm->get_formatted_name(),
            'quizurl' => $this->access->quizobj->view_url()->out(false),
            'starturl' => (new moodle_url('/mod/quiz/startattempt.php'))->out(false),
            'stores' => $stores,
            'preview' => $gate->is_preview(),
            'done' => !$stores && $gate->is_done() && !$gate->is_preview() && !$gate->is_running(),
            'running' => $gate->is_running(),
            'editurl' => has_capability('quizaccess/warmup:manage', $this->access->context)
                ? (new moodle_url('/mod/quiz/accessrule/warmup/edit.php', ['cmid' => $cmid]))->out(false) : '',
            'allurl' => $later ? (new moodle_url($url, ['all' => 1]))->out(false) : '',
            'neededurl' => $this->all && $gate->is_open() ? $url->out(false) : '',
            'canskip' => $stores && $gate->can_skip(),
            'islist' => $this->is_list(),
            'otherlayout' => $this->is_list() ? settings::LAYOUT_DECK : settings::LAYOUT_LIST,
            'all' => $this->all,
            'mintime' => $stores ? (int)$walk->settings->mintime : 0,
            'wait' => $walk->wait(),
            'start' => $start,
            'cards' => $cards,
            'total' => count($cards),
            // Also those that cannot be shown, else the end would wait for them for ever.
            'shown' => implode(',', array_keys($walk->cards())),
            'lastcurrent' => $start === count($cards),
            'confirmtext' => $stores && $walk->settings->confirmtext !== '' ? $walk->settings->confirmtext : '',
            'obstacles' => array_map(fn($text) => ['text' => $text], $obstacles),
            'canstart' => $walk->can_start(),
            'timelimit' => $quiz->timelimit && !$gate->is_running() ? format_time((int)$quiz->timelimit) : '',
        ];
    }
}
