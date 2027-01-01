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
 * Shows cards.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup\local;

use context_module;
use context_user;
use moodle_url;
use stdClass;
use stored_file;
use Throwable;

/**
 * Turns stored cards into HTML.
 *
 * All texts go through format_text() without trust, so a script on a card is removed for everybody. A card that cannot be
 * shown is left out: a broken card must never keep somebody out of a quiz.
 */
class cardview {
    /**
     * A view for one quiz.
     *
     * @param context_module $context
     * @param stdClass $quiz with the exceptions of the reader
     * @param bool $preview whether teachers look at it, who also see the solution
     */
    public function __construct(
        /** @var context_module of the quiz. */
        private readonly context_module $context,
        /** @var stdClass the quiz. */
        private readonly stdClass $quiz,
        /** @var bool whether teachers look at it. */
        private readonly bool $preview = false,
    ) {
    }

    /**
     * The quiz as it holds for the reader.
     *
     * @return stdClass
     */
    public function quiz(): stdClass {
        return $this->quiz;
    }

    /**
     * Limits for pictures and other files in the large text field.
     *
     * @return array
     */
    public static function editor_options(): array {
        return ['maxfiles' => 10, 'maxbytes' => 0, 'noclean' => false, 'subdirs' => false, 'trusttext' => false];
    }

    /**
     * Limits for the film: one file and its captions.
     *
     * @return array
     */
    public static function film_options(): array {
        return ['maxfiles' => 2, 'subdirs' => 0, 'accepted_types' => ['web_video', 'web_audio', '.vtt']];
    }

    /**
     * The large text field of a card.
     *
     * @param stdClass $card
     * @return string HTML
     */
    public function rich(stdClass $card): string {
        if (trim((string)$card->content) === '') {
            return '';
        }
        $text = file_rewrite_pluginfile_urls(
            $card->content,
            'pluginfile.php',
            $this->context->id,
            'quizaccess_warmup',
            'content',
            $card->id
        );
        return format_text($text, $card->contentformat, ['context' => $this->context, 'overflowdiv' => true]);
    }

    /**
     * Plain text of several lines. Signs such as "<" stay as typed, and filters still turn formulas into pictures.
     *
     * @param string $text
     * @return string HTML
     */
    public function plain(string $text): string {
        return $text === '' ? '' : format_text(nl2br(s($text), false), FORMAT_HTML, ['context' => $this->context, 'para' => true]);
    }

    /**
     * Plain text of one line, for titles and answers.
     *
     * @param string $text
     * @return string HTML
     */
    public function line(string $text): string {
        return $text === '' ? '' : format_text(s($text), FORMAT_HTML, ['context' => $this->context, 'para' => false]);
    }

    /**
     * Addresses of the film of a card and of its captions.
     *
     * @param stdClass $card with filmdraft, the draft area, while the card is being edited
     * @return array film, captions and audio (whether it is only sound)
     */
    public function film_files(stdClass $card): array {
        global $USER;
        $storage = get_file_storage();
        $files = isset($card->filmdraft)
            ? $storage->get_area_files(context_user::instance($USER->id)->id, 'user', 'draft', $card->filmdraft, 'id', false)
            : $storage->get_area_files($this->context->id, 'quizaccess_warmup', 'film', $card->id, 'id', false);
        $found = ['film' => '', 'captions' => '', 'audio' => false];
        foreach ($files as $file) {
            if (strtolower(pathinfo($file->get_filename(), PATHINFO_EXTENSION)) === 'vtt') {
                $found['captions'] = $this->file_url($file);
            } else if ($found['film'] === '') {
                $found['film'] = $this->file_url($file);
                $found['audio'] = str_starts_with((string)$file->get_mimetype(), 'audio/');
            }
        }
        return $found;
    }

    /**
     * Address of a stored file.
     *
     * @param stored_file $file
     * @return string
     */
    private function file_url(stored_file $file): string {
        if ($file->get_filearea() === 'draft') {
            return moodle_url::make_draftfile_url($file->get_itemid(), $file->get_filepath(), $file->get_filename())->out(false);
        }
        return moodle_url::make_pluginfile_url(
            $file->get_contextid(),
            $file->get_component(),
            $file->get_filearea(),
            $file->get_itemid(),
            $file->get_filepath(),
            $file->get_filename()
        )->out(false);
    }

    /**
     * Data of a card for the template "card".
     *
     * @param stdClass $card
     * @return array|null null if it cannot be shown
     */
    public function export(stdClass $card): ?array {
        global $OUTPUT;
        try {
            $type = cardtypes::get($card->type);
            if (!$type) {
                return null;
            }
            $config = $type->clean(self::config($card));
            $data = $type->export($card, $config, $this) + [
                'id' => (int)$card->id,
                'cmid' => (int)$this->context->instanceid,
                'preview' => $this->preview,
                'sesskey' => sesskey(),
            ];
            return [
                'id' => (int)$card->id,
                'type' => $card->type,
                'typename' => $type::name(),
                'icon' => $type::icon(),
                'title' => $this->line($card->title),
                'asks' => $type->asks(),
                'body' => $OUTPUT->render_from_template($type->template(), $data),
                'solution' => $this->preview && $type->asks() ? $this->solution($card) : '',
            ];
        } catch (Throwable $e) {
            debugging("Card {$card->id} of the warm-up cannot be shown: " . $e->getMessage(), DEBUG_DEVELOPER);
            return null;
        }
    }

    /**
     * What people read after an answer.
     *
     * @param stdClass $card
     * @param bool|null $correct null in the preview, where nobody has answered
     * @return string HTML
     */
    public function solution(stdClass $card, ?bool $correct = null): string {
        global $OUTPUT;
        $type = cardtypes::get($card->type);
        $solution = $type->solution($type->clean(self::config($card)), $this);
        return $OUTPUT->render_from_template('quizaccess_warmup/solution', $solution + [
            'answered' => $correct !== null, 'correct' => (bool)$correct,
        ]);
    }

    /**
     * The stored configuration of a card.
     *
     * @param stdClass $card
     * @return array
     */
    public static function config(stdClass $card): array {
        $config = json_decode((string)$card->config, true);
        return is_array($config) ? $config : [];
    }
}
