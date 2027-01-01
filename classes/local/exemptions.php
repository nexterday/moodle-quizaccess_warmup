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
 * People and groups who were let through.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup\local;

/**
 * Reads exemptions from the warm-up.
 */
class exemptions {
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
}
