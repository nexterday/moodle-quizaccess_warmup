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
 * Base of the events about cards.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup\event;

use context_module;
use core\event\base;
use moodle_url;
use stdClass;

/**
 * Something has happened to a card.
 */
abstract class card_event extends base {
    #[\Override]
    protected function init() {
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'quizaccess_warmup_card';
    }

    /**
     * The event for a card.
     *
     * @param stdClass $card
     * @param context_module $context
     * @return static
     */
    public static function of_card(stdClass $card, context_module $context): static {
        $event = static::create([
            'objectid' => $card->id, 'context' => $context, 'other' => ['quizid' => (int)$card->quizid, 'type' => $card->type],
        ]);
        $event->add_record_snapshot('quizaccess_warmup_card', $card);
        return $event;
    }

    #[\Override]
    public function get_url() {
        return new moodle_url('/mod/quiz/accessrule/warmup/edit.php', ['cmid' => $this->contextinstanceid]);
    }

    /**
     * What was done, as a word of the log.
     *
     * @return string
     */
    abstract protected function verb(): string;

    #[\Override]
    public function get_description() {
        return "The user with id '$this->userid' has {$this->verb()} the warm-up card with id '$this->objectid' " .
            "in the quiz with course module id '$this->contextinstanceid'.";
    }

    #[\Override]
    public static function get_objectid_mapping() {
        return ['db' => 'quizaccess_warmup_card', 'restore' => 'quizaccess_warmup_card'];
    }

    #[\Override]
    public static function get_other_mapping() {
        return ['quizid' => ['db' => 'quiz', 'restore' => 'quiz']];
    }
}
