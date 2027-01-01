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
 * Card with a slip to find.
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
 * A worked solution with one wrong step. People tap the step, then read why it is wrong.
 */
class slip extends base {
    #[\Override]
    public static function key(): string {
        return 'slip';
    }

    #[\Override]
    public static function icon(): string {
        return 'fa-magnifying-glass';
    }

    #[\Override]
    public static function fits_panel(): bool {
        return false;
    }

    #[\Override]
    public function content_label(): string {
        return get_string('example_content', 'quizaccess_warmup');
    }

    #[\Override]
    public function add_fields(MoodleQuickForm $mform): void {
        self::add_textarea($mform, 'steps', 10);
        $numbers = range(1, self::MAX_PARTS);
        $mform->addElement('select', 'cfg_wrong', get_string('slip_wrong', 'quizaccess_warmup'), array_combine($numbers, $numbers));
        self::add_textarea($mform, 'why', 3);
    }

    #[\Override]
    public function clean(array $config): array {
        return [
            'steps' => self::text($config['steps'] ?? ''),
            'wrong' => max(1, min(self::MAX_PARTS, (int)($config['wrong'] ?? 1))),
            'why' => self::text($config['why'] ?? ''),
        ];
    }

    #[\Override]
    public function problems(array $config, bool $hascontent): array {
        $problems = parent::problems($config, $hascontent);
        $steps = count(self::steps($config['steps']));
        if ($steps < 2) {
            $problems['cfg_steps'] = get_string('slip_twosteps', 'quizaccess_warmup');
        } else if ($config['wrong'] > $steps) {
            $problems['cfg_wrong'] = get_string('slip_nostep', 'quizaccess_warmup', $steps);
        }
        if ($config['why'] === '') {
            $problems['cfg_why'] = get_string('required');
        }
        return $problems;
    }

    #[\Override]
    public function export(stdClass $card, array $config, cardview $view): array {
        $steps = [];
        foreach (self::steps($config['steps']) as $i => $step) {
            $steps[] = ['number' => $i + 1, 'text' => $view->plain($step)];
        }
        return ['content' => $view->rich($card), 'steps' => $steps];
    }

    #[\Override]
    public function asks(): bool {
        return true;
    }

    #[\Override]
    public function judge(array $config, string $response): ?bool {
        $response = trim($response);
        $known = ctype_digit($response) && (int)$response >= 1 && (int)$response <= count(self::steps($config['steps']));
        return $known ? (int)$response === $config['wrong'] : null;
    }

    #[\Override]
    public function solution(array $config, cardview $view): array {
        return [
            'right' => get_string('slip_right', 'quizaccess_warmup', $config['wrong']),
            'why' => $view->plain($config['why']),
        ];
    }
}
