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
 * Web service: order of the cards.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup\external;

use context_module;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_value;
use quizaccess_warmup\local\access;
use quizaccess_warmup\local\cards;

/**
 * Stores the order after a card was dragged.
 */
class sort_cards extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the quiz'),
            'ids' => new external_multiple_structure(new external_value(PARAM_INT, 'Id of a card'), 'Cards in the new order'),
        ]);
    }

    /**
     * Stores the order.
     *
     * @param int $cmid
     * @param int[] $ids
     */
    public static function execute(int $cmid, array $ids): void {
        ['cmid' => $cmid, 'ids' => $ids] = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid, 'ids' => $ids]);
        [, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
        $context = context_module::instance($cm->id);
        self::validate_context($context);
        access::demand('quizaccess/warmup:manage', $context);
        (new cards((int)$cm->instance, $context))->sort($ids);
    }

    /**
     * Nothing comes back.
     *
     * @return null
     */
    public static function execute_returns() {
        return null;
    }
}
