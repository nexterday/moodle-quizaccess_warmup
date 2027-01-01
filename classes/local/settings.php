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
 * Settings of the warm-up in one quiz.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup\local;

use context;
use context_course;
use context_module;
use core_text;
use html_writer;
use moodle_url;
use MoodleQuickForm;
use stdClass;

/**
 * Reads, checks and stores the settings of a quiz.
 *
 * The quiz loads the columns together with its own row and gives them the prefix "warmup_", so reading them costs nothing.
 * Values from a form, a web service or a backup all go through {@see self::clean()}.
 */
class settings {
    /** No warm-up. */
    public const DUTY_OFF = 0;
    /** Offered before the first attempt, never in the way. */
    public const DUTY_OPTIONAL = 1;
    /** Needed once in this quiz. */
    public const DUTY_ONCE = 2;
    /** Needed before each attempt. */
    public const DUTY_EACH = 3;
    /** With these, the attempt waits for the warm-up. */
    public const NEEDED = [self::DUTY_ONCE, self::DUTY_EACH];

    /** One card at a time. */
    public const LAYOUT_DECK = 0;
    /** All cards below each other. */
    public const LAYOUT_LIST = 1;

    /** Nobody else can copy the cards. */
    public const SHARING_NONE = 0;
    /** People who may edit a warm-up in the same course can copy the cards. */
    public const SHARING_COURSE = 1;
    /** The same for all courses of the category. */
    public const SHARING_CATEGORY = 2;

    /** Longest time a card can be held, in seconds. */
    public const MAX_MINTIME = 60;
    /** Longest sentence to confirm. */
    public const MAX_CONFIRMTEXT = 255;

    /** Columns that belong to the form. */
    public const FIELDS = ['duty', 'allowskip', 'mintime', 'confirmtext', 'panel', 'layout', 'mixed', 'sharing'];

    /** Fields that are not folded away, as long as the site does not want it otherwise. */
    public const IN_VIEW = ['duty', 'allowskip'];

    /**
     * Values of a plain site, used wherever the site has not chosen its own.
     */
    public const DEFAULTS = [
        'duty' => self::DUTY_OFF,
        'allowskip' => 1,
        'mintime' => 0,
        'confirmtext' => '',
        'panel' => 1,
        'layout' => self::LAYOUT_DECK,
        'mixed' => 0,
        'sharing' => self::SHARING_NONE,
    ];

    /**
     * How strictly the warm-up is asked for in a quiz that was loaded with its settings.
     *
     * @param stdClass $quiz
     * @return int one of the DUTY constants
     */
    public static function duty(stdClass $quiz): int {
        return (int)($quiz->warmup_duty ?? self::DUTY_OFF);
    }

    /**
     * The settings of a loaded quiz, all fields present and checked.
     *
     * @param stdClass $quiz
     * @return stdClass
     */
    public static function of_quiz(stdClass $quiz): stdClass {
        $values = [];
        foreach (self::FIELDS as $field) {
            $values[$field] = $quiz->{'warmup_' . $field} ?? self::DEFAULTS[$field];
        }
        return self::clean($values);
    }

    /**
     * The settings of a quiz that was not loaded yet.
     *
     * @param int $quizid
     * @return stdClass
     */
    public static function stored(int $quizid): stdClass {
        global $DB;
        return self::clean((array)$DB->get_record('quizaccess_warmup', ['quizid' => $quizid]));
    }

    /**
     * Values from outside of the form, with what the site has locked put over them.
     *
     * @param array $values
     * @return stdClass
     */
    public static function with_locks(array $values): stdClass {
        return self::clean(array_intersect_key((array)self::site_defaults(), array_flip(self::locked())) + $values);
    }

    /**
     * Brings values from anywhere into their allowed range.
     *
     * @param array $values field => value, missing fields get the default
     * @return stdClass
     */
    public static function clean(array $values): stdClass {
        $values = array_intersect_key($values, self::DEFAULTS) + self::DEFAULTS;
        $clean = new stdClass();
        $clean->duty = self::within($values['duty'], self::DUTY_EACH);
        $clean->allowskip = self::within($values['allowskip'], 1);
        $clean->mintime = self::within($values['mintime'], self::MAX_MINTIME);
        $clean->confirmtext = core_text::substr(trim(fix_utf8((string)$values['confirmtext'])), 0, self::MAX_CONFIRMTEXT);
        $clean->panel = self::within($values['panel'], 1);
        $clean->layout = self::within($values['layout'], self::LAYOUT_LIST);
        $clean->mixed = self::within($values['mixed'], 1);
        $clean->sharing = self::within($values['sharing'], self::SHARING_CATEGORY);
        return $clean;
    }

