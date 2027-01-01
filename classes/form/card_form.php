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
 * Form of a card.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup\form;

use core_text;
use moodleform;
use quizaccess_warmup\card\base;
use quizaccess_warmup\card\film;
use quizaccess_warmup\local\cards;
use quizaccess_warmup\local\cardview;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Fields that all cards have, and between them those of the kind.
 */
class card_form extends moodleform {
    #[\Override]
    protected function definition() {
        $mform = $this->_form;
        /** @var base $type */
        $type = $this->_customdata['type'];

        foreach (['cmid' => PARAM_INT, 'card' => PARAM_INT, 'add' => PARAM_ALPHANUMEXT, 'version' => PARAM_INT] as $name => $kind) {
            $mform->addElement('hidden', $name);
            $mform->setType($name, $kind);
        }
        $mform->addElement('text', 'title', get_string('cardtitle', 'quizaccess_warmup'), ['size' => 50, 'maxlength' => 255]);
        $mform->setType('title', PARAM_RAW_TRIMMED);
        $mform->addRule('title', null, 'required', null, 'client');
        $mform->addElement(
            'editor',
            'content_editor',
            $type->content_label(),
            ['rows' => 8],
            cardview::editor_options() + ['context' => $this->_customdata['context']]
        );
        $mform->setType('content_editor', PARAM_RAW);
        $type->add_fields($mform);

        $mform->addElement('advcheckbox', 'everytime', get_string('everytime', 'quizaccess_warmup'));
        $mform->addHelpButton('everytime', 'everytime', 'quizaccess_warmup');
        if ($type::fits_panel()) {
            $mform->addElement('advcheckbox', 'inpanel', get_string('inpanel', 'quizaccess_warmup'));
            $mform->addHelpButton('inpanel', 'inpanel', 'quizaccess_warmup');
        }
        $this->add_action_buttons(true, get_string('savecard', 'quizaccess_warmup'));
    }

    #[\Override]
    public function validation($data, $files) {
        global $USER;
        $errors = parent::validation($data, $files);
        /** @var base $type */
        $type = $this->_customdata['type'];
        $text = $data['content_editor']['text'];
        $hascontent = trim(html_to_text($text, 0, false)) !== '' || preg_match('/<(img|video|audio|math|table)\b/i', $text);
        $errors += $type->problems($type->clean(self::config((object)$data)), (bool)$hascontent);
        if (core_text::strlen($text) > cards::MAX_CONTENT) {
            $errors['content_editor'] = get_string('toolong', 'quizaccess_warmup', cards::MAX_CONTENT);
        }
        if ($type instanceof film) {
            $sent = trim($data['cfg_url']);
            $films = (new cardview($this->_customdata['context'], new stdClass()))
                ->film_files((object)['id' => 0, 'filmdraft' => $data['film_filemanager']]);
            if ($sent !== '' && $type->clean(['url' => $sent])['url'] === '') {
                $errors['cfg_url'] = get_string('film_badurl', 'quizaccess_warmup');
            } else if ($sent === '' && $films['film'] === '') {
                $errors['film_filemanager'] = get_string('film_missing', 'quizaccess_warmup');
            }
        }
        // Two people can have the same card open. The second one learns about it once, and can then save all the same.
        $stored = $this->_customdata['card'];
        $foreign = (int)$stored->usermodified !== (int)$USER->id;
        if ($stored->id && $foreign && (int)$data['version'] !== (int)$stored->timemodified) {
            $errors['title'] = get_string('changedmeanwhile', 'quizaccess_warmup', userdate($stored->timemodified));
            $this->_form->setConstant('version', $stored->timemodified);
        }
        return $errors;
    }

    /**
     * The configuration of the kind out of the sent form.
     *
     * @param stdClass $data
     * @return array
     */
    public static function config(stdClass $data): array {
        $config = [];
        foreach ((array)$data as $name => $value) {
            if (str_starts_with($name, 'cfg_')) {
                $config[substr($name, 4)] = $value;
            }
        }
        return $config;
    }
}
