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
 * Steps and pages for browser tests.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Behat loads this file without the config of Moodle.
require_once(__DIR__ . '/../../../../../../lib/behat/behat_base.php');

/**
 * Pages of the plugin.
 */
class behat_quizaccess_warmup extends behat_base {
    #[\Override]
    protected function resolve_page_instance_url(string $type, string $identifier): moodle_url {
        $files = ['editor' => 'edit', 'deck' => 'deck', 'report' => 'report'];
        if (!isset($files[$type])) {
            throw new Exception("Unknown page '$type' of the quiz warm-up.");
        }
        $cm = $this->get_course_module_for_identifier($identifier, 'quiz') ?? $this->get_cm_by_activity_name('quiz', $identifier);
        return new moodle_url("/mod/quiz/accessrule/warmup/{$files[$type]}.php", ['cmid' => $cm->id]);
    }
}
