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
 * Tests for who gets in, and what is closed when.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup;

use context_module;
use core_reportbuilder\system_report_factory;
use PHPUnit\Framework\Attributes\CoversClass;
use quizaccess_warmup\external\check_answer;
use quizaccess_warmup\external\sort_cards;
use quizaccess_warmup\local\access;
use quizaccess_warmup\local\cardfile;
use quizaccess_warmup\local\settings;
use quizaccess_warmup\local\sources;
use quizaccess_warmup\local\walk;
use quizaccess_warmup\reportbuilder\local\systemreports\people;
use required_capability_exception;
use stdClass;

defined('MOODLE_INTERNAL') || die();
require_once(__DIR__ . '/quiz_testcase.php');

/**
 * Suspended staff, closed cards with their files, and a warm-up that is switched off.
 */
#[CoversClass(access::class)]
#[CoversClass(cardfile::class)]
#[CoversClass(walk::class)]
final class access_test extends quiz_testcase {
    /**
     * A card with a picture.
     *
     * @param stdClass $quiz
     * @param array $record
     * @return stdClass
     */
    private function create_card(stdClass $quiz, array $record = []): stdClass {
        $card = $this->warmup->create_card($record + ['quizid' => $quiz->id]);
        get_file_storage()->create_file_from_string([
            'contextid' => context_module::instance($quiz->cmid)->id, 'component' => 'quizaccess_warmup', 'filearea' => 'content',
            'itemid' => $card->id, 'filepath' => '/', 'filename' => 'circuit.png',
        ], 'picture');
        return $card;
    }

    /**
     * What the current user gets for the address of the picture.
     *
     * @param stdClass $quiz
     * @param stdClass $card
     * @return string|false
     */
    private function picture(stdClass $quiz, stdClass $card): string|false {
        $cm = get_coursemodule_from_id('quiz', $quiz->cmid);
        $context = context_module::instance($quiz->cmid);
        $found = cardfile::find($cm, $context, 'content', [$card->id, 'circuit.png']);
        return $found ? $found->file->get_content() : false;
    }

    /**
     * During an attempt the address of a picture opens only for cards at hand.
     */
    public function test_files_close_with_their_card(): void {
        $quiz = $this->create_quiz(['warmup_duty' => settings::DUTY_ONCE, 'warmup_panel' => 1]);
        $closed = $this->create_card($quiz);
        $open = $this->create_card($quiz, ['inpanel' => 1]);
        $student = $this->create_student();
        $this->setUser($student);
        $this->assertSame('picture', $this->picture($quiz, $closed));
        $this->start_attempt($quiz, $student);
        $this->assertFalse($this->picture($quiz, $closed));
        $this->assertSame('picture', $this->picture($quiz, $open));
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher'));
        $this->assertSame('picture', $this->picture($quiz, $closed));
    }

    /**
     * While the warm-up is off, students get neither pictures nor answers.
     */
    public function test_switched_off(): void {
        $quiz = $this->create_quiz(['warmup_duty' => settings::DUTY_OFF]);
        $card = $this->create_card($quiz, [
            'type' => 'question', 'config' => '{"v":1,"kind":"truefalse","right":"1","why":"Because U = R I"}',
        ]);
        $this->setUser($this->create_student());
        $this->assertFalse($this->picture($quiz, $card));
        $reply = check_answer::execute((int)$quiz->cmid, (int)$card->id, '0', true);
        $this->assertStringNotContainsString('Because', json_encode($reply));
    }

    /**
     * Suspended staff keep their role. In a course that is open for guests they still have no access.
     */
    public function test_suspended_teacher(): void {
        global $DB;
        $quiz = $this->create_quiz(['warmup_duty' => settings::DUTY_ONCE]);
        $card = $this->create_card($quiz);
        $context = context_module::instance($quiz->cmid);
        $enrol = $DB->get_record('enrol', ['courseid' => $this->course->id, 'enrol' => 'guest']);
        enrol_get_plugin('guest')->update_status($enrol, ENROL_INSTANCE_ENABLED);
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $target = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->enrol_user($teacher->id, $target->id, 'editingteacher');
        $this->setUser($teacher);
        $this->assertTrue(access::may('quizaccess/warmup:manage', $context));
        $this->assertCount(1, sources::find($target, 0));

        $DB->set_field('user_enrolments', 'status', ENROL_USER_SUSPENDED, ['userid' => $teacher->id]);
        $DB->set_field('user_enrolments', 'status', ENROL_USER_ACTIVE, [
            'userid' => $teacher->id,
            'enrolid' => $DB->get_field('enrol', 'id', ['courseid' => $target->id, 'enrol' => 'manual']),
        ]);
        // A new login, so that nothing is remembered.
        $this->setUser($DB->get_record('user', ['id' => $teacher->id]));
        $this->assertTrue(has_capability('quizaccess/warmup:manage', $context));
        $this->assertFalse(access::may('quizaccess/warmup:manage', $context));
        $this->assertSame([], sources::find($target, 0));
        $refused = [
            fn() => access::page(...[...get_course_and_cm_from_cmid($quiz->cmid, 'quiz'), 'quizaccess/warmup:viewreport']),
            fn() => sort_cards::execute((int)$quiz->cmid, [(int)$card->id]),
            fn() => system_report_factory::create(people::class, $context),
        ];
        foreach ($refused as $number => $call) {
            try {
                $call();
                $this->fail("Call $number was allowed.");
            } catch (\moodle_exception $e) {
                $this->assertNotInstanceOf(\coding_exception::class, $e, "$number: " . $e->getMessage());
            }
        }
    }

    /**
     * A manager who is not enrolled keeps access.
     */
    public function test_manager_without_enrolment(): void {
        $quiz = $this->create_quiz();
        $manager = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->role_assign('manager', $manager->id, \context_coursecat::instance($this->course->category));
        $this->setUser($manager);
        $this->assertTrue(access::may('quizaccess/warmup:manage', context_module::instance($quiz->cmid)));
        $this->setUser($this->create_student());
        $this->expectException(required_capability_exception::class);
        access::demand('quizaccess/warmup:manage', context_module::instance($quiz->cmid));
    }
}
