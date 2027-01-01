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
 * People and groups who may start without the warm-up.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup\local;

use core_text;
use core_user;
use quizaccess_warmup\event\exemption_created;
use quizaccess_warmup\event\exemption_deleted;
use stdClass;

/**
 * Reads, gives and takes back exemptions.
 */
class exemptions {
    /** Longest reason, as in the table. */
    public const MAX_REASON = 255;

    /**
     * Whether somebody is let through, alone or as a member of a group.
     *
     * @param int $quizid
     * @param int $userid
     * @return bool
     */
    public static function covers(int $quizid, int $userid): bool {
        global $DB;
        return $DB->record_exists_sql(
            'SELECT 1
               FROM {quizaccess_warmup_exempt} e
              WHERE e.quizid = :quizid
                    AND (e.userid = :userid
                         OR EXISTS (SELECT 1 FROM {groups_members} gm WHERE gm.groupid = e.groupid AND gm.userid = :member))',
            ['quizid' => $quizid, 'userid' => $userid, 'member' => $userid]
        );
    }

    /**
     * Lets a person or a group through. A second time only the reason changes.
     *
     * @param people $people whom the current user may see
     * @param int $userid or 0
     * @param int $groupid or 0
     * @param string $reason
     */
    public static function add(people $people, int $userid, int $groupid, string $reason): void {
        global $DB, $USER;
        $people->require_target($userid, $groupid);
        $key = ['quizid' => (int)$people->cm->instance, 'userid' => $userid, 'groupid' => $userid ? 0 : $groupid];
        $row = (object)($key + [
            'reason' => core_text::substr(trim(fix_utf8($reason)), 0, self::MAX_REASON),
            'usermodified' => (int)$USER->id,
            'timecreated' => \core\di::get(\core\clock::class)->time(),
        ]);
        // Two people at once may leave two rows. That does no harm: both say the same, and both can be taken back.
        $existing = $DB->get_records('quizaccess_warmup_exempt', $key, 'id', 'id', 0, 1);
        if ($existing) {
            $row->id = (int)key($existing);
            $DB->update_record('quizaccess_warmup_exempt', $row);
            return;
        }
        $row->id = $DB->insert_record('quizaccess_warmup_exempt', $row);
        exemption_created::of_exemption($row, $people->context)->trigger();
    }

    /**
     * Takes an exemption back. Who has started already is not affected.
     *
     * @param people $people whom the current user may see
     * @param int $id
     */
    public static function remove(people $people, int $id): void {
        global $DB;
        // Gone already: somebody else was faster, and the result is what was wanted.
        $row = $DB->get_record('quizaccess_warmup_exempt', ['id' => $id, 'quizid' => $people->cm->instance]);
        if (!$row) {
            return;
        }
        if (!self::is_visible($people, $row)) {
            $people->require_target((int)$row->userid, (int)$row->groupid);
        }
        $DB->delete_records('quizaccess_warmup_exempt', ['id' => $row->id]);
        exemption_deleted::of_exemption($row, $people->context)->trigger();
    }

    /**
     * Exemptions that the current user may see.
     *
     * @param people $people
     * @return array[] with id, name, isgroup, reason, by and time
     */
    public static function visible(people $people): array {
        global $DB;
        $fullnames = has_capability('moodle/site:viewfullnames', $people->context);
        $name = static function (int $userid) use ($fullnames): string {
            $user = $userid ? core_user::get_user($userid) : false;
            return $user && !$user->deleted ? fullname($user, $fullnames) : get_string('unknownuser');
        };
        $rows = [];
        $stored = $DB->get_records('quizaccess_warmup_exempt', ['quizid' => $people->cm->instance], 'timecreated DESC, id DESC');
        foreach ($stored as $row) {
            if (!self::is_visible($people, $row)) {
                continue;
            }
            $rows[] = [
                'id' => (int)$row->id,
                'isgroup' => (bool)$row->groupid,
                'name' => $row->groupid
                    ? format_string(groups_get_group_name($row->groupid) ?: get_string('unknowngroup', 'error'), true, [
                        'context' => $people->context, 'escape' => false,
                    ])
                    : $name((int)$row->userid),
                'reason' => $row->reason,
                'by' => $name((int)$row->usermodified),
                'time' => userdate($row->timecreated, get_string('strftimedatetimeshort', 'core_langconfig')),
            ];
        }
        return $rows;
    }

    /**
     * Whether an exemption concerns somebody the current user may see.
     *
     * Who may see everybody also sees what is left of people and groups that have gone.
     *
     * @param people $people
     * @param stdClass $row
     * @return bool
     */
    private static function is_visible(people $people, stdClass $row): bool {
        if ($row->groupid) {
            return $people->knows_group((int)$row->groupid);
        }
        return !$people->is_limited() || $people->has_student((int)$row->userid);
    }
}
