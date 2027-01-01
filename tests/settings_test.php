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
 * Tests for the settings of a quiz.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup;

use PHPUnit\Framework\Attributes\CoversClass;
use quizaccess_warmup\local\settings;

defined('MOODLE_INTERNAL') || die();
require_once(__DIR__ . '/quiz_testcase.php');

/**
 * Saving, cleaning and deleting settings.
 */
#[CoversClass(settings::class)]
#[CoversClass(\quizaccess_warmup::class)]
final class settings_test extends quiz_testcase {
    /**
     * Settings come back with the quiz, and a save without our fields leaves them alone.
     */
    public function test_save_and_load(): void {
        global $DB;
        $quiz = $this->create_quiz([
            'warmup_duty' => settings::DUTY_EACH, 'warmup_mintime' => 20, 'warmup_confirmtext' => ' p<0.05 & "ready" ',
        ]);
        $loaded = settings::of_quiz(\mod_quiz\quiz_settings::create($quiz->id)->get_quiz());
        $this->assertSame(settings::DUTY_EACH, $loaded->duty);
        $this->assertSame(20, $loaded->mintime);
        $this->assertSame('p<0.05 & "ready"', $loaded->confirmtext);

        settings::save((object)['id' => $quiz->id, 'course' => $this->course->id, 'name' => 'Saved by another plugin']);
        settings::save((object)['id' => $quiz->id, 'course' => $this->course->id, 'warmup_duty' => settings::DUTY_OFF]);
        $stored = $DB->get_record('quizaccess_warmup', ['quizid' => $quiz->id]);
        $this->assertEquals(settings::DUTY_OFF, $stored->duty);
        $this->assertEquals(20, $stored->mintime);
    }

    /**
     * Values outside of their range are brought back, whatever they are.
     */
    public function test_clean(): void {
        $clean = settings::clean([
            'duty' => 9, 'mintime' => 5000, 'layout' => -1, 'sharing' => 'x', 'panel' => [1], 'confirmtext' => str_repeat('ä', 300),
            'unknown' => 1,
        ]);
        $this->assertSame(settings::DUTY_EACH, $clean->duty);
        $this->assertSame(settings::MAX_MINTIME, $clean->mintime);
        $this->assertSame(0, $clean->layout);
        $this->assertSame(0, $clean->sharing);
        $this->assertSame(0, $clean->panel);
        $this->assertSame(255, \core_text::strlen($clean->confirmtext));
        $this->assertObjectNotHasProperty('unknown', $clean);
    }

    /**
     * Without the right to change the warm-up the values stay, also when they are sent.
     */
    public function test_save_needs_the_right(): void {
        global $DB;
        $quiz = $this->create_quiz(['warmup_duty' => settings::DUTY_ONCE]);
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        $sent = (object)['id' => $quiz->id, 'course' => $this->course->id, 'warmup_duty' => settings::DUTY_OFF];
        $context = \context_module::instance($quiz->cmid);
        assign_capability('quizaccess/warmup:manage', CAP_PROHIBIT, $role, $context->id, true);
        $this->setUser($teacher);
        settings::save($sent);
        $this->assertEquals(settings::DUTY_ONCE, $DB->get_field('quizaccess_warmup', 'duty', ['quizid' => $quiz->id]));
        assign_capability('quizaccess/warmup:manage', CAP_ALLOW, $role, $context->id, true);
        settings::save($sent);
        $this->assertEquals(settings::DUTY_OFF, $DB->get_field('quizaccess_warmup', 'duty', ['quizid' => $quiz->id]));
    }

    /**
     * Nothing is left when the quiz is deleted. New tables are found by themselves.
     */
    public function test_delete_quiz_leaves_nothing(): void {
        global $DB;
        $quiz = $this->create_quiz(['warmup_duty' => settings::DUTY_ONCE]);
        $student = $this->create_student();
        $card = $this->warmup->create_card(['quizid' => $quiz->id]);
        $this->warmup->create_pass(['quizid' => $quiz->id, 'userid' => $student->id]);
        $this->warmup->create_exempt(['quizid' => $quiz->id, 'userid' => $student->id]);
        $DB->insert_record('quizaccess_warmup_answer', [
            'quizid' => $quiz->id, 'cardid' => $card->id, 'userid' => $student->id, 'response' => '5',
        ]);
        $tables = array_filter($DB->get_tables(), fn($table) => str_starts_with($table, 'quizaccess_warmup'));
        $this->assertCount(5, $tables);
        foreach ($tables as $table) {
            $this->assertSame(1, $DB->count_records($table), $table);
        }
        quiz_delete_instance($quiz->id);
        foreach ($tables as $table) {
            $this->assertSame(0, $DB->count_records($table), $table);
        }
    }
}
