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
 * Lets one person or a group start without the warm-up.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\notification;
use quizaccess_warmup\form\exempt_form;
use quizaccess_warmup\local\access;
use quizaccess_warmup\local\exemptions;
use quizaccess_warmup\local\people;
use quizaccess_warmup\output\editor;

require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

$cmid = required_param('cmid', PARAM_INT);
$userid = optional_param('userid', 0, PARAM_INT);

$PAGE->set_url('/mod/quiz/accessrule/warmup/exempt.php', ['cmid' => $cmid] + ($userid ? ['userid' => $userid] : []));
[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
require_login($course, false, $cm);
$access = access::page($course, $cm, 'quizaccess/warmup:exempt');
$people = new people($cm);
editor::prepare_page($access, get_string('exempt', 'quizaccess_warmup'));

$back = has_capability('quizaccess/warmup:viewreport', $access->context)
    ? new moodle_url('/mod/quiz/accessrule/warmup/report.php', ['cmid' => $cmid])
    : $access->quizobj->view_url();
$name = '';
$groups = [];
if ($userid) {
    $people->require_target($userid, 0);
    $user = core_user::get_user($userid, '*', MUST_EXIST);
    $name = fullname($user, has_capability('moodle/site:viewfullnames', $access->context));
} else {
    foreach ($people->groups() as $group) {
        $groups[$group->id] = format_string($group->name, true, ['context' => $access->context]);
    }
    if (!$groups) {
        redirect($back, get_string('nogroups', 'quizaccess_warmup'), null, notification::NOTIFY_INFO);
    }
}

$form = new exempt_form(null, ['cmid' => $cmid, 'userid' => $userid, 'name' => $name, 'groups' => $groups]);
if ($form->is_cancelled()) {
    redirect($back);
}
if ($data = $form->get_data()) {
    exemptions::add($people, $userid, $userid ? 0 : (int)$data->groupid, $data->reason);
    redirect($back, get_string('exemptsaved', 'quizaccess_warmup'), null, notification::NOTIFY_SUCCESS);
}
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('exempt', 'quizaccess_warmup'));
$form->display();
echo $OUTPUT->footer();
