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
 * Makes a course for a trial: a quiz with a warm-up of nine cards, a teacher and students.
 *
 * php mod/quiz/accessrule/warmup/tests/trial/seed.php --password=<choose one> [--students=20] [--duty=2] [--course=EL1]
 *
 * The course with this short name is deleted first. Use it only on a site without real people.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');
foreach ([$CFG->dirroot, dirname($CFG->dirroot)] as $root) {
    // The question generator of Moodle needs the class loader of PHPUnit.
    if (is_readable($root . '/vendor/autoload.php')) {
        require_once($root . '/vendor/autoload.php');
    }
}
require_once($CFG->libdir . '/testing/generator/lib.php');

[$options] = cli_get_params([
    'password' => '', 'students' => 20, 'duty' => 2, 'attempts' => 3, 'course' => 'EL1', 'mintime' => 0, 'layout' => 0,
    'secure' => 0,
]);
if ($options['password'] === '') {
    cli_error('Choose a password for the test accounts: --password=...');
}
\core\session\manager::set_user(get_admin());
$generator = new testing_data_generator();
set_config('sendcoursewelcomemessage', 0, 'enrol_manual');
if ($old = $DB->get_record('course', ['shortname' => $options['course']])) {
    delete_course($old, false);
}
$course = $generator->create_course(['shortname' => $options['course'], 'fullname' => 'Electronics A & B', 'numsections' => 2]);
$groups = [];
foreach (['Monday lab', 'Tuesday lab'] as $name) {
    $groups[] = $generator->create_group(['courseid' => $course->id, 'name' => $name]);
}

/**
 * Creates or reuses an account and puts it into the course.
 *
 * @param testing_data_generator $generator
 * @param stdClass $course
 * @param array $options
 * @param array $record username, firstname and lastname
 * @param string $role
 * @return stdClass
 */
function warmup_trial_user($generator, $course, $options, $record, $role) {
    global $DB;
    $user = $DB->get_record('user', ['username' => $record['username'], 'deleted' => 0])
        ?: $generator->create_user($record + ['email' => $record['username'] . '@example.com']);
    update_internal_user_password($user, $options['password']);
    $generator->enrol_user($user->id, $course->id, $role);
    return $user;
}

$teacher = ['username' => 'teacher', 'firstname' => 'Ines', 'lastname' => 'Keller'];
warmup_trial_user($generator, $course, $options, $teacher, 'editingteacher');
$assistant = ['username' => 'assistant', 'firstname' => 'Paul', 'lastname' => 'Brandt'];
$assistant = warmup_trial_user($generator, $course, $options, $assistant, 'teacher');
groups_add_member($groups[0], $assistant);
$names = [['Mara', 'Lindner'], ['<b>Ann</b>', "O'Neil & Sons"], ['عمر', 'الخطيب'], ['Jonas', 'Weber'], ['Lin', 'Zhang'],
    ['Maximiliana-Theodora', 'von Hohenstein-Waldburg zu Scharfeneck'], ['Ravi', 'Iyer'], ['Zoë', 'Şahin']];
for ($i = 1; $i <= $options['students']; $i++) {
    [$first, $last] = $names[$i - 1] ?? [$names[$i % 8][0] === '<b>Ann</b>' ? 'Ann' : $names[$i % 8][0], 'Student ' . $i];
    $record = ['username' => sprintf('s%03d', $i), 'firstname' => $first, 'lastname' => $last];
    groups_add_member($groups[$i % 2], warmup_trial_user($generator, $course, $options, $record, 'student'));
}

