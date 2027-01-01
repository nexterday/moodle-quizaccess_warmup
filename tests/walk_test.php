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
 * Tests for the way of a learner through the cards.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use quizaccess_warmup\event\warmup_finished;
use quizaccess_warmup\external\check_answer;
use quizaccess_warmup\external\finish;
use quizaccess_warmup\external\save_place;
use quizaccess_warmup\local\gate;
use quizaccess_warmup\local\passes;
use quizaccess_warmup\local\settings;
use quizaccess_warmup\local\walk;
use mod_quiz\quiz_settings;
use stdClass;

defined('MOODLE_INTERNAL') || die();
require_once(__DIR__ . '/quiz_testcase.php');

/**
 * Place, answers, least time and end of a warm-up.
 */
#[CoversClass(walk::class)]
#[CoversClass(passes::class)]
#[CoversClass(save_place::class)]
#[CoversClass(check_answer::class)]
#[CoversClass(finish::class)]
#[CoversClass(\quizaccess_warmup\external\deck_service::class)]
#[CoversClass(warmup_finished::class)]
#[CoversClass(\quizaccess_warmup\output\deckpage::class)]
final class walk_test extends quiz_testcase {
    /** A question with the answers A and B; B is right. */
    private const QUESTION = '{"kind":"choice","options":["A","B"],"right":1,"why":"Because <of> B"}';

    /**
     * The place is kept, cards from two devices add up, and strange ids are ignored.
     */
    public function test_place(): void {
        [$quiz, $ids] = $this->quiz_with_cards(4);
        $foreign = $this->warmup->create_card(['quizid' => $this->create_quiz()->id])->id;
        $student = $this->create_student();
        $this->setUser($student);
        save_place::execute($quiz->cmid, $ids[1], [$ids[0]]);
        save_place::execute($quiz->cmid, $ids[2], [$ids[1], $foreign, 999999, -1]);
        $walk = $this->walk($quiz, $student);
        $this->assertSame([$ids[0], $ids[1]], $walk->seen());
        $this->assertEquals($ids[2], $walk->pass()->cardid);
        save_place::execute($quiz->cmid, $foreign, []);
        $walk = $this->walk($quiz, $student);
        $this->assertEquals(0, $walk->pass()->cardid);
        $this->assertSame([$ids[0], $ids[1]], $walk->seen());
        $this->assertTrue($walk->gate->blocks());
    }

    /**
     * Later attempts need only the cards that are shown each time. All the others can still be read.
     */
    public function test_later_attempt(): void {
        [$quiz, $ids] = $this->quiz_with_cards(3, ['warmup_duty' => settings::DUTY_EACH], [1 => ['everytime' => 1]]);
        $student = $this->create_student();
        $this->assertCount(3, $this->walk($quiz, $student)->cards());
        $this->assertSame('', $this->walk($quiz, $student)->finish($ids, false));
        $this->finish_attempt($quiz, $student);
        $walk = $this->walk($quiz, $student);
        $this->assertSame([$ids[1]], array_keys($walk->cards()));
        $this->assertTrue($walk->gate->blocks());
        $all = $this->walk($quiz, $student, true);
        $this->assertSame($ids, array_keys($all->cards()));
        $this->assertFalse($all->stores());
        $all->note($ids[2], $ids);
        $this->assertSame('', $all->finish($ids, true));
        $this->assertTrue($this->walk($quiz, $student)->gate->blocks());
    }

    /**
     * A mixed order stays the same for one person and differs between people.
     */
    public function test_mixed_order(): void {
        [$quiz, $ids] = $this->quiz_with_cards(8, ['warmup_mixed' => 1]);
        $orders = [];
        for ($i = 0; $i < 5; $i++) {
            $student = $this->create_student();
            $order = array_keys($this->walk($quiz, $student)->cards());
            $this->assertSame($order, array_keys($this->walk($quiz, $student)->cards()));
            $this->assertEqualsCanonicalizing($ids, $order);
            $orders[] = implode(',', $order);
        }
        $this->assertGreaterThan(1, count(array_unique($orders)));
    }

    /**
     * The least time is counted on the server from the first visit, whatever the browser says.
     */
    public function test_least_time(): void {
        $clock = $this->mock_clock_with_frozen(1800000000);
        [$quiz, $ids] = $this->quiz_with_cards(3, ['warmup_mintime' => 20]);
        $student = $this->create_student();
        $this->setUser($student);
        $this->assertSame(60, $this->walk($quiz, $student)->wait());
        $clock->bump(59);
        $this->assertSame(['problem' => 'waitfirst', 'wait' => 1], finish::execute($quiz->cmid, $ids, true));
        $this->assertTrue($this->walk($quiz, $student)->gate->blocks());
        $clock->bump(1);
        $this->assertSame(['problem' => '', 'wait' => 0], finish::execute($quiz->cmid, $ids, true));
        $this->assertFalse($this->walk($quiz, $student)->gate->blocks());
    }

