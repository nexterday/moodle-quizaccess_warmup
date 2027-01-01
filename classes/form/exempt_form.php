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
 * Form to let somebody through.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup\form;

use moodleform;
use quizaccess_warmup\local\exemptions;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * The person or a choice of groups, and the reason.
 */
class exempt_form extends moodleform {
    #[\Override]
    protected function definition() {
        $mform = $this->_form;
        ['cmid' => $cmid, 'userid' => $userid, 'name' => $name, 'groups' => $groups] = $this->_customdata;
        foreach (['cmid' => $cmid, 'userid' => $userid] as $field => $value) {
            $mform->addElement('hidden', $field, $value);
            $mform->setType($field, PARAM_INT);
        }
        if ($userid) {
            $mform->addElement('static', 'person', get_string('fullnameuser'), s($name));
        } else {
            $mform->addElement('select', 'groupid', get_string('group'), $groups);
        }
        $mform->addElement('text', 'reason', get_string('reason', 'quizaccess_warmup'), [
            'size' => 60, 'maxlength' => exemptions::MAX_REASON,
        ]);
        $mform->setType('reason', PARAM_TEXT);
        $mform->addHelpButton('reason', 'reason', 'quizaccess_warmup');
        $mform->addRule('reason', null, 'required', null, 'client');
        $mform->addRule('reason', get_string('maximumchars', '', exemptions::MAX_REASON), 'maxlength', exemptions::MAX_REASON);
        $this->add_action_buttons(true, get_string('exempt', 'quizaccess_warmup'));
    }

    #[\Override]
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        // Blanks pass the rule "required".
        if (trim($data['reason'] ?? '') === '') {
            $errors['reason'] = get_string('required');
        }
        return $errors;
    }
}
