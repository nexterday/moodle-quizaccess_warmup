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
 * Callbacks of the quiz warm-up.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use quizaccess_warmup\form\card_form;
use quizaccess_warmup\local\cards;
use quizaccess_warmup\local\cardtypes;
use quizaccess_warmup\local\cardview;
use mod_quiz\quiz_settings;

/**
 * Sends files of cards: pictures in texts, films and captions.
 *
 * Everybody who may attempt the quiz can read the cards, so the same people get the files.
 *
 * @param stdClass $course
 * @param stdClass $cm
 * @param context $context
 * @param string $filearea
 * @param array $args
 * @param bool $forcedownload
 * @param array $options
 * @return bool false if there is no such file
 */
function quizaccess_warmup_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    global $DB;
    if ($context->contextlevel != CONTEXT_MODULE || !in_array($filearea, ['content', 'film'], true) || count($args) < 2) {
        return false;
    }
    require_login($course, false, $cm);
    if (!has_any_capability(['mod/quiz:attempt', 'mod/quiz:preview', 'quizaccess/warmup:manage'], $context)) {
        return false;
    }
    $cardid = (int)array_shift($args);
    if (!$DB->record_exists('quizaccess_warmup_card', ['id' => $cardid, 'quizid' => $cm->instance])) {
        return false;
    }
    $name = array_pop($args);
    $path = $args ? '/' . implode('/', $args) . '/' : '/';
    $file = get_file_storage()->get_file($context->id, 'quizaccess_warmup', $filearea, $cardid, $path, $name);
    if (!$file || $file->is_directory()) {
        return false;
    }
    send_stored_file($file, null, 0, $forcedownload, $options);
}

/**
 * Shows a card the way it looks while somebody is still typing.
 *
 * @param array $args context, type, cardid, filmdraft and data (the sent form as a query string)
 * @return string HTML
 */
function quizaccess_warmup_output_fragment_preview(array $args): string {
    global $OUTPUT, $USER;
    $context = $args['context'];
    require_capability('quizaccess/warmup:manage', $context);
    $cm = get_coursemodule_from_id('quiz', $context->instanceid, 0, false, MUST_EXIST);
    parse_str(core_text::substr((string)$args['data'], 0, 400000), $sent);
    $type = cardtypes::get(clean_param($args['type'], PARAM_ALPHANUMEXT));
    if (!$type) {
        return '';
    }
    // What comes from the browser can have any shape. Parts that are no single value count as missing.
    $value = fn($from, $name) => is_array($from) && is_scalar($from[$name] ?? null) ? (string)$from[$name] : '';
    $editor = $sent['content_editor'] ?? [];
    $card = (object)[
        'id' => 0,
        'type' => $type::key(),
        'title' => core_text::substr($value($sent, 'title'), 0, 255),
        'content' => core_text::substr($value($editor, 'text'), 0, cards::MAX_CONTENT),
        'contentformat' => (int)($value($editor, 'format') ?: FORMAT_HTML),
        'config' => json_encode($type->clean(card_form::config((object)$sent))),
        'filmdraft' => (int)$value($sent, 'film_filemanager'),
    ];
    $quiz = quiz_settings::create((int)$cm->instance, (int)$USER->id)->get_quiz();
    $export = (new cardview($context, $quiz, true))->export($card);
    return $export ? $OUTPUT->render_from_template('quizaccess_warmup/card', $export) : '';
}
