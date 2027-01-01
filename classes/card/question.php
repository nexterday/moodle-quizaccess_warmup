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
 * Card with a small question.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup\card;

use MoodleQuickForm;
use quizaccess_warmup\local\cardview;
use stdClass;

/**
 * One question to warm up: choice, number, or true and false. It gives no mark.
 *
 * It is not a question of the question bank, because a second question form beside the quiz would use the same ids.
 */
class question extends base {
    /** Most answers to choose from. */
    public const MAX_OPTIONS = 6;
    /** The kinds of questions. */
    public const KINDS = ['choice', 'number', 'truefalse'];

    #[\Override]
    public static function key(): string {
        return 'question';
    }

    #[\Override]
    public static function icon(): string {
        return 'fa-circle-question';
    }

    #[\Override]
    public static function fits_panel(): bool {
        return false;
    }

    #[\Override]
    public function content_label(): string {
        return get_string('question_content', 'quizaccess_warmup');
    }

    #[\Override]
    public function add_fields(MoodleQuickForm $mform): void {
        $kinds = [];
        foreach (self::KINDS as $kind) {
            $kinds[$kind] = get_string('question_' . $kind, 'quizaccess_warmup');
        }
        $mform->addElement('select', 'cfg_kind', get_string('question_kind', 'quizaccess_warmup'), $kinds);

        for ($i = 0; $i < self::MAX_OPTIONS; $i++) {
            $number = $i + 1;
            $group = [
                $mform->createElement('radio', 'cfg_right', '', '', $i, [
                    'aria-label' => get_string('question_isright', 'quizaccess_warmup', $number),
                ]),
                $mform->createElement('text', "cfg_options[$i]", get_string('question_option', 'quizaccess_warmup', $number), [
                    'size' => 45, 'maxlength' => 500,
                ]),
            ];
            $label = get_string('question_option', 'quizaccess_warmup', $number);
            $mform->addGroup($group, "optiongroup$i", $label, ' ', false);
            $mform->setType("cfg_options[$i]", PARAM_RAW);
            $mform->hideIf("optiongroup$i", 'cfg_kind', 'neq', 'choice');
        }
        $mform->setType('cfg_right', PARAM_INT);
        $mform->setDefault('cfg_right', 0);
        $mform->addHelpButton('optiongroup0', 'question_options', 'quizaccess_warmup');

        $mform->addElement('text', 'cfg_value', get_string('question_value', 'quizaccess_warmup'), ['size' => 12]);
        $mform->setType('cfg_value', PARAM_RAW_TRIMMED);
        $tolerance = [
            $mform->createElement('text', 'cfg_tolerance', get_string('question_tolerance', 'quizaccess_warmup'), ['size' => 6]),
            $mform->createElement('select', 'cfg_percent', get_string('question_toleranceunit', 'quizaccess_warmup'), [
                0 => get_string('question_absolute', 'quizaccess_warmup'), 1 => '%',
            ]),
        ];
        $mform->addGroup($tolerance, 'tolerancegroup', get_string('question_tolerance', 'quizaccess_warmup'), ' ', false);
        $mform->setType('cfg_tolerance', PARAM_RAW_TRIMMED);
        $mform->addElement('text', 'cfg_unit', get_string('question_unit', 'quizaccess_warmup'), ['size' => 12, 'maxlength' => 30]);
        $mform->setType('cfg_unit', PARAM_RAW_TRIMMED);
        foreach (['cfg_value', 'tolerancegroup', 'cfg_unit'] as $field) {
            $mform->hideIf($field, 'cfg_kind', 'neq', 'number');
        }

        $mform->addElement('select', 'cfg_truth', get_string('question_truth', 'quizaccess_warmup'), [
            1 => get_string('true', 'quizaccess_warmup'), 0 => get_string('false', 'quizaccess_warmup'),
        ]);
        $mform->hideIf('cfg_truth', 'cfg_kind', 'neq', 'truefalse');
        self::add_textarea($mform, 'why', 3);
    }

    #[\Override]
    public function clean(array $config): array {
        $kind = $config['kind'] ?? '';
        $clean = ['kind' => in_array($kind, self::KINDS, true) ? $kind : self::KINDS[0]];
        // Empty answers are left out, so the number of the right one moves with them.
        $options = [];
        $right = -1;
        $given = is_array($config['options'] ?? null) ? array_slice($config['options'], 0, self::MAX_OPTIONS) : [];
        foreach (array_values($given) as $i => $option) {
            if (($option = self::text($option, 500)) !== '') {
                $right = $i === (int)($config['right'] ?? 0) ? count($options) : $right;
                $options[] = $option;
            }
        }
        $number = fn($name) => self::number(is_scalar($config[$name] ?? null) ? (string)$config[$name] : '');
        return $clean + [
            'options' => $options,
            'right' => $right,
            'value' => $number('value'),
            'tolerance' => abs($number('tolerance') ?? 0.0),
            'percent' => (int)!empty($config['percent']),
            'unit' => self::text($config['unit'] ?? '', 30),
            'truth' => (int)!empty($config['truth'] ?? 1),
            'why' => self::text($config['why'] ?? ''),
        ];
    }

