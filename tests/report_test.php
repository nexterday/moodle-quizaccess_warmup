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
 * Tests for the staff page.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup;

use context_module;
use core_reportbuilder\exception\report_access_exception;
use core_reportbuilder\manager;
use core_reportbuilder\system_report_factory;
use core_reportbuilder\table\system_report_table;
use moodle_exception;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use quizaccess_warmup\event\exemption_created;
use quizaccess_warmup\event\exemption_deleted;
use quizaccess_warmup\event\exemption_event;
use quizaccess_warmup\local\access;
use quizaccess_warmup\local\exemptions;
use quizaccess_warmup\local\people;
use quizaccess_warmup\local\progress;
use quizaccess_warmup\local\settings;
use quizaccess_warmup\output\staffpage;
use quizaccess_warmup\reportbuilder\local\systemreports\people as people_report;
use stdClass;

defined('MOODLE_INTERNAL') || die();
require_once(__DIR__ . '/quiz_testcase.php');

/**
 * Who is seen by whom, in which state, and who may let somebody through.
 */
#[CoversClass(people::class)]
#[CoversClass(progress::class)]
#[CoversClass(exemptions::class)]
#[CoversClass(exemption_event::class)]
#[CoversClass(exemption_created::class)]
#[CoversClass(exemption_deleted::class)]
#[CoversClass(people_report::class)]
#[CoversClass(staffpage::class)]
final class report_test extends quiz_testcase {
    /**
     * A quiz with one card and students in each state.
     *
     * @param array $settings
     * @return array quiz, and the students by state
     */
    private function class_in_all_states(array $settings = []): array {
        $quiz = $this->create_quiz($settings + ['warmup_duty' => settings::DUTY_EACH]);
        $this->warmup->create_card(['quizid' => $quiz->id]);
        $students = [];
        foreach (progress::STATES as $state) {
            $students[$state] = $this->create_student();
        }
        $pass = fn(string $state, array $more = []) => $this->warmup->create_pass(
            ['quizid' => $quiz->id, 'userid' => $students[$state]->id] + $more
        );
        $pass('ready');
        $pass('skipped');
        $pass('skipped', ['attempt' => 2, 'skipped' => 1]);
        $pass('middle', ['timefinished' => 0, 'seen' => '[7,8]']);
        $this->warmup->create_exempt(['quizid' => $quiz->id, 'userid' => $students['exempt']->id]);
        return [$quiz, $students];
    }

    /**
     * The people of a quiz for the current user.
     *
     * @param stdClass $quiz
     * @return people
     */
    private function people(stdClass $quiz): people {
        return new people(get_fast_modinfo($quiz->course)->get_cm($quiz->cmid));
    }

    /**
     * A non-editing teacher with groups.
     *
     * @param stdClass ...$groups
     * @return stdClass
     */
    private function create_tutor(stdClass ...$groups): stdClass {
        $tutor = $this->getDataGenerator()->create_and_enrol($this->course, 'teacher');
        foreach ($groups as $group) {
            groups_add_member($group, $tutor);
        }
        return $tutor;
    }

    /**
     * What the table shows, by name of the person.
     *
     * @param stdClass $quiz
     * @param int $groupid
     * @return string[] full name => state
     */
    private function table(stdClass $quiz, int $groupid = 0): array {
        global $PAGE;
        // A report is kept for the whole request, and a test is a single request for several people.
        manager::reset_caches();
        $PAGE->set_url('/mod/quiz/accessrule/warmup/report.php', ['cmid' => $quiz->cmid]);
        $report = system_report_factory::create(
            people_report::class,
            context_module::instance($quiz->cmid),
            parameters: ['groupid' => $groupid]
        );
        $id = $report->get_report_persistent()->get('id');
        $table = system_report_table::create($id, ['groupid' => $groupid]);
        $table->define_baseurl($PAGE->url);
        $table->setup();
        $table->query_db(0, false);
        $rows = [];
        foreach ($table->rawdata as $row) {
            $cells = array_values($table->format_row($row));
            // The name is the only cell with a link. Fields without a column come before it.
            $name = current(array_filter($cells, fn($cell) => str_contains((string)$cell, '/user/')));
            $rows[strip_tags($name)] = implode(' ', $cells);
        }
        $table->close_recordset();
        return $rows;
    }

