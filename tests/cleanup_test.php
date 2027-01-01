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
 * Tests for what happens when attempts, groups and the quiz go.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup;

use core_courseformat\formatactions;
use mod_quiz\quiz_settings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use quizaccess_warmup\local\cleanup;
use quizaccess_warmup\local\gate;
use quizaccess_warmup\local\settings;
use stdClass;

defined('MOODLE_INTERNAL') || die();
global $CFG;
require_once(__DIR__ . '/quiz_testcase.php');
require_once($CFG->dirroot . '/group/lib.php');

/**
 * Old notes never open the gate for a new attempt with the same number.
 */
#[CoversClass(cleanup::class)]
final class cleanup_test extends quiz_testcase {
    /**
     * A quiz with a student who has done the warm-up and the attempt.
     *
     * @param int $duty
     * @return array quiz, student and attempt
     */
    private function finished(int $duty): array {
        $quiz = $this->create_quiz(['warmup_duty' => $duty]);
        $this->warmup->create_card(['quizid' => $quiz->id, 'everytime' => 1]);
        $student = $this->create_student();
        $this->warmup->create_pass(['quizid' => $quiz->id, 'userid' => $student->id]);
        return [$quiz, $student, $this->finish_attempt($quiz, $student)];
    }

    /**
     * Whether somebody has to do the warm-up now.
     *
     * @param stdClass $quiz
     * @param stdClass $student
     * @return bool
     */
    private function blocks(stdClass $quiz, stdClass $student): bool {
        $this->setUser($student);
        return gate::for_user(quiz_settings::create($quiz->id, $student->id), (int)$student->id)->blocks();
    }

    /**
     * Duties and whether the cards are needed again after the attempt was deleted.
     *
     * @return array[]
     */
    public static function duties(): array {
        return ['once' => [settings::DUTY_ONCE, false], 'each' => [settings::DUTY_EACH, true]];
    }

    /**
     * A teacher deletes the only attempt.
     *
     * @param int $duty
     * @param bool $needed
     */
    #[DataProvider('duties')]
    public function test_attempt_deleted(int $duty, bool $needed): void {
        [$quiz, $student, $attempt] = $this->finished($duty);
        $this->setAdminUser();
        quiz_delete_attempt($attempt->id, quiz_settings::create($quiz->id)->get_quiz());
        $this->assertSame($needed, $this->blocks($quiz, $student));
    }

    /**
     * Deleting the first of two attempts leaves the note for the second.
     */
    public function test_other_attempts_stay(): void {
        global $DB;
        [$quiz, $student, $first] = $this->finished(settings::DUTY_EACH);
        $this->warmup->create_pass(['quizid' => $quiz->id, 'userid' => $student->id, 'attempt' => 2]);
        $this->finish_attempt($quiz, $student);
        $this->setAdminUser();
        quiz_delete_attempt($first->id, quiz_settings::create($quiz->id)->get_quiz());
        $this->assertSame(['2'], $DB->get_fieldset('quizaccess_warmup_pass', 'attempt', ['quizid' => $quiz->id]));
    }

    /**
     * The warm-up for the third attempt was done already when the second attempt is deleted. The next one is number 2 again.
     */
    public function test_later_warmup_goes_too(): void {
        global $DB;
        [$quiz, $student] = $this->finished(settings::DUTY_EACH);
        $this->warmup->create_pass(['quizid' => $quiz->id, 'userid' => $student->id, 'attempt' => 2]);
        $second = $this->finish_attempt($quiz, $student);
        $this->warmup->create_pass(['quizid' => $quiz->id, 'userid' => $student->id, 'attempt' => 3]);
        $this->setAdminUser();
        quiz_delete_attempt($second->id, quiz_settings::create($quiz->id)->get_quiz());
        $this->assertSame(['1'], $DB->get_fieldset('quizaccess_warmup_pass', 'attempt', ['quizid' => $quiz->id]));
        $this->assertTrue($this->blocks($quiz, $student));
    }

