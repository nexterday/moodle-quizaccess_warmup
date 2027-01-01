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
 * The cards before an attempt.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\notification;
use quizaccess_warmup\local\access;
use quizaccess_warmup\local\settings;
use quizaccess_warmup\local\walk;
use quizaccess_warmup\output\deckpage;
use quizaccess_warmup\output\editor;

require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

$cmid = required_param('cmid', PARAM_INT);
$all = optional_param('all', false, PARAM_BOOL);
$action = optional_param('action', '', PARAM_ALPHA);

$url = new moodle_url('/mod/quiz/accessrule/warmup/deck.php', ['cmid' => $cmid] + ($all ? ['all' => 1] : []));
$PAGE->set_url($url);
// The button "back" of the browser must not bring an old state of the deck.
$PAGE->set_cacheable(false);
[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
require_login($course, false, $cm);
$preview = has_capability('mod/quiz:preview', context_module::instance($cm->id));
$access = access::page($course, $cm, $preview ? 'mod/quiz:preview' : 'mod/quiz:attempt');
$walk = new walk($access->quizobj, (int)$USER->id, $all);
editor::prepare_page($access, get_string('warmup', 'quizaccess_warmup'));
$PAGE->set_secondary_navigation(false);
// On a phone its button would lie on the buttons of the deck.
$PAGE->set_show_course_index(false);

if ($walk->settings->duty === settings::DUTY_OFF || !$walk->cards()) {
    $reason = get_string($walk->gate->is_running() ? 'cardsinattempt' : 'nocardsnow', 'quizaccess_warmup');
    redirect($access->quizobj->view_url(), $reason, null, notification::NOTIFY_INFO);
}

$page = new deckpage($access, $walk, $all);
if ($action !== '') {
    require_sesskey();
}
// These forms are for browsers without scripts. With scripts, the same calls go through web services.
switch ($action) {
    case 'layout':
        $layout = optional_param('layout', settings::LAYOUT_DECK, PARAM_INT);
        set_user_preference(deckpage::PREFERENCE, $layout === settings::LAYOUT_LIST ? $layout : settings::LAYOUT_DECK);
        redirect($url);
        // No break, redirect() ends the page.
    case 'answer':
        $cardid = required_param('card', PARAM_INT);
        $page->set_answer($cardid, $walk->answer($cardid, optional_param('response', '', PARAM_RAW)));
        break;
    case 'skip':
        $walk->skip();
        redirect($access->quizobj->view_url());
        // No break, redirect() ends the page.
    case 'finish':
        $shown = array_map('intval', explode(',', optional_param('shown', '', PARAM_SEQUENCE)));
        $problem = $walk->finish($shown, optional_param('confirmed', false, PARAM_BOOL));
        if ($problem !== '') {
            redirect($url, get_string($problem, 'quizaccess_warmup', $walk->wait()), null, notification::NOTIFY_WARNING);
        }
        redirect($walk->can_start() ? $url : $access->quizobj->view_url());
}

$PAGE->requires->js_call_amd('quizaccess_warmup/deck', 'init');
echo $OUTPUT->header();
echo $OUTPUT->render($page);
echo $OUTPUT->footer();
