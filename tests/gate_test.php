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
 * Tests for the gate before an attempt.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup;

use mod_quiz\quiz_attempt;
use mod_quiz\quiz_settings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use quizaccess_warmup\local\exemptions;
use quizaccess_warmup\local\gate;
use quizaccess_warmup\local\passes;
use quizaccess_warmup\local\settings;
use stdClass;

defined('MOODLE_INTERNAL') || die();
require_once(__DIR__ . '/quiz_testcase.php');

/**
 * Who has to do the warm-up, and when.
 */
#[CoversClass(gate::class)]
#[CoversClass(passes::class)]
#[CoversClass(exemptions::class)]
#[CoversClass(\quizaccess_warmup::class)]
final class gate_test extends quiz_testcase {
    /**
     * Duty, what has happened so far, and whether an attempt is blocked.
     *
     * @return array[]
     */
    public static function duties(): array {
        return [
            'off' => [settings::DUTY_OFF, 2, [], 0, false],
            'optional, nothing done' => [settings::DUTY_OPTIONAL, 2, [], 0, false],
            'once, nothing done' => [settings::DUTY_ONCE, 2, [], 0, true],
            'once, no cards' => [settings::DUTY_ONCE, 0, [], 0, false],
            'once, begun but not finished' => [settings::DUTY_ONCE, 2, [1 => 'begun'], 0, true],
            'once, done' => [settings::DUTY_ONCE, 2, [1 => 'done'], 0, false],
            'once, done before the first of two attempts' => [settings::DUTY_ONCE, 2, [1 => 'done'], 1, false],
            'once, switched on after the first attempt' => [settings::DUTY_ONCE, 2, [], 1, true],
            'each, done for the first attempt' => [settings::DUTY_EACH, 2, [1 => 'done'], 1, true],
            'each, done for the second attempt' => [settings::DUTY_EACH, 2, [1 => 'done', 2 => 'done'], 1, false],
            'each, left out the second time' => [settings::DUTY_EACH, 2, [1 => 'done', 2 => 'skipped'], 1, false],
            'each, left out the second time, third attempt' => [settings::DUTY_EACH, 2, [1 => 'done', 2 => 'skipped'], 2, true],
        ];
    }

    /**
     * The gate follows the duty and what was done for this attempt.
     *
     * @param int $duty
     * @param int $cards number of cards, all shown each time
     * @param string[] $passes state by attempt number
     * @param int $finished attempts finished before
     * @param bool $blocked
     */
    #[DataProvider('duties')]
    public function test_duty(int $duty, int $cards, array $passes, int $finished, bool $blocked): void {
        $quiz = $this->create_quiz(['warmup_duty' => $duty]);
        for ($i = 0; $i < $cards; $i++) {
            $this->warmup->create_card(['quizid' => $quiz->id, 'everytime' => 1]);
        }
        $student = $this->create_student();
        for ($i = 0; $i < $finished; $i++) {
            $this->finish_attempt($quiz, $student);
        }
        foreach ($passes as $attempt => $state) {
            $this->warmup->create_pass([
                'quizid' => $quiz->id, 'userid' => $student->id, 'attempt' => $attempt,
                'timefinished' => $state === 'begun' ? 0 : time(), 'skipped' => (int)($state === 'skipped'),
            ]);
        }
        $this->setUser($student);
        $gate = gate::for_user(quiz_settings::create($quiz->id, $student->id), (int)$student->id);
        $this->assertSame($blocked, $gate->blocks());
        $this->assertSame($finished + 1, $gate->attempt_number());
    }

    /**
     * Before later attempts only the cards marked for each time count. Without such cards nothing is asked.
     */
    public function test_later_attempt_without_repeated_cards(): void {
        $quiz = $this->create_quiz(['warmup_duty' => settings::DUTY_EACH]);
        $this->warmup->create_card(['quizid' => $quiz->id]);
        $student = $this->create_student();
        $this->finish_attempt($quiz, $student);
        $this->warmup->create_pass(['quizid' => $quiz->id, 'userid' => $student->id]);
        $this->setUser($student);
        $this->assertFalse($this->gate($quiz, $student)->blocks());

        $this->warmup->create_card(['quizid' => $quiz->id, 'everytime' => 1]);
        $gate = $this->gate($quiz, $student);
        $this->assertTrue($gate->blocks());
        $this->assertTrue($gate->can_skip());
    }