$quiz = $generator->create_module('quiz', [
    'course' => $course->id, 'name' => 'Circuits: resistors & power', 'intro' => 'Two questions about direct current.',
    'timelimit' => 2700, 'attempts' => $options['attempts'], 'grade' => 10, 'sumgrades' => 2, 'questionsperpage' => 1,
    'warmup_duty' => $options['duty'], 'warmup_mintime' => $options['mintime'], 'warmup_layout' => $options['layout'],
    'browsersecurity' => $options['secure'] ? 'securewindow' : '-',
    'warmup_confirmtext' => 'I have read the rules of this quiz.',
]);
$questions = $generator->get_plugin_generator('core_question');
$category = $questions->create_question_category(['contextid' => context_module::instance($quiz->cmid)->id]);
$texts = [
    'A lamp takes 60 W at 230 V. Which current flows, in ampere?',
    'Two resistors of 20 ohm are in parallel. What is the total, in ohm?',
];
foreach ($texts as $text) {
    quiz_add_quiz_question($questions->create_question('numerical', null, [
        'category' => $category->id,
        'name' => shorten_text($text, 40),
        'questiontext' => ['text' => $text, 'format' => FORMAT_HTML],
    ])->id, $quiz);
}
\mod_quiz\quiz_settings::create($quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();

$cards = [
    ['rules', 'Before you begin', '',
        ['allowed' => "A calculator without network\nOne page of own notes", 'forbidden' => 'Phones'], 1, 0],
    ['formula', 'Direct current', '', ['rows' => "Ohm's law | \\( U = R \\cdot I \\) | only for ohmic conductors\n"
        . "Power | \\( P = U \\cdot I \\)\nIn series | \\( R = R_1 + R_2 \\)\n"
        . "In parallel | \\( \\frac{1}{R} = \\frac{1}{R_1} + \\frac{1}{R_2} \\)"], 1, 1],
    ['text', 'Units', '<p>Write every result with its unit. <strong>1 kΩ = 1000 Ω</strong>, 1 mA = 0.001 A.</p>', [], 0, 1],
    ['flash', 'Turn it over',
        '<p>What happens to the total resistance when you add one more resistor <strong>in parallel</strong>?</p>',
        ['back' => "It gets smaller.\nThe current has one more way to flow."], 0, 0],
    ['example', 'Current of a heater', '<p>A heater has 46 Ω and is connected to 230 V. How much power does it take?</p>',
        ['steps' => "Current: \\( I = \\frac{U}{R} = \\frac{230\\,V}{46\\,\\Omega} = 5\\,A \\)\n\n"
        . "Power: \\( P = U \\cdot I = 230\\,V \\cdot 5\\,A = 1150\\,W \\)\n\n"
        . 'Check: about 1.2 kW is usual for a small heater.'], 0, 1],
    ['question', 'Warm up', '<p>Which of these is measured in <strong>ohm</strong>?</p>',
        ['kind' => 'choice', 'options' => ['Current', 'Resistance', 'Power'], 'right' => 1,
        'why' => 'Ohm is volt per ampere. Current is measured in ampere, power in watt.'], 0, 0],
    ['question', 'One number', '<p>230 V are connected to 50 Ω. Which current flows?</p>',
        ['kind' => 'number', 'value' => 4.6, 'tolerance' => 0.05, 'unit' => 'A', 'why' => 'I = U / R = 230 V / 50 Ω'], 1, 0],
    ['slip', 'Find the slip', '<p>Two resistors of 20 Ω and 30 Ω in parallel. What is the total?</p>',
        ['steps' => "1/R = 1/20 + 1/30\n\n1/R = 3/60 + 2/60 = 5/60\n\nR = 5/60 Ω", 'wrong' => 3,
        'why' => 'The last line is still 1/R. Turn it over: R = 60/5 Ω = 12 Ω.'], 0, 0],
    ['film', 'How a fuse works', '<p>Two minutes, without sound.</p>', ['url' => 'https://example.com/fuse.mp4'], 0, 0],
];
foreach ($cards as $i => [$type, $title, $content, $config, $everytime, $inpanel]) {
    $DB->insert_record('quizaccess_warmup_card', [
        'quizid' => $quiz->id, 'type' => $type, 'title' => $title, 'sortorder' => $i + 1, 'everytime' => $everytime,
        'inpanel' => $inpanel, 'content' => $content, 'contentformat' => FORMAT_HTML,
        'config' => json_encode(\quizaccess_warmup\local\cardtypes::get($type)->clean($config) + ['v' => 1]),
        'timecreated' => time(), 'timemodified' => time(), 'usermodified' => get_admin()->id,
    ]);
}
echo json_encode(['course' => (int)$course->id, 'cmid' => (int)$quiz->cmid, 'quiz' => (int)$quiz->id]), "\n";
