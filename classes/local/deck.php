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
 * Cards of one quiz.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup\local;

use stdClass;

/**
 * Reads the cards of a quiz in their order.
 */
class deck {
    /** Most cards in one quiz. A warm-up is meant to take minutes. */
    public const MAX_CARDS = 30;

    /**
     * All cards of a quiz.
     *
     * @param int $quizid
     * @return stdClass[] by id, in order
     */
    public static function cards(int $quizid): array {
        global $DB;
        return $DB->get_records('quizaccess_warmup_card', ['quizid' => $quizid], 'sortorder, id');
    }

    /**
     * Cards that may be used during an attempt.
     *
     * @param int $quizid
     * @return stdClass[] by id, in order
     */
    public static function panel_cards(int $quizid): array {
        global $DB;
        return $DB->get_records('quizaccess_warmup_card', ['quizid' => $quizid, 'inpanel' => 1], 'sortorder, id');
    }

    /**
     * Numbers of cards without reading their texts, for pages that only need to know whether there is something to do.
     *
     * @param int $quizid
     * @return stdClass with all and everytime
     */
    public static function counts(int $quizid): stdClass {
        global $DB;
        $row = $DB->get_record_sql('SELECT COUNT(1) AS total, SUM(everytime) AS everytime
                                      FROM {quizaccess_warmup_card}
                                     WHERE quizid = ?', [$quizid]);
        return (object)['total' => (int)$row->total, 'everytime' => (int)$row->everytime];
    }
}
