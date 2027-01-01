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
 * List of the cards for teachers.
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
use moodle_url;
use quizaccess_warmup\local\access;
use quizaccess_warmup\local\cards;
use quizaccess_warmup\local\cardtypes;
use quizaccess_warmup\local\cardview;
use quizaccess_warmup\local\deck;
use quizaccess_warmup\local\settings;
use stdClass;

/**
 * The cards in their order, what can be done with them, and how they look.
 */
class editor implements named_templatable, renderable {
    /**
     * The editor of a quiz.
     *
     * @param access $access
     */
    public function __construct(
        /** @var access the quiz. */
        private readonly access $access,
    ) {
    }

    #[\Override]
    public function get_template_name(renderer_base $renderer): string {
        return 'quizaccess_warmup/editor';
    }

    /**
     * Title, place in the navigation and layout, the same for all pages for staff.
     *
     * @param access $access
     * @param string $title
     */
    public static function prepare_page(access $access, string $title): void {
        global $PAGE;
        $PAGE->set_pagelayout('incourse');
        $PAGE->set_title($title . ': ' . $access->cm->get_formatted_name());
        $PAGE->set_heading($access->course->fullname);
        $PAGE->activityheader->disable();
        $PAGE->set_secondary_active_tab('modulepage');
        $PAGE->add_body_class('limitedwidth-off');
        $PAGE->navbar->add($title);
        // Moodle 5.3 adds a bar with "Next" for the next activity. Beside a deck of cards it leads people out by mistake.
        if (method_exists($PAGE, 'set_show_navigation_footer')) {
            $PAGE->set_show_navigation_footer(false);
        }
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $cmid = (int)$this->access->cm->id;
        $quiz = $this->access->quizobj->get_quiz();
        $url = new moodle_url('/mod/quiz/accessrule/warmup/edit.php', ['cmid' => $cmid]);
        $view = new cardview($this->access->context, $quiz, true);
        $cards = deck::cards($this->access->quizid());
        $rows = [];
        $previews = [];
        foreach ($cards as $card) {
            $type = cardtypes::get($card->type);
            $preview = $view->export($card);
            $rows[] = [
                'id' => (int)$card->id,
                'number' => count($rows) + 1,
                'title' => $card->title,
                'movetitle' => get_string('movecontent', 'moodle', $card->title),
                'typename' => $type ? $type::name() : get_string('unknowntype', 'quizaccess_warmup'),
                'icon' => $type ? $type::icon() : 'fa-circle-exclamation',
                'known' => $type !== null,
                'everytime' => (bool)$card->everytime,
                'inpanel' => (bool)$card->inpanel,
                'first' => !$rows,
                'last' => count($rows) + 1 === count($cards),
                'editurl' => (new moodle_url($url, ['card' => $card->id]))->out(false),
            ];
            if ($preview) {
                $previews[] = $preview;
            }
        }
        $types = [];
        $room = (new cards($this->access->quizid(), $this->access->context))->room();
        foreach ($room ? cardtypes::offered() : [] as $key => $class) {
            $types[] = [
                'name' => $class::name(),
                'hint' => $class::hint(),
                'icon' => $class::icon(),
                'url' => (new moodle_url($url, ['add' => $key]))->out(false),
            ];
        }
        return [
            'cmid' => $cmid,
            'action' => $url->out(false),
            'sesskey' => sesskey(),
            'quizname' => format_string($quiz->name, true, ['context' => $this->access->context, 'escape' => false]),
            'quizurl' => $this->access->quizobj->view_url()->out(false),
            'settingsurl' => (new moodle_url('/course/modedit.php', ['update' => $cmid]))->out(false),
            'cansettings' => has_capability('moodle/course:manageactivities', $this->access->context),
            'copyurl' => (new moodle_url('/mod/quiz/accessrule/warmup/copy.php', ['cmid' => $cmid]))->out(false),
            'cards' => $rows,
            'hascards' => (bool)$rows,
            'previews' => $previews,
            'types' => $types,
            'full' => !$types,
            'max' => deck::MAX_CARDS,
            'duty' => settings::duty_options()[settings::duty($quiz)],
            'notes' => $this->notes($quiz, $cards),
        ];
    }

    /**
     * Things that would surprise the teacher later.
     *
     * @param stdClass $quiz
     * @param stdClass[] $cards
     * @return array[]
     */
    private function notes(stdClass $quiz, array $cards): array {
        $notes = [];
        $duty = settings::duty($quiz);
        if ($duty === settings::DUTY_OFF) {
            $notes[] = 'noteoff';
        } else if ($duty === settings::DUTY_EACH && $cards && !array_filter(array_column($cards, 'everytime'))) {
            $notes[] = 'noteeverytime';
        }
        return array_map(fn($key) => ['text' => get_string($key, 'quizaccess_warmup')], $notes);
    }
}