    /**
     * A whole number between 0 and a limit.
     *
     * @param mixed $value
     * @param int $max
     * @return int
     */
    private static function within(mixed $value, int $max): int {
        return max(0, min($max, is_scalar($value) ? (int)$value : 0));
    }

    /**
     * Choices for the duty.
     *
     * @return string[]
     */
    public static function duty_options(): array {
        return [
            self::DUTY_OFF => get_string('dutyoff', 'quizaccess_warmup'),
            self::DUTY_OPTIONAL => get_string('dutyoptional', 'quizaccess_warmup'),
            self::DUTY_ONCE => get_string('dutyonce', 'quizaccess_warmup'),
            self::DUTY_EACH => get_string('dutyeach', 'quizaccess_warmup'),
        ];
    }

    /**
     * Choices of all fields except the sentence to confirm.
     *
     * @return array[] choices by field
     */
    public static function choices(): array {
        $yesno = [get_string('no'), get_string('yes')];
        $seconds = [0 => get_string('mintimeoff', 'quizaccess_warmup')];
        foreach ([5, 10, 15, 20, 30, 45, self::MAX_MINTIME] as $value) {
            $seconds[$value] = get_string('numseconds', '', $value);
        }
        return [
            'duty' => self::duty_options(),
            'allowskip' => $yesno,
            'mintime' => $seconds,
            'panel' => $yesno,
            'layout' => [get_string('layoutdeck', 'quizaccess_warmup'), get_string('layoutlist', 'quizaccess_warmup')],
            'mixed' => $yesno,
            'sharing' => [
                get_string('sharingnone', 'quizaccess_warmup'),
                get_string('sharingcourse', 'quizaccess_warmup'),
                get_string('sharingcategory', 'quizaccess_warmup'),
            ],
        ];
    }

    /**
     * What the site has chosen as the default.
     *
     * @return stdClass
     */
    public static function site_defaults(): stdClass {
        return self::clean(array_intersect_key((array)get_config('quizaccess_warmup'), self::DEFAULTS));
    }

    /**
     * Fields that the site has locked. They have the default of the site in every quiz that is saved.
     *
     * @return string[]
     */
    public static function locked(): array {
        $config = get_config('quizaccess_warmup');
        return array_values(array_filter(self::FIELDS, fn($field) => !empty($config->{$field . '_locked'})));
    }

    /**
     * Adds the fields to the quiz form.
     *
     * Somebody who may edit the quiz but not its warm-up gets no fields. Then nothing is sent, and {@see self::save()} leaves
     * the stored values alone.
     *
     * @param MoodleQuickForm $mform
     * @param context $context of the quiz, or of the course while the quiz does not exist yet
     * @param int $cmid the quiz, 0 while it does not exist yet
     */
    public static function add_form_fields(MoodleQuickForm $mform, context $context, int $cmid): void {
        global $PAGE;
        if (!has_capability('quizaccess/warmup:manage', $context)) {
            return;
        }
        $presets = presets::all();
        $choices = ['' => get_string('choosepreset', 'quizaccess_warmup')];
        $choices += array_map(fn($preset) => s($preset['name'] . ($preset['hint'] ? ': ' . $preset['hint'] : '')), $presets);
        $mform->addElement('select', 'warmup_preset', get_string('preset', 'quizaccess_warmup'), $choices);
        $mform->addHelpButton('warmup_preset', 'preset', 'quizaccess_warmup');
        self::add_fields($mform);
        if ($cmid) {
            $link = html_writer::link(
                new moodle_url('/mod/quiz/accessrule/warmup/edit.php', ['cmid' => $cmid]),
                get_string('editcards', 'quizaccess_warmup')
            );
        }
        $mform->addElement('static', 'warmup_cards', get_string('cards', 'quizaccess_warmup'), $link
            ?? get_string('cardslater', 'quizaccess_warmup'));
        $mform->hideIf('warmup_cards', 'warmup_duty', 'eq', self::DUTY_OFF);
        // The values are data of the page and not arguments, because own presets can make them long.
        $mform->addElement('html', html_writer::div('', 'd-none', [
            'data-warmup-presets' => json_encode(array_map(fn($preset) => $preset['values'], $presets)),
        ]));
        $PAGE->requires->js_call_amd('quizaccess_warmup/presets', 'init');
    }

