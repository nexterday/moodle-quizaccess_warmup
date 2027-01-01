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
 * Base of the web services of the deck.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup\external;

use context_module;
use core_external\external_api;
use mod_quiz\quiz_settings;
use quizaccess_warmup\local\walk;

/**
 * Opens the deck of the current user. Whose deck it is never comes from the browser.
 */
abstract class deck_service extends external_api {
    /**
     * Checks login and right, and finds the way of the current user.
     *
     * @param int $cmid
     * @param bool $all whether the page shows all cards
     * @return walk
     */
    protected static function open(int $cmid, bool $all = false): walk {
        global $CFG, $USER;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        [, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
        $context = context_module::instance($cm->id);
        self::validate_context($context);
        if (!has_capability('mod/quiz:preview', $context)) {
            require_capability('mod/quiz:attempt', $context);
        }
        return new walk(quiz_settings::create((int)$cm->instance, (int)$USER->id), (int)$USER->id, $all);
    }
}
