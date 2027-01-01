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
 * Form of a preset of the site.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup\form;

use moodleform;
use quizaccess_warmup\local\settings;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * A name and the same fields as in the quiz.
 */
class preset_form extends moodleform {
    #[\Override]
    protected function definition() {
        $mform = $this->_form;
        $mform->addElement('text', 'name', get_string('presetname', 'quizaccess_warmup'), ['size' => 40, 'maxlength' => 100]);
        $mform->setType('name', PARAM_RAW_TRIMMED);
        $mform->addRule('name', null, 'required', null, 'client');
        settings::add_fields($mform);
        $this->add_action_buttons(false, get_string('addpreset', 'quizaccess_warmup'));
    }

    #[\Override]
    public function validation($data, $files) {
        return settings::validate(parent::validation($data, $files), $data);
    }
}
