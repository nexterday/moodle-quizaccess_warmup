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
 * Tests for the kinds of cards.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup;

use context_module;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use quizaccess_warmup\card\base;
use quizaccess_warmup\card\question;
use quizaccess_warmup\hook\card_types;
use quizaccess_warmup\local\cardtypes;
use quizaccess_warmup\local\cardview;
use stdClass;

defined('MOODLE_INTERNAL') || die();
require_once(__DIR__ . '/quiz_testcase.php');

/**
 * What the kinds store, how they look, and how answers are judged.
 */
#[CoversClass(base::class)]
#[CoversClass(question::class)]
#[CoversClass(\quizaccess_warmup\card\text::class)]
#[CoversClass(\quizaccess_warmup\card\formula::class)]
#[CoversClass(\quizaccess_warmup\card\flash::class)]
#[CoversClass(\quizaccess_warmup\card\film::class)]
#[CoversClass(\quizaccess_warmup\card\example::class)]
#[CoversClass(\quizaccess_warmup\card\slip::class)]
#[CoversClass(\quizaccess_warmup\card\rules::class)]
#[CoversClass(cardtypes::class)]
#[CoversClass(cardview::class)]
#[CoversClass(card_types::class)]
final class card_test extends quiz_testcase {
    /**
     * Numbers as people type them.
     *
     * @return array[]
     */
    public static function numbers(): array {
        return [
            ['92', 92.0], ['92,5', 92.5], ['-0.5', -0.5], ["\u{2212}3", -3.0], ['1 000', 1000.0], ["1'000", 1000.0],
            ['1,000.5', null],
            ['1.6e-19', 1.6e-19], ['1.6 * 10^-19', 1.6e-19], ["1,6\u{00B7}10^(-19)", 1.6e-19], ['5x10^3', 5000.0],
            ['', null], ['abc', null], ['1e999', null], ['0x1A', null], ['92 V', null],
        ];
    }

    /**
     * Numbers are read in the usual notations, and nothing else counts as a number.
     *
     * @param string $text
     * @param float|null $expected
     */
    #[DataProvider('numbers')]
    public function test_number(string $text, ?float $expected): void {
        if ($expected === null) {
            $this->assertNull(question::number($text));
        } else {
            $this->assertEqualsWithDelta($expected, question::number($text), abs($expected) * 1e-9);
        }
    }

    /**
     * Configuration, answer and verdict.
     *
     * @return array[]
     */
    public static function answers(): array {
        $choice = ['kind' => 'choice', 'options' => ['', '20 ohm', '10 ohm', ' ', '40 ohm'], 'right' => 2];
        $number = ['kind' => 'number', 'value' => '230', 'tolerance' => '2', 'unit' => 'V'];
        $slip = ['steps' => "1/R = 1/20 + 1/20\n\n1/R = 1/10\n \nR = 20", 'wrong' => 3];
        return [
            'choice, empty ones left out, right' => ['question', $choice, '1', true],
            'choice, wrong' => ['question', $choice, '0', false],
            'choice, no such answer' => ['question', $choice, '3', null],
            'choice, text' => ['question', $choice, 'x', null],
            'number in the tolerance' => ['question', $number, '231,9', true],
            'number on the edge' => ['question', $number, '232', true],
            'number outside' => ['question', $number, '232.1', false],
            'number with its unit' => ['question', $number, '230 V', true],
            'number with another unit' => ['question', $number, '230 A', null],
            'percent' => ['question', ['kind' => 'number', 'value' => 200, 'tolerance' => 5, 'percent' => 1], '190', true],
            'percent outside' => ['question', ['value' => 200, 'tolerance' => 5, 'percent' => 1] + $number, '189', false],
            'percent, negative' => ['question', ['value' => -200, 'tolerance' => 5, 'percent' => 1] + $number, '-205', true],
            'rounding of the computer' => ['question', ['kind' => 'number', 'value' => '0.2'], (string)(0.3 - 0.1), true],
            'true' => ['question', ['kind' => 'truefalse', 'truth' => 1], '1', true],
            'false' => ['question', ['kind' => 'truefalse', 'truth' => 0], '1', false],
            'neither' => ['question', ['kind' => 'truefalse', 'truth' => 0], '2', null],
            'slip found' => ['slip', $slip, '3', true],
            'another step' => ['slip', $slip, '1', false],
            'no such step' => ['slip', $slip, '4', null],
        ];
    }

