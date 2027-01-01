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
 * The page that shows staff who is ready.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup\output;

use core\output\named_templatable;
use core\output\renderable;
use core\output\renderer_base;
use core_reportbuilder\system_report_factory;
use moodle_url;
use quizaccess_warmup\local\access;
use quizaccess_warmup\local\exemptions;
use quizaccess_warmup\local\people;
use quizaccess_warmup\local\progress;
use quizaccess_warmup\local\settings;
use quizaccess_warmup\reportbuilder\local\systemreports\people as people_report;

/**
 * Figures, questions that went wrong, the table, and who was let through.
 */
class staffpage implements named_templatable, renderable {
    /**
     * The page for the current user.
     *
     * @param access $access
     * @param people $people
     * @param int $groupid chosen group, or 0
     */
    public function __construct(
        /** @var access the quiz. */
        private readonly access $access,
        /** @var people whom the user may see. */
        private readonly people $people,
        /** @var int chosen group, or 0. */
        private readonly int $groupid,
    ) {
    }

    #[\Override]
    public function get_template_name(renderer_base $renderer): string {
        return 'quizaccess_warmup/report';
    }

    /**
     * The figures as parts of a whole.
     *
     * @param int $duty
     * @return array
     */
    private function export_counts(int $duty): array {
        $counts = (new progress($this->people))->counts($duty, $this->groupid);
        $all = array_sum($counts);
        $states = [];
        foreach ($counts as $state => $number) {
            // Two states exist only in some quizzes.
            if ($number || !in_array($state, [progress::SKIPPED, progress::EXEMPT], true)) {
                $states[] = [
                    'state' => $state, 'label' => progress::label($state), 'number' => $number,
                    'share' => $all ? round(100 * $number / $all, 2) : 0,
                ];
            }
        }
        return ['all' => $all, 'states' => $states];
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $context = $this->access->context;
        $cmid = (int)$this->access->cm->id;
        $settings = settings::of_quiz($this->access->quizobj->get_quiz());
        $url = new moodle_url('/mod/quiz/accessrule/warmup/report.php', ['cmid' => $cmid]);
        $data = [
            'quizname' => format_string($this->access->cm->name, true, ['context' => $context, 'escape' => false]),
            'quizurl' => $this->access->quizobj->view_url()->out(false),
            'duty' => settings::duty_options()[$settings->duty],
            'off' => $settings->duty === settings::DUTY_OFF,
            'editurl' => has_capability('quizaccess/warmup:manage', $context)
                ? (new moodle_url('/mod/quiz/accessrule/warmup/edit.php', ['cmid' => $cmid]))->out(false) : '',
            'groupmenu' => groups_print_activity_menu($this->access->cm, $url, true),
            'nogroup' => $this->people->is_limited() && !$this->people->groups(),
        ];
        if ($data['nogroup']) {
            return $data;
        }
        $mayexempt = has_capability('quizaccess/warmup:exempt', $context);
        $exempturl = new moodle_url('/mod/quiz/accessrule/warmup/exempt.php', ['cmid' => $cmid]);
        $exemptions = $mayexempt ? exemptions::visible($this->people) : [];
        $questions = (new progress($this->people))->questions($this->groupid);
        $report = system_report_factory::create(people_report::class, $context, parameters: ['groupid' => $this->groupid]);
        return $data + $this->export_counts($settings->duty) + [
            'questions' => $questions,
            'hasquestions' => (bool)$questions,
            'least' => progress::MIN_ANSWERS,
            'table' => $report->output(),
            'exemptions' => $exemptions,
            'hasexemptions' => (bool)$exemptions,
            'groupurl' => $mayexempt && $this->people->groups() && in_array($settings->duty, settings::NEEDED, true)
                ? $exempturl->out(false) : '',
            'action' => $url->out(false),
            'sesskey' => sesskey(),
        ];
    }
}
