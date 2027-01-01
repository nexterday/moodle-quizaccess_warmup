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
 * Tests for changing, ordering and copying cards.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup;

use context_course;
use context_module;
use context_user;
use moodle_exception;
use PHPUnit\Framework\Attributes\CoversClass;
use quizaccess_warmup\event\card_event;
use quizaccess_warmup\external\sort_cards;
use quizaccess_warmup\local\cards;
use quizaccess_warmup\local\deck;
use quizaccess_warmup\local\settings;
use quizaccess_warmup\local\sources;
use stdClass;

defined('MOODLE_INTERNAL') || die();
require_once(__DIR__ . '/quiz_testcase.php');
require_once(__DIR__ . '/../lib.php');

/**
 * Everything a teacher does with cards.
 */
#[CoversClass(cards::class)]
#[CoversClass(deck::class)]
#[CoversClass(sources::class)]
#[CoversClass(sort_cards::class)]
#[CoversClass(card_event::class)]
#[CoversClass(\quizaccess_warmup\event\card_created::class)]
#[CoversClass(\quizaccess_warmup\event\card_updated::class)]
#[CoversClass(\quizaccess_warmup\event\card_deleted::class)]
final class cards_test extends quiz_testcase {
    /**
     * Saves, changes, duplicates, moves and deletes cards, and writes it into the log.
     */
    public function test_life_of_a_card(): void {
        global $DB;
        $quiz = $this->create_quiz();
        $store = $this->store($quiz);
        $events = $this->redirectEvents();
        $first = $store->save((object)['type' => 'text', 'title' => ' p<0.05 ', 'content' => 'x', 'contentformat' => FORMAT_HTML]);
        $second = $store->save((object)['type' => 'slip', 'title' => 'Parallel', 'content' => '', 'contentformat' => FORMAT_HTML,
            'inpanel' => 1, 'everytime' => 1, 'config' => ['steps' => "a\n\nb", 'wrong' => 2, 'why' => 'c', 'evil' => 1]]);
        $this->assertSame('p<0.05', $first->title);
        $this->assertEquals(0, $second->inpanel);
        $this->assertSame(['steps' => "a\n\nb", 'wrong' => 2, 'why' => 'c', 'v' => 1], json_decode($second->config, true));

        $store->save((object)['id' => $first->id, 'type' => 'text', 'title' => 'Units', 'content' => 'y', 'contentformat' => 1]);
        $copy = $store->duplicate($first->id);
        $this->assertSame(['Units', 'Units', 'Parallel'], $this->titles($quiz));
        $this->assertEquals([$first->id, $copy->id, $second->id], array_keys(deck::cards($quiz->id)));
        $store->move($second->id, -1);
        $store->move($first->id, -1);
        $this->assertSame(['Units', 'Parallel', 'Units'], $this->titles($quiz));

        $DB->insert_record('quizaccess_warmup_answer', [
            'quizid' => $quiz->id, 'cardid' => $second->id, 'userid' => 2, 'response' => '1',
        ]);
        $store->delete($second->id);
        $this->assertSame(0, $DB->count_records('quizaccess_warmup_answer'));
        $this->assertSame(['Units', 'Units'], $this->titles($quiz));

        $names = [];
        foreach ($events->get_events() as $event) {
            if ($event instanceof card_event) {
                $names[] = substr(strrchr($event::class, '\\'), 1);
                $this->assertStringContainsString("'$quiz->cmid'", $event->get_description());
                $this->assertNotEmpty($event->get_url()->out() . $event::get_name());
            }
        }
        $this->assertSame(['card_created', 'card_created', 'card_updated', 'card_created', 'card_deleted'], $names);
    }

    /**
     * A card of another quiz is not found, whatever is asked for.
     */
    public function test_card_of_another_quiz(): void {
        global $DB;
        $store = $this->store($this->create_quiz());
        $other = $this->create_quiz();
        $foreign = $this->warmup->create_card(['quizid' => $other->id, 'title' => 'Foreign']);
        $calls = [
            fn() => $store->get($foreign->id), fn() => $store->delete($foreign->id), fn() => $store->duplicate($foreign->id),
            fn() => $store->move($foreign->id, 1),
            fn() => $store->save((object)['id' => $foreign->id, 'type' => 'text', 'title' => 'Mine', 'contentformat' => 1]),
        ];
        foreach ($calls as $call) {
            try {
                $call();
                $this->fail('The card was found.');
            } catch (\dml_missing_record_exception) {
                $this->assertSame('Foreign', $DB->get_field('quizaccess_warmup_card', 'title', ['id' => $foreign->id]));
            }
        }
        $store->sort([$foreign->id]);
        $this->assertEquals($foreign->sortorder, $DB->get_field('quizaccess_warmup_card', 'sortorder', ['id' => $foreign->id]));
    }