    #[\Override]
    public function problems(array $config, bool $hascontent): array {
        $problems = parent::problems($config, $hascontent);
        if ($config['kind'] === 'choice') {
            if (count($config['options']) < 2) {
                $problems['optiongroup0'] = get_string('question_twooptions', 'quizaccess_warmup');
            } else if ($config['right'] < 0) {
                $problems['optiongroup0'] = get_string('question_noright', 'quizaccess_warmup');
            }
        } else if ($config['kind'] === 'number' && $config['value'] === null) {
            $problems['cfg_value'] = get_string('question_notnumber', 'quizaccess_warmup');
        }
        return $problems;
    }

    #[\Override]
    public function for_form(array $config): array {
        $config['value'] = $config['value'] === null ? '' : self::show_number($config['value']);
        $config['tolerance'] = self::show_number($config['tolerance']);
        return $config;
    }

    #[\Override]
    public function export(stdClass $card, array $config, cardview $view): array {
        $options = [];
        foreach ($config['kind'] === 'truefalse' ? ['1', '0'] : array_keys($config['options']) as $value) {
            $options[] = [
                'value' => (string)$value,
                'id' => 'warmup-' . $card->id . '-' . $value,
                'label' => $config['kind'] === 'truefalse'
                    ? get_string($value ? 'true' : 'false', 'quizaccess_warmup') : $view->line($config['options'][$value]),
            ];
        }
        return [
            'content' => $view->rich($card),
            'isnumber' => $config['kind'] === 'number',
            'options' => $options,
            'unit' => $config['unit'],
        ];
    }

    #[\Override]
    public function asks(): bool {
        return true;
    }

    #[\Override]
    public function judge(array $config, string $response): ?bool {
        $response = trim($response);
        if ($config['kind'] === 'truefalse') {
            return in_array($response, ['0', '1'], true) ? (int)$response === $config['truth'] : null;
        }
        if ($config['kind'] === 'choice') {
            $known = ctype_digit($response) && isset($config['options'][(int)$response]);
            return $known ? (int)$response === $config['right'] : null;
        }
        // People type the unit although it stands beside the field.
        if ($config['unit'] !== '' && str_ends_with($response, $config['unit'])) {
            $response = substr($response, 0, -strlen($config['unit']));
        }
        $number = self::number($response);
        if ($number === null || $config['value'] === null) {
            return null;
        }
        $allowed = $config['percent'] ? abs($config['value']) * $config['tolerance'] / 100 : $config['tolerance'];
        // A hair more than the tolerance, because 0.3 - 0.1 is not exactly 0.2 for a computer.
        return abs($number - $config['value']) <= $allowed + abs($config['value']) * 1e-9;
    }

    #[\Override]
    public function solution(array $config, cardview $view): array {
        $right = match ($config['kind']) {
            'truefalse' => get_string($config['truth'] ? 'true' : 'false', 'quizaccess_warmup'),
            'number' => s(trim(self::show_number($config['value'] ?? 0) . ' ' . $config['unit'])),
            default => $view->line($config['options'][$config['right']] ?? ''),
        };
        return ['right' => $right, 'why' => $view->plain($config['why'])];
    }

    /**
     * Reads a number as people write it: with a point or a comma, and powers of ten.
     *
     * @param string $text
     * @return float|null
     */
    public static function number(string $text): ?float {
        $text = str_replace([' ', "\u{00A0}", "\u{202F}", "'", "\u{2212}"], ['', '', '', '', '-'], trim($text));
        $text = preg_replace('/(?:\*|x|\x{00D7}|\x{00B7})10(?:\^|\*\*)?\(?([+-]?\d+)\)?$/iu', 'e$1', $text) ?? '';
        if (substr_count($text, ',') === 1 && !str_contains($text, '.')) {
            $text = str_replace(',', '.', $text);
        }
        return is_numeric($text) && is_finite((float)$text) ? (float)$text : null;
    }

    /**
     * A number in the notation of the current language.
     *
     * @param float $number
     * @return string
     */
    private static function show_number(float $number): string {
        return str_replace('.', get_string('decsep', 'langconfig'), (string)$number);
    }
}