    /**
     * Adds the fields themselves, with the defaults, folded fields and locks of the site.
     *
     * @param MoodleQuickForm $mform
     */
    public static function add_fields(MoodleQuickForm $mform): void {
        $defaults = self::site_defaults();
        $config = get_config('quizaccess_warmup');
        $choices = self::choices();
        foreach (self::FIELDS as $field) {
            $name = 'warmup_' . $field;
            $label = get_string($field, 'quizaccess_warmup');
            if (isset($choices[$field])) {
                $mform->addElement('select', $name, $label, $choices[$field]);
            } else {
                $mform->addElement('text', $name, $label, ['size' => 60, 'maxlength' => self::MAX_CONFIRMTEXT]);
                $mform->setType($name, PARAM_RAW_TRIMMED);
            }
            $mform->addHelpButton($name, $field, 'quizaccess_warmup');
            $mform->setDefault($name, $defaults->$field);
            $mform->setAdvanced($name, (bool)($config->{$field . '_adv'} ?? !in_array($field, self::IN_VIEW, true)));
            if ($field === 'allowskip') {
                $mform->hideIf($name, 'warmup_duty', 'neq', self::DUTY_EACH);
            } else if ($field !== 'duty') {
                $mform->hideIf($name, 'warmup_duty', 'eq', self::DUTY_OFF);
            }
        }
        foreach (self::locked() as $field) {
            $mform->setConstant('warmup_' . $field, $defaults->$field);
            $mform->freeze('warmup_' . $field);
        }
    }

    /**
     * Checks the fields of the quiz form.
     *
     * @param array $errors
     * @param array $data
     * @return array
     */
    public static function validate(array $errors, array $data): array {
        if (core_text::strlen(trim((string)($data['warmup_confirmtext'] ?? ''))) > self::MAX_CONFIRMTEXT) {
            $errors['warmup_confirmtext'] = get_string('maximumchars', '', self::MAX_CONFIRMTEXT);
        }
        return $errors;
    }

    /**
     * Stores what the quiz form or a web service has sent.
     *
     * Fields that were not sent keep their value: other plugins and web services save a quiz without knowing about us.
     *
     * @param stdClass $quiz with id, course and, if known, coursemodule
     */
    public static function save(stdClass $quiz): void {
        global $DB, $USER;
        $sent = [];
        foreach (self::FIELDS as $field) {
            if (isset($quiz->{'warmup_' . $field})) {
                $sent[$field] = $quiz->{'warmup_' . $field};
            }
        }
        if (!$sent || !has_capability('quizaccess/warmup:manage', self::context_of($quiz))) {
            return;
        }
        $existing = $DB->get_record('quizaccess_warmup', ['quizid' => $quiz->id]);
        // A lock of the site also holds for what web services and scripts send.
        $record = self::with_locks($sent + (array)$existing);
        if (!$existing && $record->duty === self::DUTY_OFF) {
            return;
        }
        $record->quizid = $quiz->id;
        $record->usermodified = $USER->id;
        $record->timemodified = time();
        if ($existing) {
            $record->id = $existing->id;
            $DB->update_record('quizaccess_warmup', $record);
        } else {
            $DB->insert_record('quizaccess_warmup', $record);
        }
    }

    /**
     * The context in which the right to change a quiz is checked.
     *
     * @param stdClass $quiz
     * @return context
     */
    private static function context_of(stdClass $quiz): context {
        $cmid = $quiz->coursemodule ?? get_coursemodule_from_instance('quiz', $quiz->id, $quiz->course)->id ?? 0;
        return context_module::instance((int)$cmid, IGNORE_MISSING) ?: context_course::instance($quiz->course);
    }
}