    /**
     * Answers are judged, and what is no answer is no mistake.
     *
     * @param string $kind
     * @param array $config
     * @param string $response
     * @param bool|null $expected
     */
    #[DataProvider('answers')]
    public function test_judge(string $kind, array $config, string $response, ?bool $expected): void {
        $type = cardtypes::get($kind);
        $this->assertSame($expected, $type->judge($type->clean($config), $response));
    }

    /**
     * Cleaning twice changes nothing, and every kind can be shown with an empty or a broken configuration.
     */
    public function test_every_kind_survives_broken_data(): void {
        $quiz = $this->create_quiz();
        $view = $this->view($quiz);
        $this->assertCount(8, cardtypes::all());
        foreach (array_keys(cardtypes::all()) as $key) {
            $type = cardtypes::get($key);
            $this->assertNotEmpty($type::name() . $type::hint());
            foreach (['', '[]', 'broken', '{"steps":["x"],"options":"y","show":3,"url":{},"back":[1]}'] as $config) {
                $clean = $type->clean(cardview::config((object)['config' => $config]));
                $this->assertEquals($clean, $type->clean($clean), $key);
                $card = $this->warmup->create_card(['quizid' => $quiz->id, 'type' => $key, 'config' => $config]);
                $this->assertNotNull($view->export($card), $key);
            }
        }
        $gone = $this->warmup->create_card(['quizid' => $quiz->id, 'type' => 'gone']);
        $this->assertNull($view->export($gone));
    }

    /**
     * The page of a learner does not tell the answer, the preview of a teacher does.
     */
    public function test_answer_is_not_in_the_page(): void {
        $quiz = $this->create_quiz();
        $cards = [
            ['type' => 'question', 'config' => ['kind' => 'number', 'value' => 4711, 'why' => 'Divide U by R']],
            ['type' => 'question', 'config' => ['options' => ['A', 'B'], 'right' => 1, 'why' => 'Divide U by R']],
            ['type' => 'slip', 'config' => ['steps' => "a\n\nb", 'wrong' => 2, 'why' => 'Divide U by R']],
        ];
        foreach ($cards as $data) {
            $card = $this->warmup->create_card(['quizid' => $quiz->id, 'config' => json_encode($data['config'])] + $data);
            $page = json_encode($this->view($quiz)->export($card));
            $this->assertStringNotContainsString('Divide U by R', $page);
            $this->assertStringNotContainsString('4711', $page);
            $this->assertStringNotContainsString('"right"', $page);
            $this->assertStringContainsString('Divide U by R', $this->view($quiz, true)->export($card)['solution']);
        }
    }

    /**
     * Scripts are removed, signs stay, and an address can only lead to the web.
     */
    public function test_texts_are_safe(): void {
        $quiz = $this->create_quiz();
        $card = $this->warmup->create_card([
            'quizid' => $quiz->id, 'type' => 'flash', 'title' => '<b>p<0.05</b> & "x"',
            'content' => '<p onclick="alert(1)">Front<script>alert(1)</script></p>',
            'config' => json_encode(['back' => "a<b & c\n<img src=x onerror=alert(1)>"]),
        ]);
        $export = $this->view($quiz)->export($card);
        $this->assertSame('&lt;b&gt;p&lt;0.05&lt;/b&gt; &amp; "x"', str_replace('&quot;', '"', $export['title']));
        $this->assertStringNotContainsString('<script', $export['body']);
        $this->assertStringNotContainsString('onclick', $export['body']);
        $this->assertStringContainsString('a&lt;b &amp; c<br', $export['body']);
        $this->assertStringNotContainsString('<img', $export['body']);

        $film = cardtypes::get('film');
        foreach (['javascript:alert(1)', 'data:text/html,x', 'ftp://example.com/a', '//example.com', 'https://', 'x'] as $url) {
            $this->assertSame('', $film->clean(['url' => $url])['url'], $url);
        }
        $this->assertSame('https://example.com/wave.mp4', $film->clean(['url' => ' https://example.com/wave.mp4 '])['url']);
    }

    /**
     * The player of another site waits in a template, so the browser asks for nothing before the click.
     */
    public function test_film_from_outside_waits(): void {
        $quiz = $this->create_quiz();
        $card = $this->warmup->create_card(['quizid' => $quiz->id, 'type' => 'film',
            'config' => json_encode(['url' => 'https://example.com/wave.mp4'])]);
        $body = $this->view($quiz)->export($card)['body'];
        $outside = preg_replace('~<template>.*?</template>~s', '', $body);
        $this->assertStringContainsString('<template>', $body);
        $this->assertDoesNotMatchRegularExpression('/<(iframe|video|source|audio)/', $outside);
        $this->assertStringContainsString('href="https://example.com/wave.mp4"', $outside);
    }

