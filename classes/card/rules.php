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
 * Card with the rules of the quiz.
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
 * What holds in this quiz, filled from its settings, so the card never says something else than the quiz does.
 *
 * The values are those of the reader: extra time and other exceptions count.
 */
class rules extends base {
    /** Rules that can be taken from the settings of the quiz. */
    public const SHOWN = ['time', 'attempts', 'navigation', 'close'];

    #[\Override]
    public static function key(): string {
        return 'rules';
    }

    #[\Override]
    public static function icon(): string {
        return 'fa-clipboard-list';
    }

    #[\Override]
    public function content_label(): string {
        return get_string('rules_content', 'quizaccess_warmup');
    }

    #[\Override]
    public function add_fields(MoodleQuickForm $mform): void {
        $boxes = [];
        foreach (self::SHOWN as $rule) {
            $label = get_string('rules_' . $rule, 'quizaccess_warmup');
            $boxes[] = $mform->createElement('advcheckbox', "cfg_show[$rule]", '', $label);
            $mform->setDefault("cfg_show[$rule]", 1);
        }
        $mform->addGroup($boxes, 'rulesgroup', get_string('rules_show', 'quizaccess_warmup'), '<br>', false);
        $mform->addHelpButton('rulesgroup', 'rules_show', 'quizaccess_warmup');
        self::add_textarea($mform, 'allowed', 3);
        self::add_textarea($mform, 'forbidden', 3);
    }

    #[\Override]
    public function clean(array $config): array {
        $show = is_array($config['show'] ?? null) ? $config['show'] : array_fill_keys(self::SHOWN, 1);
        $clean = ['show' => []];
        foreach (self::SHOWN as $rule) {
            $clean['show'][$rule] = (int)!empty($show[$rule]);
        }
        return $clean + ['allowed' => self::text($config['allowed'] ?? ''), 'forbidden' => self::text($config['forbidden'] ?? '')];
    }

    #[\Override]
    public function problems(array $config, bool $hascontent): array {
        $filled = $hascontent || $config['allowed'] !== '' || $config['forbidden'] !== '' || array_filter($config['show']);
        return $filled ? [] : ['rulesgroup' => get_string('rules_missing', 'quizaccess_warmup')];
    }

    #[\Override]
    public function export(stdClass $card, array $config, cardview $view): array {
        $facts = [];
        foreach (array_keys(array_filter($config['show'])) as $rule) {
            if ($text = $this->fact($rule, $view->quiz())) {
                $facts[] = ['text' => $text];
            }
        }
        $list = fn($text) => array_map(fn($line) => ['text' => $view->line($line)], self::lines($text));
        return [
            'content' => $view->rich($card),
            'facts' => $facts,
            'allowed' => $list($config['allowed']),
            'hasallowed' => $config['allowed'] !== '',
            'forbidden' => $list($config['forbidden']),
            'hasforbidden' => $config['forbidden'] !== '',
        ];
    }

    /**
     * One rule as a sentence.
     *
     * @param string $rule
     * @param stdClass $quiz with the exceptions of the reader
     * @return string nothing if there is nothing to say, for example without a closing time
     */
    private function fact(string $rule, stdClass $quiz): string {
        $text = fn($key, $value = null) => get_string('rules_' . $key, 'quizaccess_warmup', $value);
        return match ($rule) {
            'time' => $quiz->timelimit ? $text('timelimit', format_time($quiz->timelimit)) : $text('notimelimit'),
            'attempts' => match ((int)$quiz->attempts) {
                0 => $text('unlimited'),
                1 => $text('oneattempt'),
                default => $text('manyattempts', (int)$quiz->attempts),
            },
            'navigation' => $quiz->navmethod === QUIZ_NAVMETHOD_SEQ ? $text('sequential') : $text('free'),
            'close' => $quiz->timeclose ? $text('closes', userdate($quiz->timeclose)) : '',
        };
    }
}
