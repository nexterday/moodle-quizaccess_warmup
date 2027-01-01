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
 * Card that is turned over.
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
 * A front with a question or a term, and a back with the answer.
 */
class flash extends base {
    #[\Override]
    public static function key(): string {
        return 'flash';
    }

    #[\Override]
    public static function icon(): string {
        return 'fa-clone';
    }

    #[\Override]
    public function content_label(): string {
        return get_string('flash_content', 'quizaccess_warmup');
    }

    #[\Override]
    public function add_fields(MoodleQuickForm $mform): void {
        self::add_textarea($mform, 'back');
    }

    #[\Override]
    public function clean(array $config): array {
        return ['back' => self::text($config['back'] ?? '')];
    }

    #[\Override]
    public function problems(array $config, bool $hascontent): array {
        return parent::problems($config, $hascontent) + ($config['back'] === '' ? ['cfg_back' => get_string('required')] : []);
    }

    #[\Override]
    public function export(stdClass $card, array $config, cardview $view): array {
        return ['front' => $view->rich($card), 'back' => $view->plain($config['back'])];
    }
}