    /**
     * The sentence has to be confirmed, also by somebody who changes the page.
     */
    public function test_confirmation(): void {
        [$quiz, $ids] = $this->quiz_with_cards(1, ['warmup_confirmtext' => 'I have read the rules.']);
        $student = $this->create_student();
        $this->setUser($student);
        $this->assertSame('confirmfirst', finish::execute($quiz->cmid, $ids, false)['problem']);
        $events = $this->redirectEvents();
        $this->assertSame('', finish::execute($quiz->cmid, $ids, true)['problem']);
        $this->assertSame('', finish::execute($quiz->cmid, $ids, true)['problem']);
        $finished = array_values(array_filter($events->get_events(), fn($event) => $event instanceof warmup_finished));
        $this->assertCount(1, $finished);
        $this->assertEquals($student->id, $finished[0]->relateduserid);
        $this->assertStringContainsString("finished the warm-up for attempt 1", $finished[0]->get_description());
        $this->assertNotEmpty($finished[0]->get_name() . $finished[0]->get_url()->out());
    }

    /**
     * The teacher changes the deck while somebody is in it: new cards have to be seen, deleted ones are no obstacle.
     */
    public function test_deck_changes_in_the_middle(): void {
        global $DB;
        [$quiz, $ids] = $this->quiz_with_cards(3);
        $student = $this->create_student();
        $this->setUser($student);
        save_place::execute($quiz->cmid, $ids[1], [$ids[0]]);
        $DB->delete_records('quizaccess_warmup_card', ['id' => $ids[1]]);
        $new = (int)$this->warmup->create_card(['quizid' => $quiz->id, 'title' => 'New rule', 'sortorder' => 9])->id;
        $this->assertSame('newcards', finish::execute($quiz->cmid, $ids, true)['problem']);
        $walk = $this->walk($quiz, $student);
        $this->assertEquals($new, $walk->pass()->cardid);
        $this->assertSame([$ids[0], $ids[2]], $walk->seen());
        $this->assertSame('', finish::execute($quiz->cmid, [...$ids, $new], true)['problem']);

        // Somebody who is through stays through.
        $this->warmup->create_card(['quizid' => $quiz->id]);
        $this->assertFalse($this->walk($quiz, $student)->gate->blocks());
    }

    /**
     * The warm-up is switched off, or loses its last card, while somebody is in it.
     */
    public function test_warmup_disappears(): void {
        global $DB;
        [$quiz, $ids] = $this->quiz_with_cards(1);
        [$student, $other] = [$this->create_student(), $this->create_student()];
        $this->setUser($student);
        save_place::execute($quiz->cmid, $ids[0], []);
        $DB->delete_records('quizaccess_warmup_card', ['quizid' => $quiz->id]);
        $this->assertSame('', finish::execute($quiz->cmid, $ids, true)['problem']);
        $this->warmup->create_card(['quizid' => $quiz->id]);
        $DB->set_field('quizaccess_warmup', 'duty', settings::DUTY_OFF, ['quizid' => $quiz->id]);
        $this->setUser($other);
        save_place::execute($quiz->cmid, 0, []);
        $this->assertSame('', finish::execute($quiz->cmid, [], false)['problem']);
        $this->assertFalse($DB->record_exists('quizaccess_warmup_pass', ['userid' => $other->id]));
    }

    /**
     * The first answer is kept, later ones are counted, and nonsense is no answer.
     */
    public function test_answers(): void {
        global $DB;
        [$quiz, $ids] = $this->quiz_with_cards(2, [], [0 => ['type' => 'question', 'config' => self::QUESTION]]);
        $student = $this->create_student();
        $this->setUser($student);
        $this->assertFalse(check_answer::execute($quiz->cmid, $ids[0], 'x')['valid']);
        $this->assertFalse(check_answer::execute($quiz->cmid, $ids[1], '1')['valid']);
        $this->assertFalse(check_answer::execute($quiz->cmid, 999999, '1')['valid']);
        $this->assertSame(0, $DB->count_records('quizaccess_warmup_answer'));
        $wrong = check_answer::execute($quiz->cmid, $ids[0], '0');
        $this->assertTrue($wrong['valid']);
        $this->assertFalse($wrong['correct']);
        $this->assertStringContainsString('Because &lt;of&gt; B', $wrong['html']);
        $this->assertTrue(check_answer::execute($quiz->cmid, $ids[0], '1')['correct']);
        $row = $DB->get_record('quizaccess_warmup_answer', ['userid' => $student->id], '*', MUST_EXIST);
        $this->assertSame(['0', 0, 2], [$row->response, (int)$row->correct, (int)$row->tries]);

        // After the end the cards can be tried again, without traces.
        finish::execute($quiz->cmid, $ids, true);
        $this->assertTrue(check_answer::execute($quiz->cmid, $ids[0], '1')['correct']);
        $this->assertEquals(2, $DB->get_field('quizaccess_warmup_answer', 'tries', ['id' => $row->id]));
    }

