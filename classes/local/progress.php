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
 * How far the students of a quiz are.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup\local;

/**
 * States and figures for the staff page.
 *
 * The state belongs to the newest warm-up of a person. It stays after the attempt, so a teacher can look at it later.
 */
class progress {
    /** Gone through to the end. */
    public const READY = 'ready';
    /** Left out, which the teacher allows after the first time. */
    public const SKIPPED = 'skipped';
    /** Let through by staff without it. */
    public const EXEMPT = 'exempt';
    /** Opened, not finished. */
    public const MIDDLE = 'middle';
    /** Not opened yet. */
    public const NONE = 'none';
    /** All states in the order of the page. */
    public const STATES = [self::READY, self::SKIPPED, self::EXEMPT, self::MIDDLE, self::NONE];
    /** With fewer people, a figure about wrong answers would point at single persons. */
    public const MIN_ANSWERS = 5;

    /**
     * For one quiz.
     *
     * @param people $people whose data may be used
     */
    public function __construct(
        /** @var people whose data may be used. */
        private readonly people $people,
    ) {
    }

    /**
     * Joins that bring the newest pass to a person: "wl" with its number, "wp" with the pass itself.
     *
     * @param int $quizid
     * @param string $user alias of the table of people
     * @return string[]
     */
    public static function joins(int $quizid, string $user): array {
        return [
            "LEFT JOIN (SELECT userid, MAX(attempt) AS newest,
                               MAX(CASE WHEN timefinished > 0 AND skipped = 0 THEN attempt ELSE 0 END) AS done
                          FROM {quizaccess_warmup_pass}
                         WHERE quizid = $quizid
                      GROUP BY userid) wl ON wl.userid = $user.id",
            "LEFT JOIN {quizaccess_warmup_pass} wp
                    ON wp.quizid = $quizid AND wp.userid = $user.id AND wp.attempt = wl.newest",
        ];
    }

    /**
     * Expression for the state of a person, for a query with these joins.
     *
     * @param int $quizid
     * @param int $duty
     * @param string $user alias of the table of people
     * @return string
     */
    public static function state_sql(int $quizid, int $duty, string $user): string {
        // Where once is enough, looking at the cards again does not make a person unready.
        $ready = $duty === settings::DUTY_ONCE ? 'wl.done > 0' : 'wl.done > 0 AND wl.done = wl.newest';
        return "CASE WHEN $ready THEN '" . self::READY . "'
                     WHEN wp.timefinished > 0 THEN '" . self::SKIPPED . "'
                     WHEN EXISTS (SELECT 1 FROM {quizaccess_warmup_exempt} we
                                   WHERE we.quizid = $quizid
                                         AND (we.userid = $user.id
                                              OR we.groupid IN (SELECT wg.groupid
                                                                  FROM {groups_members} wg
                                                                 WHERE wg.userid = $user.id)))
                     THEN '" . self::EXEMPT . "'
                     WHEN wp.id IS NOT NULL THEN '" . self::MIDDLE . "'
                     ELSE '" . self::NONE . "' END";
    }

    /**
     * Name of a state.
     *
     * @param string $state
     * @return string
     */
    public static function label(string $state): string {
        return in_array($state, self::STATES, true) ? get_string('state' . $state, 'quizaccess_warmup') : '';
    }

    /**
     * Number of people in each state.
     *
     * @param int $duty
     * @param int $groupid
     * @return int[] state => people
     */
    public function counts(int $duty, int $groupid): array {
        global $DB;
        $quizid = (int)$this->people->cm->instance;
        [$students, $params] = $this->people->students_sql($groupid);
        $joins = implode(' ', self::joins($quizid, 'u'));
        $state = self::state_sql($quizid, $duty, 'u');
        $counts = $DB->get_records_sql_menu(
            "SELECT s.state, COUNT(1) AS people
               FROM (SELECT u.id, $state AS state FROM {user} u $joins WHERE u.deleted = 0 AND u.id IN ($students)) s
           GROUP BY s.state",
            $params
        );
        return array_map('intval', array_replace(array_fill_keys(self::STATES, 0), $counts));
    }

    /**
     * Questions on cards by the share of wrong first answers, the worst first.
     *
     * Each person counts once per card, with the answer given before the first attempt in which it was seen.
     *
     * @param int $groupid
     * @return array[] with title, people, wrong (share in percent) and enough
     */
    public function questions(int $groupid): array {
        global $DB;
        [$students, $params] = $this->people->students_sql($groupid);
        $rows = $DB->get_records_sql(
            "SELECT c.id, c.title, c.sortorder, COUNT(1) AS people, SUM(1 - a.correct) AS wrong
               FROM {quizaccess_warmup_card} c
               JOIN {quizaccess_warmup_answer} a ON a.cardid = c.id
              WHERE c.quizid = :quizid
                    AND a.attempt = (SELECT MIN(f.attempt) FROM {quizaccess_warmup_answer} f
                                      WHERE f.cardid = a.cardid AND f.userid = a.userid)
                    AND a.userid IN ($students)
           GROUP BY c.id, c.title, c.sortorder",
            ['quizid' => $this->people->cm->instance] + $params
        );
        $questions = [];
        foreach ($rows as $row) {
            $enough = $row->people >= self::MIN_ANSWERS;
            $questions[] = [
                'title' => format_string($row->title, true, ['context' => $this->people->context, 'escape' => false]),
                'people' => (int)$row->people,
                'wrong' => $enough ? (int)round(100 * $row->wrong / $row->people) : 0,
                'enough' => $enough,
                'sortorder' => (int)$row->sortorder,
            ];
        }
        usort($questions, fn(array $a, array $b): int =>
            [$b['enough'], $b['wrong'], $a['sortorder']] <=> [$a['enough'], $a['wrong'], $b['sortorder']]);
        return $questions;
    }
}