    /**
     * Each person has one state. The newest warm-up counts.
     */
    public function test_states(): void {
        [$quiz, $students] = $this->class_in_all_states();
        $this->assertSame(
            ['ready' => 1, 'skipped' => 1, 'exempt' => 1, 'middle' => 1, 'none' => 1],
            (new progress($this->people($quiz)))->counts(settings::DUTY_EACH, 0)
        );
        $table = $this->table($quiz);
        foreach ($students as $state => $student) {
            $this->assertStringContainsString(progress::label($state), $table[fullname($student)]);
        }
        $this->assertStringContainsString('cards read: 2', $table[fullname($students['middle'])]);
        // Opening the cards before the second attempt makes unready only where each attempt needs them.
        $this->warmup->create_pass([
            'quizid' => $quiz->id, 'userid' => $students['ready']->id, 'attempt' => 2, 'timefinished' => 0,
        ]);
        $progress = new progress($this->people($quiz));
        $counts = $progress->counts(settings::DUTY_EACH, 0);
        $this->assertSame([0, 2], [$counts['ready'], $counts['middle']]);
        $this->assertSame(1, $progress->counts(settings::DUTY_ONCE, 0)['middle']);
    }

    /**
     * Staff, people of another quiz and deleted people are not counted.
     */
    public function test_only_students_of_this_quiz(): void {
        global $DB;
        [$quiz, $students] = $this->class_in_all_states();
        $this->create_tutor();
        $other = $this->create_quiz(['warmup_duty' => settings::DUTY_EACH]);
        $this->warmup->create_pass(['quizid' => $other->id, 'userid' => $students['none']->id]);
        delete_user($DB->get_record('user', ['id' => $students['ready']->id]));
        $counts = (new progress($this->people($quiz)))->counts(settings::DUTY_EACH, 0);
        $this->assertSame([0, 1, 4], [$counts['ready'], $counts['none'], array_sum($counts)]);
    }

    /**
     * Somebody who cannot open the quiz is not missing.
     */
    public function test_restricted_quiz(): void {
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $quiz = $this->create_quiz([
            'warmup_duty' => settings::DUTY_ONCE,
            'availability' => json_encode(['op' => '&', 'showc' => [true], 'c' => [['type' => 'group', 'id' => (int)$group->id]]]),
        ]);
        $inside = $this->create_student();
        $outside = $this->create_student();
        groups_add_member($group, $inside);
        $people = $this->people($quiz);
        $this->assertSame([true, false], [$people->has_student((int)$inside->id), $people->has_student((int)$outside->id)]);
        $this->assertSame([fullname($inside)], array_keys($this->table($quiz)));
    }

    /**
     * With separate groups, a tutor gets the own groups everywhere, and without a group nobody.
     */
    public function test_separate_groups(): void {
        global $DB;
        [$quiz, $students] = $this->class_in_all_states(['groupmode' => SEPARATEGROUPS]);
        $card = $DB->get_field('quizaccess_warmup_card', 'id', ['quizid' => $quiz->id]);
        $mine = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $theirs = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        groups_add_member($mine, $students['ready']);
        groups_add_member($theirs, $students['exempt']);
        foreach (['ready', 'exempt'] as $state) {
            $this->answer($quiz, (int)$card, $students[$state], false);
        }
        $this->warmup->create_exempt(['quizid' => $quiz->id, 'groupid' => $theirs->id]);

        $this->setUser($this->create_tutor($mine));
        $people = $this->people($quiz);
        $progress = new progress($people);
        $this->assertSame([fullname($students['ready'])], array_keys($this->table($quiz)));
        $this->assertSame(1, array_sum($progress->counts(settings::DUTY_EACH, 0)));
        $this->assertSame(1, $progress->questions(0)[0]['people']);
        $this->assertSame([], exemptions::visible($people));
        // The number of a foreign group, as a changed request would send it.
        $this->assertSame([], $this->table($quiz, (int)$theirs->id));
        $this->assertSame(0, array_sum($progress->counts(settings::DUTY_EACH, (int)$theirs->id)));

        $this->setUser($this->create_tutor());
        $this->assertSame([], $this->table($quiz));
        $this->assertSame(0, array_sum((new progress($this->people($quiz)))->counts(settings::DUTY_EACH, 0)));
        $this->assertTrue($this->export($quiz)['nogroup']);

        $this->setAdminUser();
        $this->assertCount(5, $this->table($quiz));
        $this->assertSame([fullname($students['exempt'])], array_keys($this->table($quiz, (int)$theirs->id)));
        $this->assertCount(2, exemptions::visible($this->people($quiz)));
    }