    /**
     * People who preview the quiz see everything and leave nothing behind.
     */
    public function test_preview_stores_nothing(): void {
        global $DB;
        [$quiz, $ids] = $this->quiz_with_cards(1, [], [0 => ['type' => 'question', 'config' => self::QUESTION]]);
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'teacher'));
        save_place::execute($quiz->cmid, $ids[0], $ids);
        $this->assertTrue(check_answer::execute($quiz->cmid, $ids[0], '1')['correct']);
        $this->assertSame('', finish::execute($quiz->cmid, $ids, false)['problem']);
        $this->assertSame(0, $DB->count_records('quizaccess_warmup_pass') + $DB->count_records('quizaccess_warmup_answer'));
    }

    /**
     * Web services and what they are called with.
     *
     * @return array[]
     */
    public static function services(): array {
        return [
            'place' => [save_place::class, [0, []]],
            'answer' => [check_answer::class, [1, '1']],
            'finish' => [finish::class, [[], true]],
        ];
    }

    /**
     * Without a place in the course, no web service answers.
     *
     * @param string $class
     * @param array $arguments
     */
    #[DataProvider('services')]
    public function test_stranger(string $class, array $arguments): void {
        [$quiz] = $this->quiz_with_cards(1);
        $this->setUser($this->getDataGenerator()->create_user());
        $this->expectException(\moodle_exception::class);
        $class::execute($quiz->cmid, ...$arguments);
    }

    /**
     * Skipping is refused before the first full round and when the teacher does not allow it.
     */
    public function test_skip_is_refused(): void {
        global $DB;
        [$quiz, $ids] = $this->quiz_with_cards(
            1,
            ['warmup_duty' => settings::DUTY_EACH, 'warmup_allowskip' => 1],
            [0 => ['everytime' => 1]]
        );
        $student = $this->create_student();
        $this->assertFalse($this->walk($quiz, $student)->skip());
        $this->walk($quiz, $student)->finish($ids, false);
        $this->finish_attempt($quiz, $student);
        $DB->set_field('quizaccess_warmup', 'allowskip', 0, ['quizid' => $quiz->id]);
        $this->assertFalse($this->walk($quiz, $student)->skip());
        $DB->set_field('quizaccess_warmup', 'allowskip', 1, ['quizid' => $quiz->id]);
        $this->assertTrue($this->walk($quiz, $student)->skip());
        $this->assertFalse($this->walk($quiz, $student)->gate->blocks());
    }

    /**
     * The cards can be read before the quiz opens, but the last one does not offer a start that fails.
     */
    public function test_obstacles(): void {
        global $DB;
        [$quiz, $ids] = $this->quiz_with_cards(1, ['attempts' => 1]);
        $student = $this->create_student();
        $this->assertTrue($this->walk($quiz, $student)->can_start());
        $DB->set_field('quiz', 'timeopen', time() + DAYSECS, ['id' => $quiz->id]);
        $walk = $this->walk($quiz, $student);
        $this->assertNotEmpty($walk->obstacles());
        $this->assertFalse($walk->can_start());
        $this->assertSame('', $walk->finish($ids, false));
        $DB->set_field('quiz', 'timeopen', 0, ['id' => $quiz->id]);
        $DB->set_field('quiz', 'browsersecurity', 'securewindow', ['id' => $quiz->id]);
        $this->assertSame([], $this->walk($quiz, $student)->obstacles());
        $this->assertFalse($this->walk($quiz, $student)->can_start());
        $DB->set_field('quiz', 'browsersecurity', '-', ['id' => $quiz->id]);
        $this->start_attempt($quiz, $student);
        $this->assertTrue($this->walk($quiz, $student)->can_start());
        $attempt = \mod_quiz\quiz_attempt::create($DB->get_field('quiz_attempts', 'id', ['userid' => $student->id]));
        $attempt->process_submit(time(), false);
        $this->assertNotEmpty($this->walk($quiz, $student)->obstacles());
        $DB->delete_records('quiz_slots', ['quizid' => $quiz->id]);
        $this->assertFalse($this->walk($quiz, $this->create_student())->can_start());
    }

    /**
     * The page: no answers in it, a broken card left out without blocking the end, and no missing texts.
     */
    public function test_page(): void {
        global $PAGE;
        [$quiz, $ids] = $this->quiz_with_cards(3, ['warmup_confirmtext' => 'I agree & <b>understand</b>'], [
            0 => ['type' => 'gone'],
            1 => ['type' => 'question', 'config' => self::QUESTION, 'title' => 'A < B'],
        ]);
        $student = $this->create_student();
        $this->setUser($student);
        [$course, $cm] = get_course_and_cm_from_cmid($quiz->cmid);
        $PAGE->set_url('/mod/quiz/accessrule/warmup/deck.php', ['cmid' => $quiz->cmid]);
        $PAGE->set_cm($cm, $course);
        $access = local\access::page($course, $cm, 'mod/quiz:attempt');
        $output = $PAGE->get_renderer('core');
        $page = new output\deckpage($access, $this->walk($quiz, $student), false);
        $html = $output->render($page);
        $this->assertStringNotContainsString('Because', $html);
        $this->assertStringNotContainsString('[[', $html);
        $this->assertStringContainsString('A &lt; B', $html);
        $this->assertStringContainsString('I agree &amp; &lt;b&gt;understand&lt;/b&gt;', $html);
        $this->assertSame(2, substr_count($html, '<article'));
        $this->assertStringContainsString('value="' . implode(',', $ids) . '"', $html);
        $this->assertSame(0, $page->export_for_template($output)['start']);

        $page->set_answer($ids[1], false);
        $this->assertStringContainsString('Because &lt;of&gt; B', $output->render($page));
        set_user_preference(output\deckpage::PREFERENCE, settings::LAYOUT_LIST);
        $this->assertStringNotContainsString('is-deck', $output->render($page));
        $this->assertSame('', $this->walk($quiz, $student)->finish($ids, true));
        $data = (new output\deckpage($access, $this->walk($quiz, $student), false))->export_for_template($output);
        $this->assertTrue($data['done']);
        $this->assertSame('', $data['confirmtext']);
    }

    /**
     * While an attempt runs, the page shows only what is at hand in the attempt as well.
     */
    public function test_running_attempt_shows_only_released_cards(): void {
        global $DB;
        [$quiz, $ids] = $this->quiz_with_cards(3, ['warmup_panel' => 1], [
            1 => ['inpanel' => 1],
            2 => ['type' => 'question', 'config' => self::QUESTION],
        ]);
        $student = $this->create_student();
        $this->start_attempt($quiz, $student);
        $this->assertSame([$ids[1]], array_keys($this->walk($quiz, $student)->cards()));
        $this->assertSame([$ids[1]], array_keys($this->walk($quiz, $student, true)->cards()));
        $this->assertFalse(check_answer::execute($quiz->cmid, $ids[2], '1', true)['valid']);
        $DB->set_field('quizaccess_warmup', 'panel', 0, ['quizid' => $quiz->id]);
        \cache_helper::purge_by_event('changesincourse');
        $this->assertSame([], $this->walk($quiz, $student)->cards());
    }

    /**
     * The page of the quiz links to the cards, and for staff to the editor.
     */
    public function test_description(): void {
        [$quiz] = $this->quiz_with_cards(1);
        $empty = $this->create_quiz(['warmup_duty' => settings::DUTY_ONCE]);
        $describe = fn($quiz) => implode('', quiz_settings::create($quiz->id)->get_access_manager(time())->describe_rules());
        $this->assertStringContainsString('edit.php', $describe($quiz));
        $this->assertStringContainsString('edit.php', $describe($empty));
        $this->setUser($this->create_student());
        $this->assertStringContainsString('deck.php', $describe($quiz));
        $this->assertStringNotContainsString('edit.php', $describe($quiz));
        $this->assertSame('', $describe($empty));
    }

    /**
     * A quiz with cards, as administrator.
     *
     * @param int $count
     * @param array $settings
     * @param array[] $cards changes by place
     * @return array the quiz and the ids of its cards
     */
    private function quiz_with_cards(int $count, array $settings = [], array $cards = []): array {
        $quiz = $this->create_quiz($settings + ['warmup_duty' => settings::DUTY_ONCE]);
        $ids = [];
        for ($i = 0; $i < $count; $i++) {
            $ids[] = (int)$this->warmup->create_card(($cards[$i] ?? []) + ['quizid' => $quiz->id, 'title' => "Card $i"])->id;
        }
        return [$quiz, $ids];
    }

    /**
     * The way of a person, as a new request would see it.
     *
     * @param stdClass $quiz
     * @param stdClass $user
     * @param bool $all
     * @return walk
     */
    private function walk(stdClass $quiz, stdClass $user, bool $all = false): walk {
        $this->setUser($user);
        return new walk(quiz_settings::create($quiz->id, $user->id), (int)$user->id, $all);
    }
}
