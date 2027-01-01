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
 * Stores how far somebody has come in the warm-up.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup\local;

use context_module;
use dml_write_exception;
use quizaccess_warmup\event\warmup_finished;
use stdClass;

/**
 * Rows of the table of passes: one per person, quiz and attempt number.
 */
class passes {
    /**
     * The pass for an attempt, made on the first visit.
     *
     * Two windows can open the deck at the same moment. The unique index lets one of them win, the other reads its row.
     *
     * @param int $quizid
     * @param int $userid
     * @param int $attempt
     * @return stdClass
     */
    public static function get_or_create(int $quizid, int $userid, int $attempt): stdClass {
        global $DB;
        $key = ['quizid' => $quizid, 'userid' => $userid, 'attempt' => $attempt];
        if ($pass = $DB->get_record('quizaccess_warmup_pass', $key)) {
            return $pass;
        }
        $now = \core\di::get(\core\clock::class)->time();
        try {
            $DB->insert_record('quizaccess_warmup_pass', $key + [
                'cardid' => 0, 'seen' => '[]', 'timestarted' => $now, 'timefinished' => 0, 'skipped' => 0, 'timemodified' => $now,
            ]);
        } catch (dml_write_exception $e) {
            if (!$DB->record_exists('quizaccess_warmup_pass', $key)) {
                throw $e;
            }
        }
        return $DB->get_record('quizaccess_warmup_pass', $key, '*', MUST_EXIST);
    }

    /**
     * Marks the warm-up as finished. A second call changes nothing.
     *
     * @param int $quizid
     * @param int $userid
     * @param int $attempt
     * @param bool $skipped whether it was left out
     */
    public static function finish(int $quizid, int $userid, int $attempt, bool $skipped = false): void {
        global $DB;
        $pass = self::get_or_create($quizid, $userid, $attempt);
        if ($pass->timefinished) {
            return;
        }
        $now = \core\di::get(\core\clock::class)->time();
        $DB->update_record('quizaccess_warmup_pass', [
            'id' => $pass->id, 'timefinished' => $now, 'skipped' => (int)$skipped, 'timemodified' => $now,
        ]);
        warmup_finished::create([
            'objectid' => $pass->id,
            'context' => context_module::instance(get_coursemodule_from_instance('quiz', $quizid, 0, false, MUST_EXIST)->id),
            'relateduserid' => $userid,
            'other' => ['quizid' => $quizid, 'attempt' => $attempt, 'skipped' => (int)$skipped],
        ])->trigger();
    }

    /**
     * Ids of the cards that are noted in a pass.
     *
     * @param stdClass $pass
     * @return int[]
     */
    public static function seen(stdClass $pass): array {
        $seen = json_decode((string)$pass->seen, true);
        return is_array($seen) ? array_map('intval', array_filter($seen, 'is_scalar')) : [];
    }

    /**
     * Stores the place in the deck.
     *
     * @param stdClass $pass
     * @param int $cardid
     * @param int[] $seen
     * @return stdClass the changed pass
     */
    public static function note(stdClass $pass, int $cardid, array $seen): stdClass {
        global $DB;
        $pass->cardid = $cardid;
        $pass->seen = json_encode(array_values($seen));
        $pass->timemodified = \core\di::get(\core\clock::class)->time();
        // Only these columns: another window may have finished the pass in the meantime.
        $DB->update_record('quizaccess_warmup_pass', [
            'id' => $pass->id, 'cardid' => $cardid, 'seen' => $pass->seen, 'timemodified' => $pass->timemodified,
        ]);
        return $pass;
    }

    /**
     * Keeps the first answer to a card in this attempt, and counts the others.
     *
     * @param stdClass $pass
     * @param int $cardid
     * @param string $response
     * @param bool $correct
     */
    public static function note_answer(stdClass $pass, int $cardid, string $response, bool $correct): void {
        global $DB;
        $key = ['cardid' => $cardid, 'userid' => $pass->userid, 'attempt' => $pass->attempt];
        if (!$DB->record_exists('quizaccess_warmup_answer', $key)) {
            try {
                $DB->insert_record('quizaccess_warmup_answer', $key + [
                    'quizid' => $pass->quizid, 'response' => $response, 'correct' => (int)$correct, 'tries' => 1,
                    'timecreated' => \core\di::get(\core\clock::class)->time(),
                ]);
                return;
            } catch (dml_write_exception $e) {
                // A second window was faster. Everything else is a real fault.
                if (!$DB->record_exists('quizaccess_warmup_answer', $key)) {
                    throw $e;
                }
            }
        }
        $DB->execute(
            'UPDATE {quizaccess_warmup_answer}
                SET tries = tries + 1
              WHERE cardid = :cardid AND userid = :userid AND attempt = :attempt',
            $key
        );
    }
}
