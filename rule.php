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
 * Rule that puts a short deck of cards before the start of a quiz attempt.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_quiz\form\preflight_check_form;
use mod_quiz\local\access_rule_base;
use mod_quiz\quiz_settings;
use quizaccess_warmup\local\access;
use quizaccess_warmup\local\gate;
use quizaccess_warmup\local\settings;

/**
 * Connects the warm-up with the quiz.
 *
 * All decisions are made in {@see gate}, so that the start form, the deck page and the app agree. The gate sits in the
 * check before the start and not in prevent_new_attempt(), because Moodle skips that method for attempts that were
 * prepared before the opening time.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quizaccess_warmup extends access_rule_base {
    /** @var gate|null the answer for the current user, worked out once per request. */
    private ?gate $gate = null;

    #[\Override]
    public static function make(quiz_settings $quizobj, $timenow, $canignoretimelimits) {
        if (settings::duty($quizobj->get_quiz()) === settings::DUTY_OFF) {
            return null;
        }
        $rule = new self($quizobj, $timenow);
        // The app refuses every quiz with a rule it does not know. Somebody who has nothing left to do here is let through.
        if (WS_SERVER && !$rule->gate()->blocks()) {
            return null;
        }
        return $rule;
    }

    /**
     * The state of the current user in this quiz.
     *
     * @return gate
     */
    private function gate(): gate {
        global $USER;
        return $this->gate ??= gate::for_user($this->quizobj, (int)$USER->id);
    }

    #[\Override]
    public function description() {
        $text = $this->gate()->describe();
        $context = $this->quizobj->get_context();
        $manage = access::may('quizaccess/warmup:manage', $context);
        // The app and other programs expect a plain sentence.
        if (WS_SERVER || ($text === '' && !$manage)) {
            return $text;
        }
        $cmid = (int)$this->quizobj->get_cmid();
        $links = [];
        if ($text !== '') {
            $links[] = html_writer::link(gate::deck_url($cmid), get_string('readcards', 'quizaccess_warmup'));
        }
        if ($manage) {
            $url = new moodle_url('/mod/quiz/accessrule/warmup/edit.php', ['cmid' => $cmid]);
            $links[] = html_writer::link($url, get_string('editcards', 'quizaccess_warmup'));
        }
        if (access::may('quizaccess/warmup:viewreport', $context)) {
            $url = new moodle_url('/mod/quiz/accessrule/warmup/report.php', ['cmid' => $cmid]);
            $links[] = html_writer::link($url, get_string('whoisready', 'quizaccess_warmup'));
        }
        return ($text !== '' ? $text : get_string('describenone', 'quizaccess_warmup')) . ' ' . implode(' · ', $links);
    }

    /**
     * In the app the cards cannot be shown, so it gets a reason with a way out instead of an error code.
     *
     * Core calls this method for running attempts as well. The gate never blocks those.
     *
     * @return string|false
     */
    #[\Override]
    public function prevent_access() {
        return WS_SERVER ? $this->app_reason() : false;
    }

    /**
     * What somebody reads who starts through a web service without the warm-up.
     *
     * @return string|false
     */
    public function app_reason(): string|false {
        if (!$this->gate()->blocks()) {
            return false;
        }
        return get_string('openinbrowser', 'quizaccess_warmup', gate::deck_url((int)$this->quizobj->get_cmid())->out(false));
    }

    #[\Override]
    public function is_preflight_check_required($attemptid) {
        return $this->gate()->asks_before($attemptid === null ? null : (int)$attemptid);
    }

    #[\Override]
    public function add_preflight_check_form_fields(preflight_check_form $quizform, MoodleQuickForm $mform, $attemptid) {
        global $PAGE;
        $gate = $this->gate();
        $card = $PAGE->get_renderer('core')->render_from_template('quizaccess_warmup/startcard', $gate->export_startcard());
        $mform->addElement('header', 'warmup_header', get_string('warmup', 'quizaccess_warmup'));
        $mform->addElement('static', 'warmup_card', '', $card);
        if ($gate->can_skip()) {
            $mform->addElement('advcheckbox', 'warmup_skip', '', get_string('skipthistime', 'quizaccess_warmup'));
        }
    }

    #[\Override]
    public function validate_preflight_check($data, $files, $errors, $attemptid) {
        $gate = $this->gate();
        if ($gate->blocks() && !($gate->can_skip() && !empty($data['warmup_skip']))) {
            $errors['warmup_card'] = get_string('dofirst', 'quizaccess_warmup');
        }
        return $errors;
    }

    #[\Override]
    public function notify_preflight_check_passed($attemptid) {
        // Only somebody who may skip gets this far with the gate still closed.
        if ($this->gate()->blocks()) {
            $this->gate()->record_skip();
        }
    }

    #[\Override]
    public static function add_settings_form_fields(mod_quiz_mod_form $quizform, MoodleQuickForm $mform) {
        settings::add_form_fields($mform, $quizform->get_context(), (int)($quizform->get_coursemodule()->id ?? 0));
    }

    #[\Override]
    public static function validate_settings_form_fields(array $errors, array $data, $files, mod_quiz_mod_form $quizform) {
        return settings::validate($errors, $data);
    }

    #[\Override]
    public static function save_settings($quiz) {
        settings::save($quiz);
    }

    #[\Override]
    public static function delete_settings($quiz) {
        global $DB;
        foreach (['answer', 'pass', 'exempt', 'card'] as $table) {
            $DB->delete_records('quizaccess_warmup_' . $table, ['quizid' => $quiz->id]);
        }
        $DB->delete_records('quizaccess_warmup', ['quizid' => $quiz->id]);
    }

    #[\Override]
    public static function get_settings_sql($quizid) {
        $fields = array_map(fn($field) => "warmup.$field AS warmup_$field", settings::FIELDS);
        return [implode(', ', $fields), 'LEFT JOIN {quizaccess_warmup} warmup ON warmup.quizid = quiz.id', []];
    }
}
