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
 * Card with a worked example.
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
 * A task and its solution, which is opened step by step.
 */
class example extends base {
    #[\Override]
    public static function key(): string {
        return 'example';
    }

    #[\Override]
    public static function icon(): string {
        return 'fa-list-ol';
    }

    #[\Override]
    public function content_label(): string {
        return get_string('example_content', 'quizaccess_warmup');
    }

    #[\Override]
    public function add_fields(MoodleQuickForm $mform): void {
        self::add_textarea($mform, 'steps', 10);
    }

    #[\Override]
    public function clean(array $config): array {
        return ['steps' => self::text($config['steps'] ?? '')];
    }

    #[\Override]
    public function problems(array $config, bool $hascontent): array {
        return parent::problems($config, $hascontent) + ($config['steps'] === '' ? ['cfg_steps' => get_string('required')] : []);
    }

    #[\Override]
    public function export(stdClass $card, array $config, cardview $view): array {
        $steps = array_map(fn($step) => ['text' => $view->plain($step)], self::steps($config['steps']));
        return ['content' => $view->rich($card), 'steps' => $steps, 'several' => count($steps) > 1];
    }
}
