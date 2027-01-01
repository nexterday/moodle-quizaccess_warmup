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
 * Event: an exemption was taken back.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup\event;

/**
 * A person or a group needs the warm-up again.
 */
class exemption_deleted extends exemption_event {
    #[\Override]
    protected function init() {
        parent::init();
        $this->data['crud'] = 'd';
    }

    #[\Override]
    public static function get_name() {
        return get_string('eventexemptiondeleted', 'quizaccess_warmup');
    }

    #[\Override]
    public function get_description() {
        return "The user with id '$this->userid' has taken back the exemption of {$this->target()} from the warm-up " .
            "in the quiz with course module id '$this->contextinstanceid'.";
    }
}
