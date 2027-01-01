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
 * Reads the warm-up from a backup of its quiz.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use quizaccess_warmup\local\cards;
use quizaccess_warmup\local\cardtypes;
use quizaccess_warmup\local\deck;
use quizaccess_warmup\local\exemptions;
use quizaccess_warmup\local\passes;
use quizaccess_warmup\local\settings;

/**
 * A backup is a file that somebody can have edited, so each value goes through the same checks as in the forms. Numbers of
 * people, groups and cards without a partner here are left out and never kept: they would mean somebody else.
 */
class restore_quizaccess_warmup_subplugin extends restore_mod_quiz_access_subplugin {
    /** Ways in which a text can be written. */
    private const FORMATS = [FORMAT_MOODLE, FORMAT_HTML, FORMAT_PLAIN, FORMAT_MARKDOWN];

    /** @var int cards restored so far. */
    private int $cards = 0;

    #[\Override]
    protected function define_quiz_subplugin_structure() {
        $paths = [new restore_path_element('warmup_settings', $this->get_pathfor('/warmup_settings'))];
        // The order matters: passes and answers need the new numbers of the cards.
        foreach (['card', 'pass', 'answer', 'exempt'] as $part) {
            $paths[] = new restore_path_element("warmup_$part", $this->get_pathfor("/warmup_{$part}s/warmup_$part"));
        }
        return $paths;
    }

    /**
     * Settings of the quiz. What the site has locked stays as the site wants it.
     *
     * @param array $data
     */
    public function process_warmup_settings(array $data): void {
        global $DB;
        $quizid = $this->quizid();
        if ($DB->record_exists('quizaccess_warmup', ['quizid' => $quizid])) {
            return;
        }
        $record = settings::with_locks($data);
        $record->quizid = $quizid;
        $record->usermodified = (int)$this->task->get_userid();
        $record->timemodified = time();
        $DB->insert_record('quizaccess_warmup', $record);
    }

    /**
     * A card. One of a kind that this site does not know is kept, and the editor says so.
     *
     * @param array $data
     */
    public function process_warmup_card(array $data): void {
        global $DB;
        $key = (string)($data['type'] ?? '');
        if ($this->cards >= deck::MAX_CARDS || !preg_match('/^[a-z][a-z0-9_]{0,29}$/D', $key)) {
            return;
        }
        $type = cardtypes::get($key);
        $config = json_decode((string)($data['config'] ?? ''), true);
        $config = is_array($config) ? $config : [];
        // Moodle defines the formats as strings.
        $format = (string)($data['contentformat'] ?? FORMAT_HTML);
        $id = $DB->insert_record('quizaccess_warmup_card', (object)[
            'quizid' => $this->quizid(),
            'type' => $key,
            'title' => core_text::substr(trim((string)($data['title'] ?? '')), 0, 255),
            'sortorder' => ++$this->cards,
            'everytime' => (int)!empty($data['everytime']),
            'inpanel' => (int)(!empty($data['inpanel']) && (!$type || $type::fits_panel())),
            'content' => core_text::substr((string)($data['content'] ?? ''), 0, cards::MAX_CONTENT),
            'contentformat' => in_array($format, self::FORMATS, true) ? $format : FORMAT_HTML,
            'config' => json_encode(($type ? $type->clean($config) : $config) + ['v' => 1], JSON_UNESCAPED_UNICODE),
            'timecreated' => self::moment($data['timecreated'] ?? 0),
            'timemodified' => self::moment($data['timemodified'] ?? 0),
            'usermodified' => (int)$this->task->get_userid(),
        ]);
        $this->set_mapping('quizaccess_warmup_card', $data['id'], $id, true);
    }

