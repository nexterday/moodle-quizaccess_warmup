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
 * The students of a quiz that one member of staff may see.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup\local;

use cm_info;
use context_module;
use core_availability\info_module;
use moodle_exception;
use moodle_url;
use stdClass;

/**
 * The only place that decides whose data a member of staff gets. The table, its download, the figures and the exemptions
 * all ask here.
 *
 * With separate groups, somebody without the right to see all groups gets the members of the own groups. Somebody in no
 * group gets nobody, not everybody.
 */
class people {
    /** @var context_module of the quiz. */
    public readonly context_module $context;

    /**
     * For the current user.
     *
     * @param cm_info $cm
     */
    public function __construct(
        /** @var cm_info the quiz in the course. */
        public readonly cm_info $cm,
    ) {
        $this->context = context_module::instance($cm->id);
    }

    /**
     * Whether the person sees only the own groups.
     *
     * @return bool
     */
    public function is_limited(): bool {
        return groups_get_activity_groupmode($this->cm) == SEPARATEGROUPS
            && !has_capability('moodle/site:accessallgroups', $this->context);
    }

    /**
     * Groups that the person may choose, as Moodle offers them for this quiz.
     *
     * @return stdClass[] by id
     */
    public function groups(): array {
        return groups_get_activity_allowed_groups($this->cm) ?: [];
    }

    /**
     * Whether the person may know that a group exists and is used here.
     *
     * @param int $groupid
     * @return bool
     */
    public function knows_group(int $groupid): bool {
        if (isset($this->groups()[$groupid])) {
            return true;
        }
        $group = groups_get_group($groupid, 'id, visibility');
        $open = !$group || in_array((int)$group->visibility, [GROUPS_VISIBILITY_ALL, GROUPS_VISIBILITY_MEMBERS], true);
        return !$this->is_limited() && ($open || has_capability('moodle/course:viewhiddengroups', $this->context));
    }

    /**
     * Query for the ids of the students.
     *
     * The number of the group comes from the browser with each page of the table, so it is checked here each time.
     *
     * @param int $groupid one group, or 0 for all that the person may see
     * @return array query and its values
     */
    public function students_sql(int $groupid = 0): array {
        $groups = $groupid || $this->is_limited() ? array_keys($this->groups()) : 0;
        if ($groupid) {
            $groups = array_values(array_intersect($groups, [$groupid]));
        }
        if ($groups === []) {
            // Moodle would take an empty list for "no limit".
            return ['SELECT id FROM {user} WHERE 1 = 0', []];
        }
        [$sql, $params] = get_enrolled_sql($this->context, 'mod/quiz:attempt', $groups, true);
        // Somebody who cannot open the quiz because of a restriction has no warm-up to do.
        [$allowed, $more] = (new info_module($this->cm))->get_user_list_sql(true);
        return $allowed ? ["SELECT id FROM ($sql) students WHERE id IN ($allowed)", $params + $more] : [$sql, $params];
    }

    /**
     * Whether a person is one of them.
     *
     * @param int $userid
     * @return bool
     */
    public function has_student(int $userid): bool {
        global $DB;
        [$sql, $params] = $this->students_sql();
        return $DB->record_exists_sql("SELECT 1 FROM {user} WHERE id = :chosen AND id IN ($sql)", ['chosen' => $userid] + $params);
    }

    /**
     * Refuses a person or a group that the current user has no business with.
     *
     * @param int $userid or 0
     * @param int $groupid or 0
     */
    public function require_target(int $userid, int $groupid): void {
        if ($userid ? !$this->has_student($userid) : !isset($this->groups()[$groupid])) {
            $url = new moodle_url('/mod/quiz/view.php', ['id' => $this->cm->id]);
            throw new moodle_exception('notyourstudent', 'quizaccess_warmup', $url);
        }
    }
}
