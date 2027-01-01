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
 * Data for browser tests.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Creates cards and passes in features.
 */
class behat_quizaccess_warmup_generator extends behat_generator_base {
    #[\Override]
    protected function get_creatable_entities(): array {
        return [
            'cards' => [
                'singular' => 'card', 'datagenerator' => 'card', 'required' => ['quiz'], 'switchids' => ['quiz' => 'quizid'],
            ],
            'passes' => [
                'singular' => 'pass', 'datagenerator' => 'pass', 'required' => ['quiz', 'user'],
                'switchids' => ['quiz' => 'quizid', 'user' => 'userid'],
            ],
            'exemptions' => [
                'singular' => 'exemption', 'datagenerator' => 'exempt', 'required' => ['quiz', 'user'],
                'switchids' => ['quiz' => 'quizid', 'user' => 'userid'],
            ],
        ];
    }

    /**
     * Number of a quiz by its name.
     *
     * @param string $name
     * @return int
     */
    protected function get_quiz_id(string $name): int {
        global $DB;
        return (int)$DB->get_field('quiz', 'id', ['name' => $name], MUST_EXIST);
    }
}
