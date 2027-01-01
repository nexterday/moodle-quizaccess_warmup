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
 * Who may open the pages of the plugin.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup\local;

use cm_info;
use context_module;
use mod_quiz\quiz_settings;
use stdClass;

/**
 * The quiz behind an address, after login and rights were checked.
 */
class access {
    /**
     * Keeps what belongs together.
     *
     * @param stdClass $course
     * @param cm_info $cm
     * @param context_module $context
     * @param quiz_settings $quizobj with the exceptions of the current user
     */
    private function __construct(
        /** @var stdClass the course. */
        public readonly stdClass $course,
        /** @var cm_info the quiz in the course. */
        public readonly cm_info $cm,
        /** @var context_module of the quiz. */
        public readonly context_module $context,
        /** @var quiz_settings the quiz. */
        public readonly quiz_settings $quizobj,
    ) {
    }

    /**
     * Opens a page that needs a right in the quiz. Without it, people read that they have no permission.
     *
     * The page itself has called require_login() for this quiz before.
     *
     * @param stdClass $course
     * @param cm_info $cm
     * @param string $capability
     * @return self
     */
    public static function page(stdClass $course, cm_info $cm, string $capability): self {
        global $USER;
        $context = context_module::instance($cm->id);
        require_capability($capability, $context);
        return new self($course, $cm, $context, quiz_settings::create((int)$cm->instance, (int)$USER->id));
    }

    /**
     * Number of the quiz.
     *
     * @return int
     */
    public function quizid(): int {
        return (int)$this->cm->instance;
    }
}