    /**
     * How far somebody had come.
     *
     * @param array $data
     */
    public function process_warmup_pass(array $data): void {
        global $DB;
        $key = ['quizid' => $this->quizid(), 'userid' => $this->partner('user', $data['userid'] ?? 0),
            'attempt' => (int)($data['attempt'] ?? 0)];
        if (!$key['userid'] || $key['attempt'] < 1 || $DB->record_exists('quizaccess_warmup_pass', $key)) {
            return;
        }
        $seen = passes::seen((object)['seen' => $data['seen'] ?? '']);
        $seen = array_map(fn($id) => $this->partner('quizaccess_warmup_card', $id), $seen);
        $id = $DB->insert_record('quizaccess_warmup_pass', (object)($key + [
            'cardid' => $this->partner('quizaccess_warmup_card', $data['cardid'] ?? 0),
            'seen' => json_encode(array_values(array_filter($seen))),
            'timestarted' => self::moment($data['timestarted'] ?? 0),
            'timefinished' => self::moment($data['timefinished'] ?? 0),
            'skipped' => (int)!empty($data['skipped']),
            'timemodified' => self::moment($data['timemodified'] ?? 0),
        ]));
        $this->set_mapping('quizaccess_warmup_pass', $data['id'], $id);
    }

    /**
     * The first answer of somebody to a question on a card.
     *
     * @param array $data
     */
    public function process_warmup_answer(array $data): void {
        global $DB;
        $key = ['cardid' => $this->partner('quizaccess_warmup_card', $data['cardid'] ?? 0),
            'userid' => $this->partner('user', $data['userid'] ?? 0), 'attempt' => (int)($data['attempt'] ?? 0)];
        $known = $key['cardid'] && $key['userid'] && $key['attempt'] > 0;
        if (!$known || $DB->record_exists('quizaccess_warmup_answer', $key)) {
            return;
        }
        $DB->insert_record('quizaccess_warmup_answer', (object)($key + [
            'quizid' => $this->quizid(),
            'response' => core_text::substr((string)($data['response'] ?? ''), 0, 255),
            'correct' => (int)!empty($data['correct']),
            'tries' => max(1, (int)($data['tries'] ?? 1)),
            'timecreated' => self::moment($data['timecreated'] ?? 0),
        ]));
    }

    /**
     * Somebody, or a group, who starts without the warm-up.
     *
     * @param array $data
     */
    public function process_warmup_exempt(array $data): void {
        global $DB;
        $groupid = $data['groupid'] ?? 0;
        $key = ['quizid' => $this->quizid(), 'userid' => $groupid ? 0 : $this->partner('user', $data['userid'] ?? 0),
            'groupid' => $this->partner('group', $groupid)];
        if ((!$key['userid'] && !$key['groupid']) || $DB->record_exists('quizaccess_warmup_exempt', $key)) {
            return;
        }
        $reason = clean_param((string)($data['reason'] ?? ''), PARAM_TEXT);
        $id = $DB->insert_record('quizaccess_warmup_exempt', (object)($key + [
            'reason' => core_text::substr($reason, 0, exemptions::MAX_REASON),
            'usermodified' => $this->partner('user', $data['usermodified'] ?? 0),
            'timecreated' => self::moment($data['timecreated'] ?? 0),
        ]));
        $this->set_mapping('quizaccess_warmup_exempt', $data['id'], $id);
    }

    /**
     * Brings the pictures and films of the cards.
     */
    public function after_execute_quiz(): void {
        $this->add_related_files('quizaccess_warmup', 'content', 'quizaccess_warmup_card');
        $this->add_related_files('quizaccess_warmup', 'film', 'quizaccess_warmup_card');
    }

    /**
     * Points links in the cards to the new course. Moodle does that itself only for its own tables.
     */
    public function after_restore_quiz(): void {
        global $DB;
        $decoder = $this->task->get_decoder();
        $quiz = ['quizid' => $this->task->get_activityid()];
        foreach ($DB->get_records('quizaccess_warmup_card', $quiz, '', 'id, content') as $card) {
            $content = $decoder->decode_content((string)$card->content);
            if ($content !== $card->content) {
                $DB->set_field('quizaccess_warmup_card', 'content', $content, ['id' => $card->id]);
            }
        }
    }

    /**
     * The new quiz.
     *
     * @return int
     */
    private function quizid(): int {
        return (int)$this->get_new_parentid('quiz');
    }

    /**
     * The number of something on this site.
     *
     * @param string $kind
     * @param mixed $oldid
     * @return int 0 if it was not restored
     */
    private function partner(string $kind, mixed $oldid): int {
        return $oldid ? (int)$this->get_mappingid($kind, $oldid, 0) : 0;
    }

    /**
     * A moment that is not in the future.
     *
     * @param mixed $value
     * @return int
     */
    private static function moment(mixed $value): int {
        return max(0, min(time(), (int)$value));
    }
}
