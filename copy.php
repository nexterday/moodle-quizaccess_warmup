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
 * Takes cards over from another quiz.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\notification;
use quizaccess_warmup\local\access;
use quizaccess_warmup\local\cards;
use quizaccess_warmup\local\cardtypes;
use quizaccess_warmup\local\deck;
use quizaccess_warmup\local\sources;
use quizaccess_warmup\output\editor;

require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

$cmid = required_param('cmid', PARAM_INT);
$from = optional_param('from', 0, PARAM_INT);

$url = new moodle_url('/mod/quiz/accessrule/warmup/copy.php', ['cmid' => $cmid]);
$back = new moodle_url('/mod/quiz/accessrule/warmup/edit.php', ['cmid' => $cmid]);
$PAGE->set_url(new moodle_url($url, array_filter(['from' => $from])));
[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
require_login($course, false, $cm);
$access = access::page($course, $cm, 'quizaccess/warmup:manage');
editor::prepare_page($access, get_string('copycards', 'quizaccess_warmup'));
$sources = sources::find($access->course, $access->quizid());

if ($from && !isset($sources[$from])) {
    throw new moodle_exception('nosource', 'quizaccess_warmup', $url);
}
$offered = $from ? deck::cards($from) : [];
if ($from && data_submitted()) {
    require_sesskey();
    $chosen = array_intersect_key($offered, array_flip(optional_param_array('cards', [], PARAM_INT)));
    if (!$chosen) {
        redirect($PAGE->url, get_string('choosecards', 'quizaccess_warmup'), null, notification::NOTIFY_ERROR);
    }
    $transaction = $DB->start_delegated_transaction();
    (new cards($access->quizid(), $access->context))->copy($chosen, context_module::instance($sources[$from]->cmid));
    $transaction->allow_commit();
    redirect($back, get_string('cardscopied', 'quizaccess_warmup', count($chosen)), null, notification::NOTIFY_SUCCESS);
}

$list = [];
foreach ($offered as $card) {
    $type = cardtypes::get($card->type);
    $list[] = ['id' => $card->id, 'title' => $card->title, 'typename' => $type ? $type::name() : $card->type];
}
$quizzes = [];
foreach ($sources as $source) {
    $quizzes[] = [
        'name' => format_string($source->name, true, ['context' => $access->context, 'escape' => false]),
        'course' => format_string($source->fullname, true, ['context' => $access->context, 'escape' => false]),
        'cards' => get_string((int)$source->cards === 1 ? 'onecard' : 'manycards', 'quizaccess_warmup', $source->cards),
        'url' => (new moodle_url($url, ['from' => $source->id]))->out(false),
        'active' => (int)$source->id === $from,
    ];
}
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('quizaccess_warmup/copy', [
    'quizzes' => $quizzes, 'hasquizzes' => (bool)$quizzes, 'cards' => $list, 'hascards' => (bool)$list,
    'action' => $PAGE->url->out(false), 'back' => $back->out(false), 'sesskey' => sesskey(),
]);
echo $OUTPUT->footer();
