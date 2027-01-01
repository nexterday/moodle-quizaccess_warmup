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
 * Editor of the cards of a quiz.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\notification;
use quizaccess_warmup\form\card_form;
use quizaccess_warmup\local\access;
use quizaccess_warmup\local\cards;
use quizaccess_warmup\local\cardtypes;
use quizaccess_warmup\local\cardview;
use quizaccess_warmup\local\deck;
use quizaccess_warmup\output\editor;

require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

$cmid = required_param('cmid', PARAM_INT);
$cardid = optional_param('card', 0, PARAM_INT);
$add = optional_param('add', '', PARAM_ALPHANUMEXT);
$action = optional_param('action', '', PARAM_ALPHA);

$url = new moodle_url('/mod/quiz/accessrule/warmup/edit.php', ['cmid' => $cmid]);
$PAGE->set_url(new moodle_url($url, array_filter(['card' => $cardid, 'add' => $add])));
[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
require_login($course, false, $cm);
$access = access::page($course, $cm, 'quizaccess/warmup:manage');
$store = new cards($access->quizid(), $access->context);
editor::prepare_page($access, get_string('editcards', 'quizaccess_warmup'));

if ($action !== '') {
    require_sesskey();
    if ($action === 'delete' && !optional_param('confirm', false, PARAM_BOOL)) {
        $card = $store->get($cardid);
        echo $OUTPUT->header();
        echo $OUTPUT->confirm(
            get_string('deletecardconfirm', 'quizaccess_warmup', s($card->title)),
            new single_button(new moodle_url($url, [
                'card' => $cardid, 'action' => 'delete', 'confirm' => 1, 'sesskey' => sesskey(),
            ]), get_string('delete'), 'post', single_button::BUTTON_DANGER),
            $url
        );
        echo $OUTPUT->footer();
        die;
    }
    match ($action) {
        'up' => $store->move($cardid, -1),
        'down' => $store->move($cardid, 1),
        'delete' => $store->delete($cardid),
        'duplicate' => $store->duplicate($cardid),
        default => throw new moodle_exception('invalidaction'),
    };
    $message = ['delete' => 'carddeleted', 'duplicate' => 'cardduplicated'][$action] ?? '';
    redirect($url, $message ? get_string($message, 'quizaccess_warmup') : '', null, notification::NOTIFY_SUCCESS);
}

$type = null;
if ($cardid) {
    $card = $store->get($cardid);
    $type = cardtypes::get($card->type);
    if (!$type) {
        redirect($url, get_string('unknowntype', 'quizaccess_warmup'), null, notification::NOTIFY_ERROR);
    }
} else if ($add !== '') {
    $type = isset(cardtypes::offered()[$add]) ? cardtypes::get($add) : null;
    if (!$type || !$store->room()) {
        $reason = $type ? get_string('toomanycards', 'quizaccess_warmup', deck::MAX_CARDS)
            : get_string('unknowntype', 'quizaccess_warmup');
        redirect($url, $reason, null, notification::NOTIFY_ERROR);
    }
    $card = (object)['id' => 0, 'type' => $add, 'title' => $type::name(), 'content' => '', 'contentformat' => FORMAT_HTML,
        'config' => '', 'everytime' => 0, 'inpanel' => (int)($add === 'formula'), 'timemodified' => 0, 'usermodified' => 0];
}

if (!$type) {
    echo $OUTPUT->header();
    echo $OUTPUT->render(new editor($access));
    echo $OUTPUT->footer();
    die;
}

// The form of one card.
$stored = clone $card;
$form = new card_form($PAGE->url->out(false), ['type' => $type, 'context' => $access->context, 'card' => $stored], 'post', '', [
    'class' => 'warmup-cardform',
]);
if ($form->is_cancelled()) {
    redirect($url);
}
if ($data = $form->get_data()) {
    $data->id = $card->id;
    $data->type = $card->type;
    $data->config = card_form::config($data);
    // The id is needed before the files can be moved out of the draft area.
    $data->content = $data->content_editor['text'];
    $data->contentformat = $data->content_editor['format'];
    $transaction = $DB->start_delegated_transaction();
    $saved = $store->save($data);
    $text = file_save_draft_area_files(
        $data->content_editor['itemid'],
        $access->context->id,
        'quizaccess_warmup',
        'content',
        $saved->id,
        cardview::editor_options(),
        $data->content_editor['text']
    );
    $DB->set_field('quizaccess_warmup_card', 'content', $text, ['id' => $saved->id]);
    if (isset($data->film_filemanager)) {
        file_save_draft_area_files(
            $data->film_filemanager,
            $access->context->id,
            'quizaccess_warmup',
            'film',
            $saved->id,
            cardview::film_options()
        );
    }
    $transaction->allow_commit();
    redirect($url, get_string('cardsaved', 'quizaccess_warmup'), null, notification::NOTIFY_SUCCESS);
}

$card = file_prepare_standard_editor(
    $card,
    'content',
    cardview::editor_options() + ['context' => $access->context],
    $access->context,
    'quizaccess_warmup',
    'content',
    $card->id ?: null
);
$card = file_prepare_standard_filemanager(
    $card,
    'film',
    cardview::film_options(),
    $access->context,
    'quizaccess_warmup',
    'film',
    $card->id ?: null
);
$values = ['cmid' => $cmid, 'card' => $card->id, 'add' => $add, 'version' => $card->timemodified];
foreach ($card->id ? $type->for_form($type->clean(cardview::config($card))) : [] as $name => $value) {
    $values['cfg_' . $name] = $value;
}
unset($card->id);
$form->set_data($values + (array)$card);

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('quizaccess_warmup/cardform', [
    'heading' => $type::name(),
    'hint' => $type::hint(),
    'icon' => $type::icon(),
    'type' => $type::key(),
    'contextid' => $access->context->id,
    'form' => $form->render(),
]);
echo $OUTPUT->footer();
