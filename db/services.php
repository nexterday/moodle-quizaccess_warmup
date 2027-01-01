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
 * Web services of the quiz warm-up.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'quizaccess_warmup_check_answer' => [
        'classname' => 'quizaccess_warmup\external\check_answer',
        'description' => 'Judges an answer of the current user on a warm-up card.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/quiz:attempt',
    ],
    'quizaccess_warmup_finish' => [
        'classname' => 'quizaccess_warmup\external\finish',
        'description' => 'Ends the warm-up of the current user.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/quiz:attempt',
    ],
    'quizaccess_warmup_save_place' => [
        'classname' => 'quizaccess_warmup\external\save_place',
        'description' => 'Keeps the place of the current user in the warm-up.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/quiz:attempt',
    ],
    'quizaccess_warmup_sort_cards' => [
        'classname' => 'quizaccess_warmup\external\sort_cards',
        'description' => 'Stores the order of the warm-up cards of a quiz.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'quizaccess/warmup:manage',
    ],
];