    /**
     * The card with the rules follows the quiz and the exceptions of the reader.
     */
    public function test_rules_follow_the_quiz(): void {
        global $DB;
        $quiz = $this->create_quiz(['timelimit' => 1800, 'attempts' => 1, 'navmethod' => 'sequential']);
        $student = $this->create_student();
        $DB->insert_record('quiz_overrides', ['quiz' => $quiz->id, 'userid' => $student->id, 'timelimit' => 2700, 'attempts' => 2]);
        $card = $this->warmup->create_card(['quizid' => $quiz->id, 'type' => 'rules',
            'config' => json_encode(['allowed' => "A ruler\n\nA calculator & paper"])]);
        $body = $this->view($quiz)->export($card)['body'];
        $this->assertStringContainsString('You have 30 mins.', $body);
        $this->assertStringContainsString('You have one attempt.', $body);
        $this->assertStringContainsString('You cannot go back', $body);
        $this->assertStringNotContainsString('closes', $body);
        $this->assertSame(1, substr_count($body, '<li>A calculator &amp; paper</li>'));

        $own = \mod_quiz\quiz_settings::create($quiz->id, $student->id)->get_quiz();
        $body = (new cardview(context_module::instance($quiz->cmid), $own))->export($card)['body'];
        $this->assertStringContainsString('You have 45 mins.', $body);
        $this->assertStringContainsString('You have 2 attempts.', $body);
    }

    /**
     * Each kind says what is missing.
     */
    public function test_problems(): void {
        $problems = function (string $kind, array $config, bool $content = true): array {
            $type = cardtypes::get($kind);
            return array_keys($type->problems($type->clean($config), $content));
        };
        $this->assertSame(['content_editor'], $problems('text', [], false));
        $this->assertSame(['cfg_rows'], $problems('formula', [], false));
        $this->assertSame([], $problems('formula', ['rows' => 'Ohm | U = RI'], false));
        $this->assertSame(['cfg_back'], $problems('flash', []));
        $this->assertSame(['optiongroup0'], $problems('question', ['options' => ['one']]));
        $this->assertSame(['optiongroup0'], $problems('question', ['options' => ['one', 'two', ''], 'right' => 2]));
        $this->assertSame([], $problems('question', ['options' => ['one', 'two'], 'right' => 1]));
        $this->assertSame(['cfg_value'], $problems('question', ['kind' => 'number', 'value' => 'many']));
        $this->assertSame(['cfg_steps', 'cfg_why'], $problems('slip', ['steps' => 'only one']));
        $this->assertSame(['cfg_wrong'], $problems('slip', ['steps' => "a\n\nb", 'wrong' => 3, 'why' => 'x']));
        $this->assertSame(['rulesgroup'], $problems('rules', ['show' => []], false));
    }

    /**
     * Another plugin adds a kind; the site can stop offering one.
     */
    public function test_kinds_of_others(): void {
        $text = new class extends base {
            #[\Override]
            public static function key(): string {
                return 'quote';
            }

            #[\Override]
            public static function icon(): string {
                return 'fa-quote-left';
            }

            #[\Override]
            public function export(stdClass $card, array $config, cardview $view): array {
                return [];
            }
        };
        $this->redirectHook(card_types::class, fn(card_types $hook) => $hook->add($text::class));
        $this->assertSame($text::class, cardtypes::all()['quote'] ?? '');
        $this->stopHookRedirections();

        set_config('hiddentypes', 'film,slip', 'quizaccess_warmup');
        $this->assertArrayNotHasKey('film', cardtypes::offered());
        $this->assertCount(6, cardtypes::offered());
        $this->assertNotNull(cardtypes::get('film'));

        $hook = new card_types();
        $hook->add(stdClass::class);
        $hook->add($text::class);
        $hook->add($text::class);
        $this->assertDebuggingCalledCount(2);
        $this->assertCount(1, $hook->all());
    }

    /**
     * The view of a quiz.
     *
     * @param stdClass $quiz
     * @param bool $preview
     * @return cardview
     */
    private function view(stdClass $quiz, bool $preview = false): cardview {
        $settings = \mod_quiz\quiz_settings::create($quiz->id)->get_quiz();
        return new cardview(context_module::instance($quiz->cmid), $settings, $preview);
    }
}
