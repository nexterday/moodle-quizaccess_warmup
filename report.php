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
 * Who is ready for the quiz, for staff.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\notification;
use quizaccess_warmup\local\access;
use quizaccess_warmup\local\exemptions;
use quizaccess_warmup\local\people;
use quizaccess_warmup\output\editor;
use quizaccess_warmup\output\staffpage;

require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

$cmid = required_param('cmid', PARAM_INT);
$remove = optional_param('remove', 0, PARAM_INT);

$url = new moodle_url('/mod/quiz/accessrule/warmup/report.php', ['cmid' => $cmid]);
$PAGE->set_url($url);
[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
require_login($course, false, $cm);
$access = access::page($course, $cm, 'quizaccess/warmup:viewreport');
$people = new people($cm);
editor::prepare_page($access, get_string('whoisready', 'quizaccess_warmup'));

if ($remove) {
    require_sesskey();
    require_capability('quizaccess/warmup:exempt', $access->context);
    exemptions::remove($people, $remove);
    redirect($url, get_string('exemptremoved', 'quizaccess_warmup'), null, notification::NOTIFY_SUCCESS);
}

$page = new staffpage($access, $people, (int)groups_get_activity_group($cm, true));
echo $OUTPUT->header();
echo $OUTPUT->render($page);
echo $OUTPUT->footer();
