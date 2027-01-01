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
 * Event: somebody has ended a warm-up.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup\event;

use core\event\base;
use moodle_url;

/**
 * Written once per attempt, also when the warm-up was left out.
 */
class warmup_finished extends base {
    #[\Override]
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_PARTICIPATING;
        $this->data['objecttable'] = 'quizaccess_warmup_pass';
    }

    #[\Override]
    public static function get_name() {
        return get_string('eventfinished', 'quizaccess_warmup');
    }

    #[\Override]
    public function get_description() {
        $how = empty($this->other['skipped']) ? 'finished' : 'skipped';
        return "The user with id '$this->userid' has $how the warm-up for attempt {$this->other['attempt']} " .
            "in the quiz with course module id '$this->contextinstanceid'.";
    }

    #[\Override]
    public function get_url() {
        return new moodle_url('/mod/quiz/view.php', ['id' => $this->contextinstanceid]);
    }

    #[\Override]
    public static function get_objectid_mapping() {
        return ['db' => 'quizaccess_warmup_pass', 'restore' => 'quizaccess_warmup_pass'];
    }

    #[\Override]
    public static function get_other_mapping() {
        return ['quizid' => ['db' => 'quiz', 'restore' => 'quiz']];
    }
}
