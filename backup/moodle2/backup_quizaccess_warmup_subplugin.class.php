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
 * Puts the warm-up into a backup of its quiz.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Settings and cards go into each backup. What people did goes only into a backup with people.
 */
class backup_quizaccess_warmup_subplugin extends backup_mod_quiz_access_subplugin {
    #[\Override]
    protected function define_quiz_subplugin_structure() {
        $people = $this->get_setting_value('userinfo');
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $this->get_subplugin_element()->add_child($wrapper);
        $settings = new backup_nested_element('warmup_settings', null, [
            'duty', 'allowskip', 'mintime', 'confirmtext', 'panel', 'layout', 'mixed', 'sharing',
        ]);
        $wrapper->add_child($settings);
        $card = $this->add_list($wrapper, 'warmup_card', [
            'type', 'title', 'sortorder', 'everytime', 'inpanel', 'content', 'contentformat', 'config',
            'timecreated', 'timemodified',
        ]);
        $pass = $this->add_list($wrapper, 'warmup_pass', [
            'userid', 'attempt', 'cardid', 'seen', 'timestarted', 'timefinished', 'skipped', 'timemodified',
        ]);
        $answer = $this->add_list($wrapper, 'warmup_answer', [
            'cardid', 'userid', 'attempt', 'response', 'correct', 'tries', 'timecreated',
        ]);
        $exempt = $this->add_list($wrapper, 'warmup_exempt', ['userid', 'groupid', 'reason', 'usermodified', 'timecreated']);

        $quiz = ['quizid' => backup::VAR_ACTIVITYID];
        $settings->set_source_table('quizaccess_warmup', $quiz);
        $card->set_source_table('quizaccess_warmup_card', $quiz, 'sortorder, id');
        $card->annotate_files('quizaccess_warmup', 'content', 'id');
        $card->annotate_files('quizaccess_warmup', 'film', 'id');
        if ($people) {
            $pass->set_source_table('quizaccess_warmup_pass', $quiz, 'id');
            $answer->set_source_table('quizaccess_warmup_answer', $quiz, 'id');
            $pass->annotate_ids('user', 'userid');
            $answer->annotate_ids('user', 'userid');
        }
        // A reason can say something about a person, so a backup without people or without names goes without it.
        $named = $people && !$this->get_setting_value('anonymize');
        $exempt->set_source_sql(
            'SELECT id, userid, groupid, timecreated, ' . ($named ? 'reason, usermodified' : "'' AS reason, 0 AS usermodified") . '
               FROM {quizaccess_warmup_exempt}
              WHERE quizid = ?' . ($people ? '' : ' AND userid = 0') . ' ORDER BY id',
            [backup::VAR_ACTIVITYID]
        );
        $exempt->annotate_ids('user', 'userid');
        $exempt->annotate_ids('user', 'usermodified');
        $exempt->annotate_ids('group', 'groupid');
    }

    /**
     * A list of records inside of the element of this rule.
     *
     * @param backup_nested_element $wrapper
     * @param string $name
     * @param string[] $fields
     * @return backup_nested_element one record
     */
    private function add_list(backup_nested_element $wrapper, string $name, array $fields): backup_nested_element {
        $list = new backup_nested_element($name . 's');
        $element = new backup_nested_element($name, ['id'], $fields);
        $wrapper->add_child($list);
        $list->add_child($element);
        return $element;
    }
}
