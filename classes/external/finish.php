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
 * Web service: ends the warm-up.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup\external;

use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Ends the warm-up of the current user, so that the attempt can start. A second call says "ok" again.
 */
class finish extends deck_service {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the quiz'),
            'shown' => new external_multiple_structure(new external_value(PARAM_INT, 'Id of a card'), 'Cards on the page'),
            'confirmed' => new external_value(PARAM_BOOL, 'Whether the sentence was ticked'),
        ]);
    }

    /**
     * Ends the warm-up.
     *
     * @param int $cmid
     * @param int[] $shown
     * @param bool $confirmed
     * @return array
     */
    public static function execute(int $cmid, array $shown, bool $confirmed): array {
        ['cmid' => $cmid, 'shown' => $shown, 'confirmed' => $confirmed] = self::validate_parameters(
            self::execute_parameters(),
            ['cmid' => $cmid, 'shown' => $shown, 'confirmed' => $confirmed]
        );
        $walk = self::open($cmid);
        $problem = $walk->finish($shown, $confirmed);
        return ['problem' => $problem, 'wait' => $problem === 'waitfirst' ? $walk->wait() : 0];
    }

    /**
     * What is in the way.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'problem' => new external_value(PARAM_ALPHA, 'Empty, confirmfirst, newcards or waitfirst'),
            'wait' => new external_value(PARAM_INT, 'Seconds left'),
        ]);
    }
}
