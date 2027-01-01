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
 * Presets of the site.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\notification;
use quizaccess_warmup\form\preset_form;
use quizaccess_warmup\local\presets;
use quizaccess_warmup\local\settings;

require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$url = new moodle_url('/mod/quiz/accessrule/warmup/presets.php');
$context = context_system::instance();
require_login(null, false);
require_capability('moodle/site:config', $context);
$PAGE->set_context($context);
$PAGE->set_url($url);
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('presets', 'quizaccess_warmup'));
$PAGE->set_heading($SITE->fullname);
$PAGE->navbar->add(
    get_string('pluginname', 'quizaccess_warmup'),
    new moodle_url('/admin/settings.php', ['section' => 'modsettingsquizcatwarmup'])
);
$PAGE->navbar->add(get_string('presets', 'quizaccess_warmup'));

if ($delete = optional_param('delete', '', PARAM_ALPHANUM)) {
    require_sesskey();
    presets::delete($delete);
    redirect($url, get_string('presetdeleted', 'quizaccess_warmup'), null, notification::NOTIFY_SUCCESS);
}
$form = new preset_form($url->out(false));
if ($data = $form->get_data()) {
    $values = [];
    foreach (settings::FIELDS as $field) {
        $values[$field] = $data->{'warmup_' . $field} ?? settings::DEFAULTS[$field];
    }
    $added = presets::add($data->name, $values);
    redirect(
        $url,
        $added ? get_string('presetadded', 'quizaccess_warmup')
            : get_string('toomanypresets', 'quizaccess_warmup', presets::MAX),
        null,
        $added ? notification::NOTIFY_SUCCESS : notification::NOTIFY_ERROR
    );
}

$rows = [];
foreach (presets::own() as $key => $preset) {
    $rows[] = [
        'key' => $key,
        'name' => $preset['name'],
        'duty' => settings::duty_options()[$preset['values']['duty']],
    ];
}
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('presets', 'quizaccess_warmup'));
echo $OUTPUT->render_from_template('quizaccess_warmup/presets', [
    'rows' => $rows, 'hasrows' => (bool)$rows, 'action' => $url->out(false), 'sesskey' => sesskey(),
]);
$form->display();
echo $OUTPUT->footer();