    /**
     * An attempt that Moodle has prepared before the opening time already has an id. The gate has to hold all the same.
     */
    public function test_prepared_attempt(): void {
        global $DB;
        set_config('precreateperiod', DAYSECS, 'quiz');
        $quiz = $this->create_quiz([
            'warmup_duty' => settings::DUTY_ONCE, 'timeopen' => time() + HOURSECS, 'precreateattempts' => 1,
        ]);
        $this->warmup->create_card(['quizid' => $quiz->id]);
        $student = $this->create_student();
        ob_start();
        (new \mod_quiz\task\precreate_attempts())->execute();
        ob_end_clean();
        $attempt = $DB->get_record('quiz_attempts', ['quiz' => $quiz->id, 'userid' => $student->id], '*', MUST_EXIST);
        $this->assertSame(quiz_attempt::NOT_STARTED, $attempt->state);
        $DB->set_field('quiz', 'timeopen', time() - MINSECS, ['id' => $quiz->id]);

        $this->setUser($student);
        $quizobj = quiz_settings::create($quiz->id, $student->id);
        $manager = $quizobj->get_access_manager(time());
        [$currentid, , $last, $messages] = quiz_validate_new_attempt($quizobj, $manager, false, -1, false);
        $this->assertEquals($attempt->id, $currentid);
        $this->assertSame([], $messages);
        $this->assertTrue($manager->is_preflight_check_required($currentid));
        $this->assertArrayHasKey('warmup_card', $manager->validate_preflight_check([], [], $currentid));

        // The warm-up counts for the number that the prepared attempt already has.
        passes::finish((int)$quiz->id, (int)$student->id, $this->gate($quiz, $student)->attempt_number());
        $quizobj = quiz_settings::create($quiz->id, $student->id);
        $manager = $quizobj->get_access_manager(time());
        $this->assertFalse($manager->is_preflight_check_required($currentid));
        $started = quiz_prepare_and_start_new_attempt($quizobj, null, $last);
        $this->assertSame(quiz_attempt::IN_PROGRESS, $started->state);
        $this->assertEquals(1, $started->attempt);
    }

    /**
     * A running attempt goes on when the teacher switches the warm-up on or adds cards.
     */
    public function test_running_attempt_is_never_blocked(): void {
        global $DB;
        $quiz = $this->create_quiz();
        $student = $this->create_student();
        $attempt = $this->start_attempt($quiz, $student);
        $DB->insert_record('quizaccess_warmup', ['quizid' => $quiz->id, 'duty' => settings::DUTY_EACH]);
        $this->warmup->create_card(['quizid' => $quiz->id, 'everytime' => 1]);
        foreach ([quiz_attempt::IN_PROGRESS, quiz_attempt::OVERDUE] as $state) {
            $DB->set_field('quiz_attempts', 'state', $state, ['id' => $attempt->id]);
            $quizobj = quiz_settings::create($quiz->id, $student->id);
            $rule = \quizaccess_warmup::make($quizobj, time(), false);
            $this->assertFalse($rule->is_preflight_check_required((int)$attempt->id));
            $this->assertFalse($rule->app_reason());
            $this->assertFalse($rule->prevent_access());
        }
    }

    /**
     * The start form works together with a password and a time limit, and names only what is missing.
     */
    public function test_start_form_with_two_other_rules(): void {
        global $PAGE;
        $quiz = $this->create_quiz(['warmup_duty' => settings::DUTY_ONCE, 'quizpassword' => 'ampere', 'timelimit' => 600]);
        $this->warmup->create_card(['quizid' => $quiz->id]);
        $student = $this->create_student();
        $this->setUser($student);
        $quizobj = quiz_settings::create($quiz->id, $student->id);
        $PAGE->set_url($quizobj->view_url());
        $manager = $quizobj->get_access_manager(time());
        $html = $manager->get_preflight_check_form($quizobj->start_attempt_url(), null)->render();
        $this->assertStringContainsString('warmup-startcard', $html);
        $this->assertStringContainsString('/mod/quiz/accessrule/warmup/deck.php?cmid=' . $quiz->cmid, $html);
        $this->assertStringContainsString('name="quizpassword"', $html);
        $this->assertSame(['warmup_card'], array_keys($manager->validate_preflight_check(['quizpassword' => 'ampere'], [], null)));
        $both = $manager->validate_preflight_check(['quizpassword' => 'volt'], [], null);
        $this->assertEqualsCanonicalizing(['quizpassword', 'warmup_card'], array_keys($both));

        // Each request has its own objects; the quiz object keeps its access manager.
        passes::finish((int)$quiz->id, (int)$student->id, 1);
        $quizobj = quiz_settings::create($quiz->id, $student->id);
        $manager = $quizobj->get_access_manager(time());
        $this->assertSame([], $manager->validate_preflight_check(['quizpassword' => 'ampere'], [], null));
        $html = $manager->get_preflight_check_form($quizobj->start_attempt_url(), null)->render();
        $this->assertStringNotContainsString('warmup-startcard', $html);
    }

    /**
     * A start by web service without the warm-up fails, and creates no attempt.
     */
    public function test_web_service_start(): void {
        global $DB;
        $quiz = $this->create_quiz(['warmup_duty' => settings::DUTY_ONCE]);
        $this->warmup->create_card(['quizid' => $quiz->id]);
        $student = $this->create_student();
        $this->setUser($student);
        try {
            \mod_quiz_external::start_attempt($quiz->id);
            $this->fail('The attempt has started.');
        } catch (\moodle_exception $e) {
            $this->assertStringContainsString(get_string('dofirst', 'quizaccess_warmup'), $e->getMessage());
        }
        $this->assertSame(0, $DB->count_records('quiz_attempts', ['quiz' => $quiz->id]));
        $rule = \quizaccess_warmup::make(quiz_settings::create($quiz->id, $student->id), time(), false);
        $this->assertStringContainsString('deck.php?cmid=' . $quiz->cmid, $rule->app_reason());

        passes::finish((int)$quiz->id, (int)$student->id, 1);
        $result = \mod_quiz_external::start_attempt($quiz->id);
        $this->assertSame(quiz_attempt::IN_PROGRESS, $result['attempt']->state);
    }

