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
 * Base of all kinds of cards.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup\card;

use core_text;
use MoodleQuickForm;
use quizaccess_warmup\local\cardview;
use stdClass;

/**
 * One kind of card.
 *
 * A kind decides which fields the editor shows, what is stored of them, and what people see. It never reads the request and
 * never writes to the database. Other plugins can add kinds through {@see \quizaccess_warmup\hook\card_types}.
 *
 * The fields of a kind are called "cfg_name" in the form and "name" in the stored configuration.
 */
abstract class base {
    /** Longest text in one field of a card. */
    public const MAX_TEXT = 5000;
    /** Most steps, rows or lines in one card. */
    public const MAX_PARTS = 20;

    /**
     * Short name, stored with each card. At most 30 characters, unique among all kinds.
     *
     * @return string
     */
    abstract public static function key(): string;

    /**
     * Name for people.
     *
     * @return string
     */
    public static function name(): string {
        return get_string('type_' . static::key(), 'quizaccess_warmup');
    }

    /**
     * One sentence about what the card is good for.
     *
     * @return string
     */
    public static function hint(): string {
        return get_string('type_' . static::key() . '_hint', 'quizaccess_warmup');
    }

    /**
     * Class of the Font Awesome icon.
     *
     * @return string
     */
    abstract public static function icon(): string;

    /**
     * Whether the card can stay at hand during the attempt. Questions cannot: they would look like a part of the quiz.
     *
     * @return bool
     */
    public static function fits_panel(): bool {
        return true;
    }

    /**
     * Label of the large text field.
     *
     * @return string
     */
    public function content_label(): string {
        return get_string('content', 'quizaccess_warmup');
    }

    /**
     * Adds the own fields to the form.
     *
     * @param MoodleQuickForm $mform
     */
    public function add_fields(MoodleQuickForm $mform): void {
    }

    /**
     * Brings a configuration from a form, a backup or a copy into its allowed shape. Unknown parts are dropped.
     *
     * @param array $config
     * @return array
     */
    public function clean(array $config): array {
        return [];
    }

    /**
     * What is still missing before the card makes sense.
     *
     * @param array $config cleaned configuration
     * @param bool $hascontent whether the large text field is filled
     * @return string[] message by name of the form field
     */
    public function problems(array $config, bool $hascontent): array {
        return $hascontent ? [] : ['content_editor' => get_string('required')];
    }

    /**
     * Values for the form, where they differ from the stored ones.
     *
     * @param array $config
     * @return array
     */
    public function for_form(array $config): array {
        return $config;
    }

    /**
     * Template of the inner part of the card.
     *
     * @return string
     */
    public function template(): string {
        return 'quizaccess_warmup/card_' . static::key();
    }

    /**
     * Data for the template. Nothing that gives an answer away may be in it, unless the view is a preview for teachers.
     *
     * @param stdClass $card
     * @param array $config
     * @param cardview $view
     * @return array
     */
    abstract public function export(stdClass $card, array $config, cardview $view): array;

    /**
     * Whether the card asks something.
     *
     * @return bool
     */
    public function asks(): bool {
        return false;
    }

    /**
     * Judges an answer.
     *
     * @param array $config
     * @param string $response
     * @return bool|null null if this is no answer at all, such as letters instead of a number
     */
    public function judge(array $config, string $response): ?bool {
        return null;
    }

    /**
     * What is shown after an answer.
     *
     * @param array $config
     * @param cardview $view
     * @return array with right (HTML, the right answer) and why (HTML, the explanation), both can be empty
     */
    public function solution(array $config, cardview $view): array {
        return ['right' => '', 'why' => ''];
    }

    /**
     * A text from anywhere, with valid characters, without space around it and not longer than allowed.
     *
     * @param mixed $value
     * @param int $max
     * @return string
     */
    protected static function text(mixed $value, int $max = self::MAX_TEXT): string {
        $value = is_scalar($value) ? str_replace("\r", '', fix_utf8((string)$value)) : '';
        return trim(core_text::substr(trim($value), 0, $max));
    }

    /**
     * Cuts a text into steps at empty lines. This is how a worked solution looks when somebody pastes it.
     *
     * @param string $text
     * @return string[]
     */
    protected static function steps(string $text): array {
        $steps = preg_split('/\n[ \t]*\n\s*/', $text, self::MAX_PARTS, PREG_SPLIT_NO_EMPTY);
        return array_values(array_filter(array_map('trim', $steps ?: []), fn($step) => $step !== ''));
    }

    /**
     * Cuts a text into its lines and leaves empty ones out.
     *
     * @param string $text
     * @return string[]
     */
    protected static function lines(string $text): array {
        $lines = array_filter(array_map('trim', explode("\n", $text)), fn($line) => $line !== '');
        return array_slice(array_values($lines), 0, self::MAX_PARTS);
    }

    /**
     * Adds a text area for plain text with formulas.
     *
     * @param MoodleQuickForm $mform
     * @param string $name without the prefix
     * @param int $rows
     */
    protected static function add_textarea(MoodleQuickForm $mform, string $name, int $rows = 4): void {
        $label = static::key() . '_' . $name;
        $mform->addElement('textarea', 'cfg_' . $name, get_string($label, 'quizaccess_warmup'), [
            'rows' => $rows, 'maxlength' => self::MAX_TEXT, 'class' => 'w-100',
        ]);
        $mform->setType('cfg_' . $name, PARAM_RAW);
        $mform->addHelpButton('cfg_' . $name, $label, 'quizaccess_warmup');
    }
}
