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
 * Tests for presets, defaults and locks of the site.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup;

use mod_quiz\quiz_settings;
use PHPUnit\Framework\Attributes\CoversClass;
use quizaccess_warmup\local\presets;
use quizaccess_warmup\local\settings;
use quizaccess_warmup\local\walk;

defined('MOODLE_INTERNAL') || die();
require_once(__DIR__ . '/quiz_testcase.php');

/**
 * What the site decides for its teachers.
 */
#[CoversClass(presets::class)]
#[CoversClass(settings::class)]
final class presets_test extends quiz_testcase {
    /**
     * The presets of the plugin are valid, and own ones are kept until somebody deletes them.
     */
    public function test_presets(): void {
        $this->assertSame(['refresh', 'lab', 'exam'], array_keys(presets::all()));
        foreach (presets::all() as $preset) {
            $this->assertEquals((array)settings::clean($preset['values']), $preset['values']);
            $this->assertNotSame(settings::DUTY_OFF, $preset['values']['duty']);
        }
        $this->assertTrue(presets::add('Machines & <b>tools</b>', ['duty' => 9, 'mintime' => 30]));
        $own = presets::own();
        $key = array_key_first($own);
        $this->assertSame('Machines & <b>tools</b>', $own[$key]['name']);
        $this->assertSame(settings::DUTY_EACH, $own[$key]['values']['duty']);
        for ($i = 1; $i < presets::MAX; $i++) {
            $this->assertTrue(presets::add("Preset $i", []));
        }
        $this->assertFalse(presets::add('One too many', []));
        presets::delete($key);
        presets::delete('exam');
        $this->assertCount(presets::MAX - 1, presets::own());
        $this->assertArrayHasKey('exam', presets::all());
        set_config('presets', 'broken', 'quizaccess_warmup');
        $this->assertSame([], presets::own());
    }

    /**
     * Each preset from the first attempt to the second: who is held up, who may skip, and what is asked at the end.
     */
    public function test_presets_from_start_to_end(): void {
        $expected = [
            'refresh' => ['', true, true],
            'lab' => ['confirmfirst', true, false],
            'exam' => ['', false, false],
        ];
        foreach ($expected as $key => [$problem, $again, $skip]) {
            $settings = [];
            foreach (presets::all()[$key]['values'] as $field => $value) {
                $settings["warmup_$field"] = $value;
            }
            $this->setAdminUser();
            $quiz = $this->create_quiz($settings + ['attempts' => 0]);
            $card = $this->warmup->create_card(['quizid' => $quiz->id, 'everytime' => 1]);
            $student = $this->create_student();
            $this->setUser($student);
            $walk = fn() => new walk(quiz_settings::create($quiz->id, $student->id), (int)$student->id);
            $this->assertTrue($walk()->gate->blocks(), $key);
            $this->assertFalse($walk()->skip(), $key);
            $this->assertSame($problem, $walk()->finish([(int)$card->id], false), $key);
            $this->assertSame('', $walk()->finish([(int)$card->id], true), $key);
            $this->assertFalse($walk()->gate->blocks(), $key);
            $this->finish_attempt($quiz, $student);
            $this->setUser($student);
            $this->assertSame($again, $walk()->gate->blocks(), $key);
            $this->assertSame($skip, $walk()->skip(), $key);
        }
    }

    /**
     * A locked setting holds in the form and for everything that is sent in another way.
     */
    public function test_lock(): void {
        global $DB;
        set_config('mintime', 15, 'quizaccess_warmup');
        set_config('mintime_locked', 1, 'quizaccess_warmup');
        $quiz = $this->create_quiz(['warmup_duty' => settings::DUTY_ONCE, 'warmup_mintime' => 0]);
        $this->assertEquals(15, $DB->get_field('quizaccess_warmup', 'mintime', ['quizid' => $quiz->id]));
        $this->assertSame(['mintime'], settings::locked());
    }

    /**
     * The form of the quiz has all fields, folds the rare ones, and is silent for people without the right.
     */
    public function test_quiz_form(): void {
        global $DB;
        set_config('layout', settings::LAYOUT_LIST, 'quizaccess_warmup');
        set_config('sharing_locked', 1, 'quizaccess_warmup');
        $context = \context_course::instance($this->course->id);
        $build = function () use ($context): \MoodleQuickForm {
            $mform = new \MoodleQuickForm('test', 'post', '');
            settings::add_form_fields($mform, $context, 0);
            return $mform;
        };
        $mform = $build();
        foreach (settings::FIELDS as $field) {
            $this->assertTrue($mform->elementExists("warmup_$field"), $field);
            $this->assertNotEmpty(get_string($field . '_help', 'quizaccess_warmup'));
        }
        $this->assertEquals([settings::LAYOUT_LIST], $mform->getElement('warmup_layout')->getSelected());
        $this->assertTrue($mform->isElementFrozen('warmup_sharing'));
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('quizaccess/warmup:manage', CAP_PROHIBIT, $role, $context->id, true);
        $this->setUser($teacher);
        $this->assertFalse($build()->elementExists('warmup_duty'));
    }
}