    /**
     * A tutor lets through and takes back only for people of the own groups.
     */
    public function test_exempt_targets(): void {
        global $DB;
        [$quiz, $students] = $this->class_in_all_states(['groupmode' => SEPARATEGROUPS]);
        $mine = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $theirs = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        groups_add_member($mine, $students['none']);
        $this->setUser($this->create_tutor($mine));
        $people = $this->people($quiz);
        $foreign = (int)$DB->get_field('quizaccess_warmup_exempt', 'id', ['quizid' => $quiz->id]);
        $stranger = $this->getDataGenerator()->create_user();
        $refused = 0;
        foreach (
            [
                fn() => exemptions::add($people, (int)$students['middle']->id, 0, 'No'),
                fn() => exemptions::add($people, (int)$stranger->id, 0, 'No'),
                fn() => exemptions::add($people, 0, (int)$theirs->id, 'No'),
                fn() => exemptions::add($people, 0, 0, 'No'),
                fn() => exemptions::remove($people, $foreign),
            ] as $call
        ) {
            try {
                $call();
            } catch (moodle_exception $e) {
                $this->assertSame('notyourstudent', $e->errorcode);
                $refused++;
            }
        }
        $this->assertSame([5, 1], [$refused, $DB->count_records('quizaccess_warmup_exempt')]);
        exemptions::add($people, 0, (int)$mine->id, 'Fire drill');
        $this->assertTrue(exemptions::covers((int)$quiz->id, (int)$students['none']->id));
    }

    /**
     * Given, changed and taken back, with an event each time something changes.
     */
    public function test_exemption_life(): void {
        global $DB;
        [$quiz, $students] = $this->class_in_all_states();
        $person = (int)$students['none']->id;
        $people = $this->people($quiz);
        $sink = $this->redirectEvents();
        exemptions::add($people, $person, 999, '  <b>Late</b> & tired ' . str_repeat('x', 300));
        exemptions::add($people, $person, 0, 'Bus was late');
        $name = fullname($students['none']);
        $rows = array_values(array_filter(exemptions::visible($people), fn($row) => $row['name'] === $name));
        ['reason' => $reason, 'isgroup' => $isgroup, 'by' => $by] = $rows[0];
        $this->assertSame(['Bus was late', false, fullname(get_admin())], [$reason, $isgroup, $by]);
        $this->assertSame(2, $DB->count_records('quizaccess_warmup_exempt', ['quizid' => $quiz->id, 'groupid' => 0]));
        // The number of this exemption with another quiz does nothing.
        exemptions::remove($this->people($this->create_quiz()), $rows[0]['id']);
        $this->assertTrue(exemptions::covers((int)$quiz->id, $person));
        exemptions::remove($people, $rows[0]['id']);
        exemptions::remove($people, $rows[0]['id']);
        $this->assertFalse(exemptions::covers((int)$quiz->id, $person));
        $events = array_values(array_filter($sink->get_events(), fn($event) => $event instanceof exemption_event));
        $this->assertSame([exemption_created::class, exemption_deleted::class], array_map(get_class(...), $events));
        $this->assertSame($person, (int)$events[0]->relateduserid);
        $this->assertStringNotContainsString('tired', json_encode($events[0]->get_data()));
        foreach ($events as $event) {
            $this->assertStringContainsString("user with id '$person'", $event->get_description());
            $this->assertStringContainsString('report.php', $event->get_url()->out());
            $this->assertNotSame('', $event::get_name());
        }
    }

