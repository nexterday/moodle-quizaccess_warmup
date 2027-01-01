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
 * Quizzes whose cards can be copied.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup\local;

use context_module;
use stdClass;

/**
 * Finds decks that somebody may copy from.
 *
 * Allowed are quizzes whose warm-up the person may change, and quizzes that share their cards with the course or the category
 * of the target. Sharing is a choice of the source, so nobody can take cards that were not offered.
 */
class sources {
    /** Most quizzes in the list. */
    private const LIMIT = 300;

    /**
     * Quizzes with cards that the current user may copy into a quiz.
     *
     * @param stdClass $target course of the target
     * @param int $quizid the target, which is left out
     * @return stdClass[] id, name, coursename, cmid and cards, by id
     */
    public static function find(stdClass $target, int $quizid): array {
        global $DB;
        $courses = array_keys(enrol_get_my_courses('id', null, 0, [], true));
        [$insql, $params] = $DB->get_in_or_equal([...$courses, $target->id], SQL_PARAMS_NAMED, 'course');
        $rows = $DB->get_recordset_sql(
            "SELECT q.id, q.name, q.course, c.fullname, c.category, cm.id AS cmid, COALESCE(w.sharing, 0) AS sharing,
                    (SELECT COUNT(1) FROM {quizaccess_warmup_card} card WHERE card.quizid = q.id) AS cards
               FROM {quiz} q
               JOIN {course} c ON c.id = q.course
               JOIN {course_modules} cm ON cm.instance = q.id AND cm.deletioninprogress = 0
               JOIN {modules} m ON m.id = cm.module AND m.name = 'quiz'
          LEFT JOIN {quizaccess_warmup} w ON w.quizid = q.id
              WHERE q.id <> :self
                    AND EXISTS (SELECT 1 FROM {quizaccess_warmup_card} any1 WHERE any1.quizid = q.id)
                    AND (c.id $insql OR (w.sharing = :category AND c.category = :categoryid))
           ORDER BY CASE WHEN c.id = :same THEN 0 ELSE 1 END, c.fullname, q.name, q.id",
            $params + [
                'self' => $quizid,
                'category' => settings::SHARING_CATEGORY,
                'categoryid' => $target->category,
                'same' => $target->id,
            ]
        );
        $found = [];
        foreach ($rows as $row) {
            // Rights first, then the limit: otherwise quizzes one may not see could hide the others.
            if (self::allows($row, $target) && count($found) < self::LIMIT) {
                $found[$row->id] = $row;
            }
        }
        $rows->close();
        return $found;
    }

    /**
     * Whether the cards of a quiz may be copied into a course.
     *
     * @param stdClass $row
     * @param stdClass $target
     * @return bool
     */
    private static function allows(stdClass $row, stdClass $target): bool {
        $shared = match ((int)$row->sharing) {
            settings::SHARING_COURSE => (int)$row->course === (int)$target->id,
            settings::SHARING_CATEGORY => (int)$row->category === (int)$target->category,
            default => false,
        };
        return $shared || has_capability('quizaccess/warmup:manage', context_module::instance($row->cmid));
    }
}