    /**
     * The order comes from the browser: wrong, double and missing numbers do no harm.
     */
    public function test_sort_by_web_service(): void {
        $quiz = $this->create_quiz();
        $ids = [];
        foreach (['A', 'B', 'C', 'D'] as $title) {
            $ids[$title] = (int)$this->warmup->create_card(['quizid' => $quiz->id, 'title' => $title])->id;
        }
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->setUser($teacher);
        sort_cards::execute($quiz->cmid, [$ids['C'], $ids['A'], $ids['C'], 999999]);
        $this->assertSame(['C', 'A', 'B', 'D'], $this->titles($quiz));

        $this->setUser($this->create_student());
        $this->expectException(\required_capability_exception::class);
        sort_cards::execute($quiz->cmid, [$ids['D']]);
    }

    /**
     * A quiz never has more cards than allowed, and a copy that does not fit copies nothing.
     */
    public function test_limit(): void {
        global $DB;
        $quiz = $this->create_quiz();
        for ($i = 0; $i < deck::MAX_CARDS - 1; $i++) {
            $card = $this->warmup->create_card(['quizid' => $quiz->id]);
        }
        $store = $this->store($quiz);
        $this->assertSame(1, $store->room());
        try {
            $store->copy([$card, $card], context_module::instance($quiz->cmid));
            $this->fail('Too many cards were copied.');
        } catch (moodle_exception $e) {
            $this->assertSame('toomanycards', $e->errorcode);
        }
        $this->assertSame(deck::MAX_CARDS - 1, $DB->count_records('quizaccess_warmup_card'));
        $store->duplicate($card->id);
        $this->expectException(moodle_exception::class);
        $store->duplicate($card->id);
    }

    /**
     * A copy has its own files, and deleting the original leaves them alone.
     */
    public function test_copy_with_files(): void {
        $from = $this->create_quiz();
        $to = $this->create_quiz();
        $card = $this->warmup->create_card(['quizid' => $from->id, 'content' => '<img src="@@PLUGINFILE@@/circuit.png" alt="">']);
        $context = context_module::instance($from->cmid);
        $storage = get_file_storage();
        $storage->create_file_from_string(['contextid' => $context->id, 'component' => 'quizaccess_warmup', 'filearea' => 'content',
            'itemid' => $card->id, 'filepath' => '/', 'filename' => 'circuit.png'], 'picture');
        $new = $this->store($to)->copy([$card], $context)[0];
        $this->store($from)->delete($card->id);
        $target = context_module::instance($to->cmid);
        $file = $storage->get_file($target->id, 'quizaccess_warmup', 'content', $new->id, '/', 'circuit.png');
        $this->assertSame('picture', $file->get_content());
        $this->assertTrue($storage->is_area_empty($context->id, 'quizaccess_warmup', 'content', $card->id));
    }

    /**
     * Who may copy from where.
     */
    public function test_sources(): void {
        $generator = $this->getDataGenerator();
        $target = $this->create_quiz();
        $teacher = $generator->create_and_enrol($this->course, 'editingteacher');
        $near = $generator->create_course(['category' => $this->course->category]);
        $far = $generator->create_course(['category' => $generator->create_category()->id]);
        $mine = $generator->create_course(['category' => $far->category]);
        $generator->enrol_user($teacher->id, $mine->id, 'editingteacher');
        $generator->enrol_user($teacher->id, $far->id, 'student');
        $expected = [];
        // Course of the source, its sharing, and whether it is offered.
        $cases = [
            [$this->course, 0, 1], [$near, 0, 0], [$near, 1, 0], [$near, 2, 1], [$far, 2, 0], [$far, 1, 0], [$mine, 0, 1],
        ];
        foreach ($cases as [$course, $sharing, $found]) {
            $quiz = $generator->create_module('quiz', ['course' => $course->id, 'warmup_duty' => 2, 'warmup_sharing' => $sharing]);
            $this->warmup->create_card(['quizid' => $quiz->id]);
            if ($found) {
                $expected[] = (int)$quiz->id;
            }
        }
        $generator->create_module('quiz', ['course' => $this->course->id]);
        $this->setUser($teacher);
        $this->assertEqualsCanonicalizing($expected, array_keys(sources::find($this->course, $target->id)));
    }

