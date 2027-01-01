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
 * Tests for the source of own reports.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup\reportbuilder\datasource;

use core_reportbuilder\tests\core_reportbuilder_testcase;
use PHPUnit\Framework\Attributes\CoversClass;
use quizaccess_warmup\reportbuilder\local\entities\pass;

/**
 * Own reports over all quizzes.
 */
#[CoversClass(passes::class)]
#[CoversClass(pass::class)]
final class passes_test extends core_reportbuilder_testcase {
    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['fullname' => 'Electronics A & B']);
        $quiz = $generator->create_module('quiz', ['course' => $course->id, 'name' => 'Circuits']);
        $student = $generator->create_user(['firstname' => 'Mara', 'lastname' => 'Coulomb']);
        $generator->get_plugin_generator('quizaccess_warmup')->create_pass(['quizid' => $quiz->id, 'userid' => $student->id]);
    }

    /**
     * The report as it is after creation.
     */
    public function test_default(): void {
        $report = $this->getDataGenerator()->get_plugin_generator('core_reportbuilder')
            ->create_report(['name' => 'Warm-ups', 'source' => passes::class, 'default' => 1]);
        $content = $this->get_custom_report_content($report->get('id'));
        $this->assertCount(1, $content);
        $this->assertSame(['Electronics A & B', 'Circuits', 'Mara Coulomb', 1], array_slice(array_values($content[0]), 0, 4));
    }

    /**
     * Each column, each way to sum up and each condition works on this database.
     */
    public function test_everything_once(): void {
        $this->datasource_stress_test_columns(passes::class);
        $this->datasource_stress_test_columns_aggregation(passes::class);
        $this->datasource_stress_test_conditions(passes::class, 'pass:attempt');
    }
}