    /**
     * What is left of a group and a person that have gone can still be seen and removed.
     */
    public function test_leftovers(): void {
        $quiz = $this->create_quiz(['warmup_duty' => settings::DUTY_ONCE]);
        $student = $this->create_student();
        $this->warmup->create_exempt(['quizid' => $quiz->id, 'groupid' => 987654]);
        $this->warmup->create_exempt(['quizid' => $quiz->id, 'userid' => $student->id]);
        delete_user($student);
        $rows = exemptions::visible($this->people($quiz));
        $this->assertCount(2, $rows);
        foreach ($rows as $row) {
            exemptions::remove($this->people($quiz), $row['id']);
        }
        $this->assertSame([], exemptions::visible($this->people($quiz)));
    }

    /**
     * Groups whose members are secret stay unknown to somebody who may not see them.
     */
    public function test_hidden_group(): void {
        $quiz = $this->create_quiz(['warmup_duty' => settings::DUTY_ONCE]);
        $hidden = $this->getDataGenerator()->create_group([
            'courseid' => $this->course->id, 'visibility' => GROUPS_VISIBILITY_NONE, 'participation' => 0,
        ]);
        $this->warmup->create_exempt(['quizid' => $quiz->id, 'groupid' => $hidden->id]);
        $this->assertCount(1, exemptions::visible($this->people($quiz)));
        $tutor = $this->create_tutor();
        $role = $this->getDataGenerator()->create_role();
        assign_capability('moodle/course:viewhiddengroups', CAP_PROHIBIT, $role, context_module::instance($quiz->cmid));
        role_assign($role, $tutor->id, context_module::instance($quiz->cmid));
        $this->setUser($tutor);
        $this->assertSame([], exemptions::visible($this->people($quiz)));
    }

    /**
     * Each person counts once with the first answer, and few answers give no figure.
     */
    public function test_questions(): void {
        $quiz = $this->create_quiz(['warmup_duty' => settings::DUTY_ONCE]);
        $hard = $this->warmup->create_card(['quizid' => $quiz->id, 'title' => '<b>P</b> & U']);
        $easy = $this->warmup->create_card(['quizid' => $quiz->id, 'title' => 'Ohm']);
        $rare = $this->warmup->create_card(['quizid' => $quiz->id, 'title' => 'Rare']);
        for ($i = 0; $i < 5; $i++) {
            $student = $this->create_student();
            $this->answer($quiz, $hard->id, $student, $i === 0);
            $this->answer($quiz, $hard->id, $student, true, 2);
            $this->answer($quiz, $easy->id, $student, $i > 0);
            if ($i < 4) {
                $this->answer($quiz, $rare->id, $student, false);
            }
        }
        $questions = (new progress($this->people($quiz)))->questions(0);
        $this->assertSame([80, 20, 0], array_column($questions, 'wrong'));
        $this->assertSame([true, true, false], array_column($questions, 'enough'));
        $this->assertSame([5, 5, 4], array_column($questions, 'people'));
        $html = $this->html($quiz);
        $this->assertStringContainsString('80% of 5', $html);
        $this->assertStringNotContainsString('100% of', $html);
        $this->assertStringNotContainsString('<b>P</b>', $html);
    }

    /**
     * Who may open the table.
     */
    public function test_rights(): void {
        [$quiz, $students] = $this->class_in_all_states();
        $this->setUser($this->create_tutor());
        $this->assertCount(5, $this->table($quiz));
        $this->setUser($students['ready']);
        foreach (['viewreport', 'exempt'] as $right) {
            try {
                access::page(...[...get_course_and_cm_from_cmid($quiz->cmid, 'quiz'), 'quizaccess/warmup:' . $right]);
                $this->fail('A student got in.');
            } catch (\required_capability_exception $e) {
                $this->assertStringContainsString('permissions', $e->getMessage());
            }
        }
        $this->expectException(report_access_exception::class);
        $this->table($quiz);
    }

