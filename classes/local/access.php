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
use context;
use context_module;
use mod_quiz\quiz_settings;
use required_capability_exception;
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
        self::demand($capability, $context);
        return new self($course, $cm, $context, quiz_settings::create((int)$cm->instance, (int)$USER->id));
    }

    /**
     * Whether the current user has a right in the quiz and still belongs to the course.
     *
     * Suspended staff keep their role, and a course that is open for guests lets them in again. Rights of this plugin need
     * an active enrolment, or the right to see courses without one, as managers have.
     *
     * @param string $capability
     * @param context $context
     * @return bool
     */
    public static function may(string $capability, context $context): bool {
        if (!has_capability($capability, $context)) {
            return false;
        }
        $course = $context->get_course_context(false);
        return !$course || is_viewing($course) || is_enrolled($course, null, '', true);
    }

    /**
     * Stops people without a right. Rights of the quiz itself are checked as the quiz does it.
     *
     * @param string $capability
     * @param context $context
     */
    public static function demand(string $capability, context $context): void {
        require_capability($capability, $context);
        if (str_starts_with($capability, 'quizaccess/') && !self::may($capability, $context)) {
            throw new required_capability_exception($context, $capability, 'nopermissions', '');
        }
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
