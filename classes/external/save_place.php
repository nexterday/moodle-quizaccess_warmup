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
 * Web service: keeps the place in the deck.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup\external;

use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_value;

/**
 * Notes how far the current user has come. Sending the same again changes nothing.
 */
class save_place extends deck_service {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the quiz'),
            'card' => new external_value(PARAM_INT, 'Id of the card on the screen, 0 for the last page'),
            'seen' => new external_multiple_structure(new external_value(PARAM_INT, 'Id of a card'), 'Cards gone through'),
        ]);
    }

    /**
     * Stores the place.
     *
     * @param int $cmid
     * @param int $card
     * @param int[] $seen
     */
    public static function execute(int $cmid, int $card, array $seen): void {
        ['cmid' => $cmid, 'card' => $card, 'seen' => $seen] = self::validate_parameters(
            self::execute_parameters(),
            ['cmid' => $cmid, 'card' => $card, 'seen' => $seen]
        );
        self::open($cmid)->note($card, $seen);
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
