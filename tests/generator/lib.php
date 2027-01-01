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
 * Data generator for tests.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Makes cards, passes and exemptions.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quizaccess_warmup_generator extends component_generator_base {
    /**
     * Adds a card at the end of the deck.
     *
     * @param array|stdClass $record quizid is needed, everything else has a value
     * @return stdClass
     */
    public function create_card($record): stdClass {
        global $DB;
        $record = (object)((array)$record + [
            'type' => 'text',
            'title' => 'Ohm\'s law',
            'sortorder' => $DB->count_records('quizaccess_warmup_card', ['quizid' => ((array)$record)['quizid']]) + 1,
            'everytime' => 0,
            'inpanel' => 0,
            'content' => '<p>Voltage is current times resistance.</p>',
            'contentformat' => FORMAT_HTML,
            'config' => '{"v":1}',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => get_admin()->id,
        ]);
        $record->id = $DB->insert_record('quizaccess_warmup_card', $record);
        return $record;
    }

    /**
     * Notes a warm-up of somebody.
     *
     * @param array|stdClass $record quizid and userid are needed
     * @return stdClass
     */
    public function create_pass($record): stdClass {
        global $DB;
        $record = (object)((array)$record + [
            'attempt' => 1,
            'cardid' => 0,
            'seen' => '[]',
            'timestarted' => time() - 60,
            'timefinished' => time(),
            'skipped' => 0,
            'timemodified' => time(),
        ]);
        $record->id = $DB->insert_record('quizaccess_warmup_pass', $record);
        return $record;
    }

    /**
     * Lets a person or a group through.
     *
     * @param array|stdClass $record quizid and userid or groupid are needed
     * @return stdClass
     */
    public function create_exempt($record): stdClass {
        global $DB;
        $record = (object)((array)$record + [
            'userid' => 0,
            'groupid' => 0,
            'reason' => 'Arrived late from another exam',
            'usermodified' => get_admin()->id,
            'timecreated' => time(),
        ]);
        $record->id = $DB->insert_record('quizaccess_warmup_exempt', $record);
        return $record;
    }
}