    /**
     * Leaving the warm-up out needs the tick, an earlier warm-up and the setting.
     */
    public function test_skip(): void {
        global $DB;
        $quiz = $this->create_quiz(['warmup_duty' => settings::DUTY_EACH]);
        $this->warmup->create_card(['quizid' => $quiz->id, 'everytime' => 1]);
        $student = $this->create_student();
        $this->setUser($student);
        $quizobj = quiz_settings::create($quiz->id, $student->id);
        $rule = \quizaccess_warmup::make($quizobj, time(), false);
        $this->assertNotEmpty($rule->validate_preflight_check(['warmup_skip' => 1], [], [], null));

        $this->warmup->create_pass(['quizid' => $quiz->id, 'userid' => $student->id]);
        $this->finish_attempt($quiz, $student);
        $this->setUser($student);
        $rule = \quizaccess_warmup::make($quizobj, time(), false);
        $this->assertNotEmpty($rule->validate_preflight_check(['warmup_skip' => 0], [], [], null));
        $this->assertSame([], $rule->validate_preflight_check(['warmup_skip' => 1], [], [], null));
        $rule->notify_preflight_check_passed(null);
        $pass = $DB->get_record('quizaccess_warmup_pass', ['quizid' => $quiz->id, 'userid' => $student->id, 'attempt' => 2]);
        $this->assertEquals(1, $pass->skipped);
        $this->assertFalse($this->gate($quiz, $student)->blocks());

        $DB->delete_records('quizaccess_warmup_pass', ['id' => $pass->id]);
        $DB->set_field('quizaccess_warmup', 'allowskip', 0, ['quizid' => $quiz->id]);
        $rule = \quizaccess_warmup::make(quiz_settings::create($quiz->id, $student->id), time(), false);
        $this->assertNotEmpty($rule->validate_preflight_check(['warmup_skip' => 1], [], [], null));
    }

    /**
     * Teachers who preview, people who were let through and members of a group that was let through start at once.
     */
    public function test_people_without_gate(): void {
        $quiz = $this->create_quiz(['warmup_duty' => settings::DUTY_EACH]);
        $this->warmup->create_card(['quizid' => $quiz->id, 'everytime' => 1]);
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->setUser($teacher);
        $this->assertFalse($this->gate($quiz, $teacher)->blocks());

        $alone = $this->create_student();
        $member = $this->create_student();
        $other = $this->create_student();
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        groups_add_member($group, $member);
        $this->warmup->create_exempt(['quizid' => $quiz->id, 'userid' => $alone->id]);
        $this->warmup->create_exempt(['quizid' => $quiz->id, 'groupid' => $group->id]);
        foreach ([[$alone, false], [$member, false], [$other, true]] as [$user, $blocked]) {
            $this->setUser($user);
            $this->assertSame($blocked, $this->gate($quiz, $user)->blocks());
        }
    }

    /**
     * An optional warm-up is offered once and never stands in the way.
     */
    public function test_optional_is_offered_once(): void {
        $quiz = $this->create_quiz(['warmup_duty' => settings::DUTY_OPTIONAL]);
        $this->warmup->create_card(['quizid' => $quiz->id]);
        $student = $this->create_student();
        $this->setUser($student);
        $rule = \quizaccess_warmup::make(quiz_settings::create($quiz->id, $student->id), time(), false);
        $this->assertTrue($rule->is_preflight_check_required(null));
        $this->assertSame([], $rule->validate_preflight_check([], [], [], null));
        $this->finish_attempt($quiz, $student);
        $this->setUser($student);
        $this->assertFalse($this->gate($quiz, $student)->asks_before(null));
    }

    /**
     * Finishing twice keeps the first time, and a second window finds the same row.
     */
    public function test_finish_twice(): void {
        global $DB;
        $clock = $this->mock_clock_with_frozen(1800000000);
        $quiz = $this->create_quiz();
        $student = $this->create_student();
        $first = passes::get_or_create((int)$quiz->id, (int)$student->id, 1);
        $this->assertEquals($first->id, passes::get_or_create((int)$quiz->id, (int)$student->id, 1)->id);
        passes::finish((int)$quiz->id, (int)$student->id, 1);
        $clock->bump(50);
        passes::finish((int)$quiz->id, (int)$student->id, 1, true);
        $pass = $DB->get_record('quizaccess_warmup_pass', ['quizid' => $quiz->id]);
        $this->assertEquals(1800000000, $pass->timefinished);
        $this->assertEquals(0, $pass->skipped);
    }

    /**
     * The gate of a person in a quiz.
     *
     * @param stdClass $quiz
     * @param stdClass $user
     * @return gate
     */
    private function gate(stdClass $quiz, stdClass $user): gate {
        return gate::for_user(quiz_settings::create($quiz->id, $user->id), (int)$user->id);
    }
}
