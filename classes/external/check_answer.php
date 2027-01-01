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
 * Web service: judges an answer on a card.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup\external;

use context_module;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use mod_quiz\quiz_settings;
use quizaccess_warmup\local\cardview;

/**
 * Tells the current user whether an answer is right, and why. It never blocks anything.
 */
class check_answer extends deck_service {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the quiz'),
            'card' => new external_value(PARAM_INT, 'Id of the card'),
            'response' => new external_value(PARAM_RAW, 'Number of the answer or the typed number'),
            'all' => new external_value(PARAM_BOOL, 'Whether the page shows all cards and stores nothing', VALUE_DEFAULT, false),
        ]);
    }

    /**
     * Judges the answer.
     *
     * @param int $cmid
     * @param int $card
     * @param string $response
     * @param bool $all
     * @return array
     */
    public static function execute(int $cmid, int $card, string $response, bool $all = false): array {
        global $USER;
        ['cmid' => $cmid, 'card' => $card, 'response' => $response, 'all' => $all] = self::validate_parameters(
            self::execute_parameters(),
            ['cmid' => $cmid, 'card' => $card, 'response' => $response, 'all' => $all]
        );
        $walk = self::open($cmid, $all);
        $correct = $walk->answer($card, $response);
        if ($correct === null) {
            return ['valid' => false, 'correct' => false, 'html' => ''];
        }
        $record = $walk->cards()[$card];
        $quiz = quiz_settings::create((int)$record->quizid, (int)$USER->id)->get_quiz();
        $view = new cardview(context_module::instance($cmid), $quiz);
        return ['valid' => true, 'correct' => $correct, 'html' => $view->solution($record, $correct)];
    }

    /**
     * The verdict.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'valid' => new external_value(PARAM_BOOL, 'Whether it was an answer at all'),
            'correct' => new external_value(PARAM_BOOL, 'Whether it was right'),
            'html' => new external_value(PARAM_RAW, 'Right answer and explanation as HTML'),
        ]);
    }
}
