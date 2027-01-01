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
 * Card with a formula sheet.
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
 * Rows of name, formula and note, and a text or picture below them if wanted.
 */
class formula extends base {
    #[\Override]
    public static function key(): string {
        return 'formula';
    }

    #[\Override]
    public static function icon(): string {
        return 'fa-square-root-variable';
    }

    #[\Override]
    public function content_label(): string {
        return get_string('formula_content', 'quizaccess_warmup');
    }

    #[\Override]
    public function add_fields(MoodleQuickForm $mform): void {
        self::add_textarea($mform, 'rows', 7);
    }

    #[\Override]
    public function clean(array $config): array {
        return ['rows' => self::text($config['rows'] ?? '')];
    }

    #[\Override]
    public function problems(array $config, bool $hascontent): array {
        return $hascontent || $config['rows'] !== '' ? [] : ['cfg_rows' => get_string('formula_missing', 'quizaccess_warmup')];
    }

    #[\Override]
    public function export(stdClass $card, array $config, cardview $view): array {
        $rows = [];
        foreach (self::lines($config['rows']) as $line) {
            [$name, $formula, $note] = array_map('trim', explode('|', $line, 3)) + ['', '', ''];
            $rows[] = ['name' => $view->line($name), 'formula' => $view->line($formula), 'note' => $view->line($note)];
        }
        return ['rows' => $rows, 'hasrows' => (bool)$rows, 'content' => $view->rich($card)];
    }
}
