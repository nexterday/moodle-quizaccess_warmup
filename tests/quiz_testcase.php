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
 * Shared base of the tests.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup;

use advanced_testcase;
use mod_quiz\quiz_settings;
use quizaccess_warmup_generator;
use stdClass;

defined('MOODLE_INTERNAL') || die();
global $CFG;
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

/**
 * A course with a quiz of two questions, and short ways to attempts.
 */
abstract class quiz_testcase extends advanced_testcase {
    /** @var stdClass the course. */
    protected stdClass $course;
    /** @var quizaccess_warmup_generator our generator. */
    protected quizaccess_warmup_generator $warmup;
    /** @var int people made so far, for fixed names. */
    private int $people = 0;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->course = $this->getDataGenerator()->create_course(['fullname' => 'Electronics A & B']);
        $this->warmup = $this->getDataGenerator()->get_plugin_generator('quizaccess_warmup');
    }

    /**
     * A quiz with two numerical questions.
     *
     * @param array $settings
     * @return stdClass
     */
    protected function create_quiz(array $settings = []): stdClass {
        $quiz = $this->getDataGenerator()->create_module('quiz', $settings + [
            'course' => $this->course->id, 'name' => 'Circuits & fields', 'sumgrades' => 2, 'grade' => 10, 'questionsperpage' => 1,
        ]);
        $questions = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $questions->create_question_category(['contextid' => \context_module::instance($quiz->cmid)->id]);
        foreach (['Current', 'Voltage'] as $name) {
            quiz_add_quiz_question($questions->create_question('numerical', null, [
                'category' => $category->id, 'name' => $name,
            ])->id, $quiz);
        }
        quiz_settings::create($quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();
        return $quiz;
    }

    /**
     * An enrolled student with a fixed name.
     *
     * @return stdClass
     */
    protected function create_student(): stdClass {
        $names = ['Mara', 'Jonas', 'Samira', 'Tom', 'Lin', 'Ravi'];
        return $this->getDataGenerator()->create_and_enrol($this->course, 'student', [
            'firstname' => $names[$this->people % 6], 'lastname' => 'Coulomb' . ++$this->people,
        ]);
    }

    /**
     * Starts an attempt without the page of the quiz, so without the gate.
     *
     * @param stdClass $quiz
     * @param stdClass $user
     * @return stdClass
     */
    protected function start_attempt(stdClass $quiz, stdClass $user): stdClass {
        global $DB;
        $this->setUser($user);
        $quizobj = quiz_settings::create($quiz->id, $user->id);
        $number = 1 + $DB->count_records('quiz_attempts', ['quiz' => $quiz->id, 'userid' => $user->id]);
        return quiz_prepare_and_start_new_attempt($quizobj, $number, false);
    }

    /**
     * Starts and finishes an attempt.
     *
     * @param stdClass $quiz
     * @param stdClass $user
     * @return stdClass
     */
    protected function finish_attempt(stdClass $quiz, stdClass $user): stdClass {
        $attempt = $this->start_attempt($quiz, $user);
        $attemptobj = \mod_quiz\quiz_attempt::create($attempt->id);
        $attemptobj->process_submit(time(), false);
        $attemptobj->process_grade_submission(time());
        return $attempt;
    }
}
