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
 * Tests for the side panel during an attempt.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup;

use core\hook\output\before_footer_html_generation;
use moodle_page;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use quizaccess_warmup\local\deck;
use quizaccess_warmup\local\settings;
use stdClass;

defined('MOODLE_INTERNAL') || die();
require_once(__DIR__ . '/quiz_testcase.php');

/**
 * Where the panel appears and what is in it.
 */
#[CoversClass(hook_callbacks::class)]
#[CoversClass(deck::class)]
#[CoversClass(settings::class)]
final class panel_test extends quiz_testcase {
    /**
     * Pages, settings, and whether the panel is there.
     *
     * @return array[]
     */
    public static function pages(): array {
        return [
            'attempt' => ['mod-quiz-attempt', [], true],
            'summary' => ['mod-quiz-summary', [], true],
            'review' => ['mod-quiz-review', [], false],
            'page of the quiz' => ['mod-quiz-view', [], false],
            'panel off' => ['mod-quiz-attempt', ['warmup_panel' => 0], false],
            'warm-up off' => ['mod-quiz-attempt', ['warmup_duty' => 0], false],
        ];
    }

    /**
     * The panel appears in running attempts only, and only if the teacher wants it.
     *
     * @param string $pagetype
     * @param array $settings
     * @param bool $expected
     */
    #[DataProvider('pages')]
    public function test_where(string $pagetype, array $settings, bool $expected): void {
        $quiz = $this->create_quiz($settings + ['warmup_duty' => settings::DUTY_ONCE, 'warmup_panel' => 1]);
        $this->warmup->create_card(['quizid' => $quiz->id, 'inpanel' => 1]);
        $this->assertSame($expected, $this->panel($quiz, $pagetype) !== '');
    }

    /**
     * Only released cards are in it, texts are safe, and a card that fails does not stop the exam.
     */
    public function test_content(): void {
        $quiz = $this->create_quiz(['warmup_duty' => settings::DUTY_ONCE, 'warmup_panel' => 1]);
        $this->assertSame('', $this->panel($quiz, 'mod-quiz-attempt'));
        $this->warmup->create_card(['quizid' => $quiz->id, 'title' => 'Not released']);
        $this->warmup->create_card(['quizid' => $quiz->id, 'inpanel' => 1, 'type' => 'gone', 'title' => 'Old']);
        $this->assertSame('', $this->panel($quiz, 'mod-quiz-attempt'));
        $this->warmup->create_card(['quizid' => $quiz->id, 'inpanel' => 1, 'title' => '<b>A</b> & B', 'type' => 'formula',
            'config' => json_encode(['rows' => 'Ohm | a<b'])]);
        $html = $this->panel($quiz, 'mod-quiz-attempt');
        $this->assertStringContainsString('&lt;b&gt;A&lt;/b&gt; &amp; B', $html);
        $this->assertStringContainsString('a&lt;b', $html);
        $this->assertStringNotContainsString('Not released', $html);
        $this->assertStringNotContainsString('<input', $html);
        $this->assertStringNotContainsString('[[', $html);
        $this->assertSame(1, substr_count($html, '<details class="warmup-panelcard"'));
    }

    /**
     * Pages without an activity, and pages of other activities, are left alone.
     */
    public function test_other_pages(): void {
        $page = new moodle_page();
        $page->set_context(\context_system::instance());
        $page->set_pagetype('mod-quiz-attempt');
        $this->assertSame('', $this->html($page));
        $forum = $this->getDataGenerator()->create_module('forum', ['course' => $this->course->id]);
        $this->assertSame('', $this->panel($forum, 'mod-quiz-attempt'));
    }

    /**
     * The panel on a page of a quiz.
     *
     * @param stdClass $module
     * @param string $pagetype
     * @return string
     */
    private function panel(stdClass $module, string $pagetype): string {
        [$course, $cm] = get_course_and_cm_from_cmid($module->cmid);
        $page = new moodle_page();
        $page->set_url('/mod/quiz/view.php', ['id' => $module->cmid]);
        $page->set_cm($cm, $course);
        $page->set_pagetype($pagetype);
        return $this->html($page);
    }

    /**
     * What the plugin adds to a page.
     *
     * @param moodle_page $page
     * @return string
     */
    private function html(moodle_page $page): string {
        $hook = new before_footer_html_generation($page->get_renderer('core'));
        hook_callbacks::add_panel($hook);
        return $hook->get_output();
    }
}
