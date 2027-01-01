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
 * Settings of the site.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use quizaccess_warmup\local\cardtypes;
use quizaccess_warmup\local\settings as warmup;

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig && $ADMIN->fulltree) {
    $settings->add(new admin_setting_heading(
        'quizaccess_warmup/defaults',
        get_string('defaultsettings', 'quizaccess_warmup'),
        get_string('defaultsettings_desc', 'quizaccess_warmup', (new moodle_url(
            '/mod/quiz/accessrule/warmup/presets.php'
        ))->out(false))
    ));
    $choices = warmup::choices();
    foreach (warmup::FIELDS as $field) {
        $name = 'quizaccess_warmup/' . $field;
        $label = get_string($field, 'quizaccess_warmup');
        $help = get_string($field . '_help', 'quizaccess_warmup');
        $setting = match ($field) {
            'confirmtext' => new admin_setting_configtext($name, $label, $help, '', PARAM_RAW_TRIMMED, 60),
            default => new admin_setting_configselect($name, $label, $help, warmup::DEFAULTS[$field], $choices[$field]),
        };
        $setting->set_advanced_flag_options(admin_setting_flag::ENABLED, !in_array($field, warmup::IN_VIEW, true));
        $setting->set_locked_flag_options(admin_setting_flag::ENABLED, false);
        $settings->add($setting);
    }
    $settings->add(new admin_setting_configmulticheckbox(
        'quizaccess_warmup/hiddentypes',
        get_string('hiddentypes', 'quizaccess_warmup'),
        get_string('hiddentypes_desc', 'quizaccess_warmup'),
        [],
        array_map(fn($class) => $class::name(), cardtypes::all())
    ));
}
