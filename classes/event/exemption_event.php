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
 * Base of the events about exemptions.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup\event;

use context_module;
use core\event\base;
use moodle_url;
use stdClass;

/**
 * An exemption has changed. The reason is not in the log, because it may be private.
 */
abstract class exemption_event extends base {
    #[\Override]
    protected function init() {
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'quizaccess_warmup_exempt';
    }

    /**
     * The event for an exemption.
     *
     * @param stdClass $row
     * @param context_module $context
     * @return static
     */
    public static function of_exemption(stdClass $row, context_module $context): static {
        return static::create([
            'objectid' => $row->id,
            'context' => $context,
            'relateduserid' => $row->userid ?: null,
            'other' => ['quizid' => (int)$row->quizid, 'groupid' => (int)$row->groupid],
        ]);
    }

    #[\Override]
    public function get_url() {
        return new moodle_url('/mod/quiz/accessrule/warmup/report.php', ['cmid' => $this->contextinstanceid]);
    }

    /**
     * Whom it is about, for the log.
     *
     * @return string
     */
    protected function target(): string {
        return $this->relateduserid ? "the user with id '$this->relateduserid'" : "the group with id '{$this->other['groupid']}'";
    }

    #[\Override]
    public static function get_objectid_mapping() {
        return ['db' => 'quizaccess_warmup_exempt', 'restore' => 'quizaccess_warmup_exempt'];
    }

    #[\Override]
    public static function get_other_mapping() {
        return ['quizid' => ['db' => 'quiz', 'restore' => 'quiz'], 'groupid' => ['db' => 'groups', 'restore' => 'group']];
    }
}
