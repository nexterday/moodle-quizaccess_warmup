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
 * Says what is kept about people, exports and deletes it.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup\privacy;

use context;
use context_module;
use core_privacy\local\metadata\collection;
use core_privacy\local\metadata\provider as metadata_provider;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\core_userlist_provider;
use core_privacy\local\request\plugin\provider as plugin_provider;
use core_privacy\local\request\transform;
use core_privacy\local\request\user_preference_provider;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use quizaccess_warmup\local\cardview;
use quizaccess_warmup\local\settings;
use quizaccess_warmup\output\deckpage;
use stdClass;

/**
 * Students: how far they came, and their first answers. Staff: cards, settings and exemptions they have worked on.
 */
class provider implements core_userlist_provider, metadata_provider, plugin_provider, user_preference_provider {
    /** Columns with people, by table. */
    private const PEOPLE = [
        'quizaccess_warmup_pass' => ['userid'],
        'quizaccess_warmup_answer' => ['userid'],
        'quizaccess_warmup_exempt' => ['userid', 'usermodified'],
        'quizaccess_warmup_card' => ['usermodified'],
        'quizaccess_warmup' => ['usermodified'],
    ];

    #[\Override]
    public static function get_metadata(collection $collection): collection {
        $text = fn(array $fields) => array_combine($fields, array_map(fn($field) => "privacy:metadata:$field", $fields));
        $collection->add_database_table('quizaccess_warmup_pass', $text([
            'quizid', 'userid', 'attempt', 'cardid', 'seen', 'timestarted', 'timefinished', 'skipped', 'timemodified',
        ]), 'privacy:metadata:pass');
        $collection->add_database_table('quizaccess_warmup_answer', $text([
            'quizid', 'cardid', 'userid', 'attempt', 'response', 'correct', 'tries', 'timecreated',
        ]), 'privacy:metadata:answer');
        $collection->add_database_table('quizaccess_warmup_exempt', $text([
            'quizid', 'userid', 'groupid', 'reason', 'usermodified', 'timecreated',
        ]), 'privacy:metadata:exempt');
        $collection->add_database_table('quizaccess_warmup_card', $text([
            'quizid', 'title', 'content', 'config', 'usermodified', 'timecreated', 'timemodified',
        ]), 'privacy:metadata:card');
        $collection->add_database_table('quizaccess_warmup', $text([
            'quizid', 'usermodified', 'timemodified',
        ]), 'privacy:metadata:settings');
        $collection->add_user_preference(deckpage::PREFERENCE, 'privacy:metadata:preference');
        return $collection;
    }

