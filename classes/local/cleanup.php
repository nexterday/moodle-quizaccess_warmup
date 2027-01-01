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
 * Removes notes that no longer fit the attempts and groups of Moodle.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup\local;

use core\event\course_reset_ended;
use core\event\group_deleted;
use mod_quiz\event\attempt_deleted;

/**
 * A warm-up belongs to the number of an attempt. Moodle gives the number again once attempts are deleted, and the old note
 * would then open the gate for somebody who has not seen the cards.
 */
class cleanup {
    /**
     * After a course was reset. The quiz has no place where a rule can take part in this, so the choices of the form are read.
     *
     * @param course_reset_ended $event
     */
    public static function course_reset(course_reset_ended $event): void {
        global $DB;
        $options = (array)($event->other['reset_options'] ?? []);
        $quizzes = 'quizid IN (SELECT id FROM {quiz} WHERE course = :courseid)';
        $course = ['courseid' => $event->courseid];
        if (!empty($options['reset_quiz_attempts'])) {
            $DB->delete_records_select('quizaccess_warmup_answer', $quizzes, $course);
            $DB->delete_records_select('quizaccess_warmup_pass', $quizzes, $course);
        }
        if (!empty($options['reset_quiz_user_overrides'])) {
            $DB->delete_records_select('quizaccess_warmup_exempt', "$quizzes AND groupid = 0", $course);
        }
        if (!empty($options['reset_quiz_group_overrides'])) {
            $DB->delete_records_select('quizaccess_warmup_exempt', "$quizzes AND groupid <> 0", $course);
        }
    }

    /**
     * After an attempt was deleted: where each attempt needs the cards, the next one with this number needs them again.
     *
     * Where once is enough, it stays done. The person has seen the cards.
     *
     * @param attempt_deleted $event
     */
    public static function attempt_deleted(attempt_deleted $event): void {
        global $DB;
        $quizid = (int)$event->other['quizid'];
        if (settings::stored($quizid)->duty !== settings::DUTY_EACH) {
            return;
        }
        $attempt = $event->get_record_snapshot('quiz_attempts', $event->objectid);
        $key = ['quizid' => $quizid, 'userid' => $event->relateduserid];
        $left = ['quiz' => $quizid, 'userid' => $event->relateduserid, 'preview' => 0];
        $last = (int)$DB->get_field('quiz_attempts', 'MAX(attempt)', $left);
        // A warm-up for the attempt after the deleted one can be there already. The next attempt gets a lower number.
        $select = 'quizid = :quizid AND userid = :userid AND (attempt = :attempt OR attempt > :last)';
        $params = $key + ['attempt' => $attempt->attempt, 'last' => $last];
        $DB->delete_records_select('quizaccess_warmup_answer', $select, $params);
        $DB->delete_records_select('quizaccess_warmup_pass', $select, $params);
    }

    /**
     * After a group was deleted.
     *
     * @param group_deleted $event
     */
    public static function group_deleted(group_deleted $event): void {
        global $DB;
        $DB->delete_records('quizaccess_warmup_exempt', ['groupid' => $event->objectid]);
    }
}
