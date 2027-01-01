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
 * Source for own reports about warm-ups in all quizzes.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup\reportbuilder\datasource;

use core_reportbuilder\datasource;
use core_reportbuilder\local\entities\course;
use core_reportbuilder\local\entities\user;
use quizaccess_warmup\reportbuilder\local\entities\pass;

/**
 * Who has done a warm-up in which quiz and course.
 */
class passes extends datasource {
    #[\Override]
    public static function get_name(): string {
        return get_string('pluginname', 'quizaccess_warmup');
    }

    #[\Override]
    protected function initialise(): void {
        $pass = new pass();
        $p = $pass->get_table_alias('quizaccess_warmup_pass');
        $q = $pass->get_table_alias('quiz');
        $this->set_main_table('quizaccess_warmup_pass', $p);
        $quiz = "JOIN {quiz} $q ON $q.id = $p.quizid";
        $this->add_entity($pass->add_join($quiz));
        $user = new user();
        $u = $user->get_table_alias('user');
        $this->add_entity($user->add_join("JOIN {user} $u ON $u.id = $p.userid AND $u.deleted = 0"));
        $course = new course();
        $c = $course->get_table_alias('course');
        $this->add_entity($course->add_joins([$quiz, "JOIN {course} $c ON $c.id = $q.course"]));
        $this->add_all_from_entities();
    }

    #[\Override]
    public function get_default_columns(): array {
        return ['course:fullname', 'pass:quiz', 'user:fullname', 'pass:attempt', 'pass:timestarted', 'pass:timefinished'];
    }

    #[\Override]
    public function get_default_filters(): array {
        return ['course:fullname', 'pass:quiz', 'user:fullname'];
    }

    #[\Override]
    public function get_default_conditions(): array {
        return ['pass:timestarted'];
    }
}
