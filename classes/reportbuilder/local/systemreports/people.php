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
 * Table of the students with the state of their warm-up.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup\reportbuilder\local\systemreports;

use core_reportbuilder\local\entities\user;
use core_reportbuilder\local\filters\select;
use core_reportbuilder\local\helpers\database;
use core_reportbuilder\local\helpers\format;
use core_reportbuilder\local\report\action;
use core_reportbuilder\local\report\column;
use core_reportbuilder\local\report\filter;
use core_reportbuilder\system_report;
use lang_string;
use moodle_url;
use pix_icon;
use quizaccess_warmup\local\access;
use quizaccess_warmup\local\passes;
use quizaccess_warmup\local\people as visible_people;
use quizaccess_warmup\local\progress;
use quizaccess_warmup\local\settings;
use stdClass;

/**
 * Who is ready, who is in the middle, who has not begun.
 */
class people extends system_report {
    /**
     * Whether the current user may see the table. Moodle asks again for each page, filter and download.
     *
     * @return bool
     */
    protected function can_view(): bool {
        $context = $this->get_context();
        return $context->contextlevel == CONTEXT_MODULE && access::may('quizaccess/warmup:viewreport', $context);
    }

    #[\Override]
    protected function initialise(): void {
        $context = $this->get_context();
        [, $cm] = get_course_and_cm_from_cmid($context->instanceid, 'quiz');
        $quizid = (int)$cm->instance;
        $duty = settings::stored($quizid)->duty;

        $user = new user();
        $u = $user->get_table_alias('user');
        $this->set_main_table('user', $u);
        $this->add_entity($user);
        $this->annotate_entity('warmup', new lang_string('warmup', 'quizaccess_warmup'));
        foreach (progress::joins($quizid, $u) as $join) {
            $this->add_join($join);
        }
        // The report builder accepts only names of values that it has given itself.
        [$students, $params] = (new visible_people($cm))->students_sql($this->get_parameter('groupid', 0, PARAM_INT));
        $names = array_map(fn() => database::generate_param_name(), $params);
        [$students, $params] = database::sql_replace_parameters($students, $params, fn(string $name): string => $names[$name]);
        $this->add_base_condition_sql("$u.deleted = 0 AND $u.id IN ($students)", $params);

        $this->add_column_from_entity('user:fullnamewithlink');
        foreach ($user->get_identity_columns($context) as $column) {
            $this->add_column($column);
        }
        $this->add_filter_from_entity('user:fullname');
        $state = progress::state_sql($quizid, $duty, $u);
        $this->add_state($state);
        if (access::may('quizaccess/warmup:exempt', $context) && in_array($duty, settings::NEEDED, true)) {
            $url = new moodle_url('/mod/quiz/accessrule/warmup/exempt.php', ['cmid' => $cm->id, 'userid' => ':id']);
            $text = new lang_string('exempt', 'quizaccess_warmup');
            $this->add_base_fields("$u.id, $state AS warmupstate");
            $this->add_action((new action($url, new pix_icon('t/unlock', ''), [], false, $text))->add_callback(
                fn(stdClass $row): bool => in_array($row->warmupstate, [progress::MIDDLE, progress::NONE], true)
            ));
        }
        $this->set_initial_sort_column('user:fullnamewithlink', SORT_ASC);
        $this->set_downloadable(true, get_string('whoisready', 'quizaccess_warmup'));
    }

    /**
     * Columns and filter of the warm-up.
     *
     * @param string $state expression
     */
    private function add_state(string $state): void {
        $text = fn(string $key) => new lang_string($key, 'quizaccess_warmup');
        $this->add_column((new column('state', $text('state'), 'warmup'))
            ->set_type(column::TYPE_TEXT)
            ->add_field($state, 'warmupstate')
            ->add_field('wp.seen', 'warmupseen')
            ->set_is_sortable(true)
            ->add_callback(static function (?string $value, stdClass $row): string {
                $read = $value === progress::MIDDLE ? count(passes::seen((object)['seen' => $row->warmupseen])) : 0;
                return progress::label((string)$value) . ($read ? ' · ' . get_string('cardsread', 'quizaccess_warmup', $read) : '');
            }));
        $this->add_column((new column('attempt', $text('beforeattempt'), 'warmup'))
            ->set_type(column::TYPE_INTEGER)
            ->add_field('wp.attempt', 'warmupattempt')
            ->set_is_sortable(true));
        foreach (['timestarted' => 'begun', 'timefinished' => 'finished'] as $field => $title) {
            $this->add_column((new column($field, $text($title), 'warmup'))
                ->set_type(column::TYPE_TIMESTAMP)
                ->add_field("wp.$field", "warmup$field")
                ->set_is_sortable(true)
                ->add_callback([format::class, 'userdate'], get_string('strftimedatetimeshort', 'core_langconfig')));
        }
        $options = array_combine(progress::STATES, array_map(progress::label(...), progress::STATES));
        $this->add_filter((new filter(select::class, 'state', $text('state'), 'warmup', $state))->set_options($options));
    }
}