    /**
     * Within a course, sharing opens the cards for somebody who may edit one quiz only.
     */
    public function test_sharing_within_the_course(): void {
        global $DB;
        $target = $this->create_quiz();
        $open = $this->create_quiz(['warmup_duty' => 2, 'warmup_sharing' => settings::SHARING_COURSE]);
        $closed = $this->create_quiz(['warmup_duty' => 2]);
        foreach ([$open, $closed] as $quiz) {
            $this->warmup->create_card(['quizid' => $quiz->id]);
        }
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('quizaccess/warmup:manage', CAP_PREVENT, $role, context_course::instance($this->course->id)->id, true);
        $this->setUser($teacher);
        $this->assertEquals([$open->id], array_keys(sources::find($this->course, $target->id)));
    }

    /**
     * Pictures are sent to people who may attempt the quiz, and a wrong address finds nothing.
     */
    public function test_files_need_the_right_address(): void {
        $quiz = $this->create_quiz();
        $other = $this->create_quiz();
        $card = $this->warmup->create_card(['quizid' => $other->id]);
        [$course, $cm] = get_course_and_cm_from_cmid($quiz->cmid);
        $context = context_module::instance($quiz->cmid);
        $this->setUser($this->create_student());
        $send = function ($area, $args, $from = null) use ($course, $cm, $context) {
            return quizaccess_warmup_pluginfile($course, $cm, $from ?? $context, $area, $args, false);
        };
        $this->assertFalse($send('content', [$card->id, 'circuit.png']));
        $this->assertFalse($send('answers', [$card->id, 'circuit.png']));
        $this->assertFalse($send('content', [$card->id]));
        $this->assertFalse($send('content', [$card->id, 'x'], context_course::instance($this->course->id)));
    }

    /**
     * The preview shows what is in the form, also unfinished, and only to people who may edit.
     */
    public function test_preview(): void {
        $quiz = $this->create_quiz();
        $context = context_module::instance($quiz->cmid);
        $args = ['context' => $context, 'type' => 'flash', 'data' => http_build_query([
            'title' => 'A & B',
            'content_editor' => ['text' => '<p>Front<script>x</script></p>', 'format' => 1],
            'cfg_back' => 'U<I',
        ], '', '&')];
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher'));
        $html = quizaccess_warmup_output_fragment_preview($args);
        $this->assertStringContainsString('A &amp; B', $html);
        $this->assertStringContainsString('U&lt;I', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertSame('', quizaccess_warmup_output_fragment_preview(['type' => 'gone'] + $args));
        foreach (['title[]=1&content_editor=x&cfg_back[]=1&film_filemanager[]=2', ''] as $data) {
            $this->assertStringContainsString('warmup-card', quizaccess_warmup_output_fragment_preview(['data' => $data] + $args));
        }
        $this->setUser($this->create_student());
        $this->expectException(\required_capability_exception::class);
        quizaccess_warmup_output_fragment_preview($args);
    }

    /**
     * The editor shows every card, warns about surprises, and a card of a missing plugin does not break it.
     */
    public function test_editor_page(): void {
        global $PAGE;
        $quiz = $this->create_quiz(['warmup_duty' => settings::DUTY_EACH]);
        $this->warmup->create_card(['quizid' => $quiz->id, 'title' => '<b>Ann</b> & co']);
        $this->warmup->create_card(['quizid' => $quiz->id, 'type' => 'gone', 'title' => 'Old']);
        [$course, $cm] = get_course_and_cm_from_cmid($quiz->cmid);
        $PAGE->set_url('/mod/quiz/accessrule/warmup/edit.php', ['cmid' => $quiz->cmid]);
        $PAGE->set_cm($cm, $course);
        $access = local\access::page($course, $cm, 'quizaccess/warmup:manage');
        $html = $PAGE->get_renderer('core')->render(new output\editor($access));
        $this->assertStringContainsString('&lt;b&gt;Ann&lt;/b&gt; &amp; co', $html);
        $this->assertStringNotContainsString('<b>Ann', $html);
        $this->assertStringContainsString(s(get_string('noteeverytime', 'quizaccess_warmup')), $html);
        $this->assertStringContainsString(get_string('unknowntype', 'quizaccess_warmup'), $html);
        $this->assertStringNotContainsString('[[', $html);
        $this->setUser($this->create_student());
        $this->expectException(\required_capability_exception::class);
        local\access::page($course, $cm, 'quizaccess/warmup:manage');
    }

    /**
     * The cards of a quiz.
     *
     * @param stdClass $quiz
     * @return cards
     */
    private function store(stdClass $quiz): cards {
        return new cards((int)$quiz->id, context_module::instance($quiz->cmid));
    }

    /**
     * Titles in their order.
     *
     * @param stdClass $quiz
     * @return string[]
     */
    private function titles(stdClass $quiz): array {
        return array_values(array_column(deck::cards((int)$quiz->id), 'title'));
    }
}