    #[\Override]
    public static function export_user_preferences(int $userid) {
        $layout = get_user_preferences(deckpage::PREFERENCE, null, $userid);
        if ($layout !== null) {
            $key = (int)$layout === settings::LAYOUT_LIST ? 'layoutlist' : 'layoutdeck';
            writer::export_user_preference(
                'quizaccess_warmup',
                deckpage::PREFERENCE,
                get_string($key, 'quizaccess_warmup'),
                get_string('privacy:metadata:preference', 'quizaccess_warmup')
            );
        }
    }

    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        foreach (self::PEOPLE as $table => $columns) {
            foreach ($columns as $column) {
                $contextlist->add_from_sql(
                    "SELECT ctx.id
                       FROM {context} ctx
                       JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :level
                       JOIN {modules} m ON m.id = cm.module AND m.name = 'quiz'
                       JOIN {{$table}} t ON t.quizid = cm.instance
                      WHERE t.$column = :userid",
                    ['level' => CONTEXT_MODULE, 'userid' => $userid]
                );
            }
        }
        return $contextlist;
    }

    #[\Override]
    public static function get_users_in_context(userlist $userlist) {
        $quizid = self::quizid($userlist->get_context());
        foreach ($quizid ? self::PEOPLE : [] as $table => $columns) {
            foreach ($columns as $column) {
                $sql = "SELECT $column FROM {{$table}} WHERE quizid = :quizid AND $column > 0";
                $userlist->add_from_sql($column, $sql, ['quizid' => $quizid]);
            }
        }
    }

    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist) {
        $userid = (int)$contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            $quizid = self::quizid($context);
            $data = $quizid ? array_filter([
                'warmups' => self::passes($context, $quizid, $userid),
                'answers' => self::answers($context, $quizid, $userid),
                'exemptions' => self::exemptions($quizid, $userid),
                'cards' => self::cards($context, $quizid, $userid),
            ]) : [];
            if ($data) {
                writer::with_context($context)->export_data([get_string('pluginname', 'quizaccess_warmup')], (object)$data);
            }
        }
    }

    /**
     * Warm-ups of a person.
     *
     * @param context $context
     * @param int $quizid
     * @param int $userid
     * @return stdClass[]
     */
    private static function passes(context $context, int $quizid, int $userid): array {
        global $DB;
        $titles = self::titles($context, $quizid);
        $time = fn(string $value) => $value ? transform::datetime($value) : null;
        $export = function (stdClass $row) use ($titles, $time): stdClass {
            $seen = \quizaccess_warmup\local\passes::seen($row);
            return (object)[
                'attempt' => (int)$row->attempt,
                'lastcard' => $titles[$row->cardid] ?? null,
                'cardsread' => array_values(array_intersect_key($titles, array_flip($seen))),
                'timestarted' => $time($row->timestarted),
                'timefinished' => $time($row->timefinished),
                'skipped' => transform::yesno($row->skipped),
                'timemodified' => $time($row->timemodified),
            ];
        };
        $rows = $DB->get_records('quizaccess_warmup_pass', ['quizid' => $quizid, 'userid' => $userid], 'attempt');
        return array_map($export, array_values($rows));
    }

    /**
     * First answers of a person. The person has seen at once whether they were right.
     *
     * @param context $context
     * @param int $quizid
     * @param int $userid
     * @return stdClass[]
     */
    private static function answers(context $context, int $quizid, int $userid): array {
        global $DB;
        $titles = self::titles($context, $quizid);
        $rows = $DB->get_records('quizaccess_warmup_answer', ['quizid' => $quizid, 'userid' => $userid], 'attempt, id');
        return array_map(fn(stdClass $row) => (object)[
            'card' => $titles[$row->cardid] ?? null,
            'attempt' => (int)$row->attempt,
            'response' => $row->response,
            'correct' => transform::yesno($row->correct),
            'tries' => (int)$row->tries,
            'timecreated' => transform::datetime($row->timecreated),
        ], array_values($rows));
    }

    /**
     * Exemptions that a person has got or given, without the names of others.
     *
     * @param int $quizid
     * @param int $userid
     * @return stdClass[]
     */
    private static function exemptions(int $quizid, int $userid): array {
        global $DB;
        $rows = $DB->get_records_select(
            'quizaccess_warmup_exempt',
            'quizid = :quizid AND (userid = :userid OR usermodified = :staff)',
            ['quizid' => $quizid, 'userid' => $userid, 'staff' => $userid],
            'id'
        );
        return array_map(fn(stdClass $row) => (object)[
            'forme' => transform::yesno((int)$row->userid === $userid),
            'givenbyme' => transform::yesno((int)$row->usermodified === $userid),
            'reason' => $row->reason,
            'timecreated' => transform::datetime($row->timecreated),
        ], array_values($rows));
    }

    /**
     * Cards that a person has changed last.
     *
     * @param context $context
     * @param int $quizid
     * @param int $userid
     * @return stdClass[]
     */
    private static function cards(context $context, int $quizid, int $userid): array {
        global $DB;
        $rows = $DB->get_records('quizaccess_warmup_card', ['quizid' => $quizid, 'usermodified' => $userid], 'sortorder, id');
        $writer = writer::with_context($context);
        $path = [get_string('pluginname', 'quizaccess_warmup')];
        foreach ($rows as $row) {
            $writer->export_area_files($path, 'quizaccess_warmup', 'content', $row->id);
            $writer->export_area_files($path, 'quizaccess_warmup', 'film', $row->id);
        }
        return array_map(fn(stdClass $row) => (object)[
            'title' => format_string($row->title, true, ['context' => $context]),
            'content' => $writer->rewrite_pluginfile_urls($path, 'quizaccess_warmup', 'content', $row->id, (string)$row->content),
            'details' => array_diff_key(cardview::config($row), ['v' => 0]),
            'timecreated' => transform::datetime($row->timecreated),
            'timemodified' => transform::datetime($row->timemodified),
        ], array_values($rows));
    }

    /**
     * Titles of the cards of a quiz.
     *
     * @param context $context
     * @param int $quizid
     * @return string[] by id
     */
    private static function titles(context $context, int $quizid): array {
        global $DB;
        $titles = $DB->get_records_menu('quizaccess_warmup_card', ['quizid' => $quizid], 'sortorder, id', 'id, title');
        return array_map(fn($title) => format_string($title, true, ['context' => $context]), $titles);
    }

    #[\Override]
    public static function delete_data_for_all_users_in_context(context $context) {
        global $DB;
        if ($quizid = self::quizid($context)) {
            foreach (['answer', 'pass', 'exempt'] as $table) {
                $DB->delete_records("quizaccess_warmup_$table", ['quizid' => $quizid]);
            }
            $DB->set_field('quizaccess_warmup_card', 'usermodified', 0, ['quizid' => $quizid]);
            $DB->set_field('quizaccess_warmup', 'usermodified', 0, ['quizid' => $quizid]);
        }
    }

    #[\Override]
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        foreach ($contextlist->get_contexts() as $context) {
            self::delete($context, [(int)$contextlist->get_user()->id]);
        }
    }

    #[\Override]
    public static function delete_data_for_users(approved_userlist $userlist) {
        self::delete($userlist->get_context(), $userlist->get_userids());
    }

    /**
     * Deletes what people did. Cards and exemptions that they gave to others stay, without their name.
     *
     * @param context $context
     * @param int[] $userids
     */
    private static function delete(context $context, array $userids): void {
        global $DB;
        $quizid = self::quizid($context);
        if (!$quizid || !$userids) {
            return;
        }
        [$in, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['quizid'] = $quizid;
        foreach (self::PEOPLE as $table => $columns) {
            foreach ($columns as $column) {
                if ($column === 'userid') {
                    $DB->delete_records_select($table, "quizid = :quizid AND userid $in", $params);
                } else {
                    $DB->set_field_select($table, $column, 0, "quizid = :quizid AND $column $in", $params);
                }
            }
        }
    }

    /**
     * The quiz of a context.
     *
     * @param context $context
     * @return int 0 if the context does not belong to a quiz
     */
    private static function quizid(context $context): int {
        $cm = $context instanceof context_module ? get_coursemodule_from_id('quiz', $context->instanceid) : false;
        return $cm ? (int)$cm->instance : 0;
    }
}
