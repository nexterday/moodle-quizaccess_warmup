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
 * Events of Moodle after which notes about a warm-up would be wrong.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$observers = [
    [
        'eventname' => '\core\event\course_reset_ended',
        'callback' => '\quizaccess_warmup\local\cleanup::course_reset',
    ],
    [
        'eventname' => '\mod_quiz\event\attempt_deleted',
        'callback' => '\quizaccess_warmup\local\cleanup::attempt_deleted',
    ],
    [
        'eventname' => '\core\event\group_deleted',
        'callback' => '\quizaccess_warmup\local\cleanup::group_deleted',
    ],
];
