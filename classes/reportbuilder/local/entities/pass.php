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
 * A warm-up of one person before one attempt, for own reports.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup\reportbuilder\local\entities;

use core_reportbuilder\local\entities\base;
use core_reportbuilder\local\filters\boolean_select;
use core_reportbuilder\local\filters\date;
use core_reportbuilder\local\filters\number;
use core_reportbuilder\local\filters\text;
use core_reportbuilder\local\helpers\format;
use core_reportbuilder\local\report\column;
use core_reportbuilder\local\report\filter;
use lang_string;

/**
 * Columns and filters of a warm-up. The quiz is joined by the source.
 */
class pass extends base {
    #[\Override]
    protected function get_default_tables(): array {
        return ['quizaccess_warmup_pass', 'quiz'];
    }

    #[\Override]
    protected function get_default_entity_title(): lang_string {
        return new lang_string('warmup', 'quizaccess_warmup');
    }

    #[\Override]
    public function initialise(): base {
        $p = $this->get_table_alias('quizaccess_warmup_pass');
        $q = $this->get_table_alias('quiz');
        $name = $this->get_entity_name();
        $text = fn(string $key) => new lang_string($key, 'quizaccess_warmup');
        $quiz = new lang_string('modulename', 'quiz');
        $columns = [
            (new column('quiz', $quiz, $name))->set_type(column::TYPE_TEXT)->add_field("$q.name")
                ->add_callback(fn(?string $value): string => format_string((string)$value, true, ['escape' => false])),
            (new column('attempt', $text('beforeattempt'), $name))->set_type(column::TYPE_INTEGER)->add_field("$p.attempt"),
            (new column('skipped', $text('stateskipped'), $name))->set_type(column::TYPE_BOOLEAN)->add_field("$p.skipped")
                ->add_callback([format::class, 'boolean_as_text']),
        ];
        $filters = [
            new filter(text::class, 'quiz', $quiz, $name, "$q.name"),
            new filter(number::class, 'attempt', $text('beforeattempt'), $name, "$p.attempt"),
            new filter(boolean_select::class, 'skipped', $text('stateskipped'), $name, "$p.skipped"),
        ];
        foreach (['timestarted' => 'begun', 'timefinished' => 'finished'] as $field => $title) {
            $columns[] = (new column($field, $text($title), $name))->set_type(column::TYPE_TIMESTAMP)->add_field("$p.$field")
                ->add_callback([format::class, 'userdate']);
            $filters[] = new filter(date::class, $field, $text($title), $name, "$p.$field");
        }
        foreach ($columns as $column) {
            $this->add_column($column->add_joins($this->get_joins())->set_is_sortable(true));
        }
        foreach ($filters as $filter) {
            $filter->add_joins($this->get_joins());
            $this->add_filter($filter)->add_condition($filter);
        }
        return $this;
    }
}