    /**
     * Settings in which a table can be opened.
     *
     * @return array[]
     */
    public static function duties(): array {
        return [
            'off' => [settings::DUTY_OFF, false],
            'optional' => [settings::DUTY_OPTIONAL, false],
            'once' => [settings::DUTY_ONCE, true],
        ];
    }

    /**
     * The page is complete in each setting. Letting through is offered only where it changes something.
     *
     * @param int $duty
     * @param bool $offered
     */
    #[DataProvider('duties')]
    public function test_page(int $duty, bool $offered): void {
        $quiz = $this->create_quiz(['warmup_duty' => $duty]);
        $student = $this->create_student();
        $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $html = $this->html($quiz);
        $this->assertStringContainsString(fullname($student), $html);
        $this->assertStringContainsString('Circuits &amp; fields', $html);
        $this->assertSame($offered, str_contains($html, 'exempt.php?cmid=' . $quiz->cmid . '&amp;userid=' . $student->id));
        $this->assertSame($offered, str_contains($html, 'Let a group through'));
        $this->assertSame($duty === settings::DUTY_OFF, str_contains($html, 'is switched off'));
        $this->assertStringNotContainsString('[[', $html);
    }

    /**
     * Somebody without the right to let through gets neither the buttons nor the reasons.
     */
    public function test_page_without_exempt(): void {
        [$quiz] = $this->class_in_all_states();
        $tutor = $this->create_tutor();
        $this->setUser($tutor);
        $this->assertStringContainsString('Arrived late', $this->html($quiz));
        $role = $this->getDataGenerator()->create_role();
        assign_capability('quizaccess/warmup:exempt', CAP_PROHIBIT, $role, context_module::instance($quiz->cmid));
        role_assign($role, $tutor->id, context_module::instance($quiz->cmid));
        $html = $this->html($quiz);
        $this->assertStringNotContainsString('Arrived late', $html);
        $this->assertStringNotContainsString('exempt.php', $html);
    }

    /**
     * Notes an answer.
     *
     * @param stdClass $quiz
     * @param int $cardid
     * @param stdClass $student
     * @param bool $correct
     * @param int $attempt
     */
    private function answer(stdClass $quiz, int $cardid, stdClass $student, bool $correct, int $attempt = 1): void {
        global $DB;
        $DB->insert_record('quizaccess_warmup_answer', [
            'quizid' => $quiz->id, 'cardid' => $cardid, 'userid' => $student->id, 'attempt' => $attempt, 'response' => '1',
            'correct' => (int)$correct, 'tries' => 1, 'timecreated' => time(),
        ]);
    }

    /**
     * The page object for the current user.
     *
     * @param stdClass $quiz
     * @return staffpage
     */
    private function page(stdClass $quiz): staffpage {
        global $PAGE;
        manager::reset_caches();
        $PAGE->set_url('/mod/quiz/accessrule/warmup/report.php', ['cmid' => $quiz->cmid]);
        [$course, $cm] = get_course_and_cm_from_cmid($quiz->cmid, 'quiz');
        $access = access::page($course, $cm, 'quizaccess/warmup:viewreport');
        return new staffpage($access, new people($cm), 0);
    }

    /**
     * The values of the page.
     *
     * @param stdClass $quiz
     * @return array
     */
    private function export(stdClass $quiz): array {
        global $PAGE;
        return $this->page($quiz)->export_for_template($PAGE->get_renderer('core'));
    }

    /**
     * The page as HTML.
     *
     * @param stdClass $quiz
     * @return string
     */
    private function html(stdClass $quiz): string {
        global $PAGE;
        return $PAGE->get_renderer('core')->render($this->page($quiz));
    }
}