    /**
     * Where once is enough, a warm-up with a higher number than the next attempt counts too.
     */
    public function test_once_with_a_higher_number(): void {
        $quiz = $this->create_quiz(['warmup_duty' => settings::DUTY_ONCE]);
        $this->warmup->create_card(['quizid' => $quiz->id]);
        $student = $this->create_student();
        $this->warmup->create_pass(['quizid' => $quiz->id, 'userid' => $student->id, 'attempt' => 2]);
        $this->assertFalse($this->blocks($quiz, $student));
    }

    /**
     * A reset with the attempts starts from the beginning, one without them changes nothing. Other courses stay as they are.
     */
    public function test_course_reset(): void {
        global $DB;
        [$quiz, $student] = $this->finished(settings::DUTY_ONCE);
        $other = $this->getDataGenerator()->create_module('quiz', [
            'course' => $this->getDataGenerator()->create_course()->id, 'warmup_duty' => settings::DUTY_ONCE,
        ]);
        $this->warmup->create_pass(['quizid' => $other->id, 'userid' => $student->id]);
        $this->warmup->create_exempt(['quizid' => $quiz->id, 'userid' => $this->create_student()->id]);
        $this->warmup->create_exempt(['quizid' => $quiz->id, 'groupid' => 5]);
        $this->warmup->create_exempt(['quizid' => $other->id, 'groupid' => 6]);
        $this->setAdminUser();
        $reset = fn(array $options) => reset_course_userdata((object)($options + [
            'id' => $this->course->id, 'courseid' => $this->course->id, 'timeshift' => 0,
        ]));
        $reset(['reset_quiz_user_overrides' => 1]);
        $this->assertSame(1, $DB->count_records('quizaccess_warmup_exempt', ['quizid' => $quiz->id]));
        $this->assertSame(1, $DB->count_records('quizaccess_warmup_pass', ['quizid' => $quiz->id]));
        $reset(['reset_quiz_attempts' => 1, 'reset_quiz_group_overrides' => 1]);
        $this->assertSame(0, $DB->count_records('quizaccess_warmup_exempt', ['quizid' => $quiz->id]));
        $this->assertSame(1, $DB->count_records('quizaccess_warmup_exempt', ['quizid' => $other->id]));
        $this->assertSame(1, $DB->count_records('quizaccess_warmup_pass'));
        $this->assertTrue($this->blocks($quiz, $student));
    }

    /**
     * An exemption goes with its group.
     */
    public function test_group_deleted(): void {
        global $DB;
        $quiz = $this->create_quiz();
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $this->warmup->create_exempt(['quizid' => $quiz->id, 'groupid' => $group->id]);
        $this->warmup->create_exempt(['quizid' => $quiz->id, 'userid' => $this->create_student()->id]);
        groups_delete_group($group->id);
        $this->assertSame(['0'], $DB->get_fieldset('quizaccess_warmup_exempt', 'groupid', ['quizid' => $quiz->id]));
    }

    /**
     * Nothing is left of a deleted quiz.
     */
    public function test_quiz_deleted(): void {
        global $DB;
        [$quiz, $student] = $this->finished(settings::DUTY_EACH);
        $this->warmup->create_exempt(['quizid' => $quiz->id, 'userid' => $student->id]);
        $this->setAdminUser();
        $actions = formatactions::cm($this->course);
        // Since Moodle 5.2 the function is replaced by an action.
        method_exists($actions, 'delete') ? $actions->delete($quiz->cmid) : course_delete_module($quiz->cmid);
        foreach (['', '_card', '_pass', '_answer', '_exempt'] as $table) {
            $this->assertSame(0, $DB->count_records('quizaccess_warmup' . $table), $table);
        }
    }

    /**
     * Each event names the kind of record that a restore has to look for.
     */
    public function test_event_mappings(): void {
        $classes = \core_component::get_component_classes_in_namespace('quizaccess_warmup', 'event');
        $tested = 0;
        foreach (array_keys($classes) as $class) {
            if (!(new \ReflectionClass($class))->isAbstract()) {
                $this->assertSame($class::get_static_info()['objecttable'], $class::get_objectid_mapping()['db'], $class);
                $tested++;
            }
        }
        $this->assertSame(6, $tested);
    }
}
