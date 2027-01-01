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
 * What the plugin does when Moodle builds a page.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup;

use core\hook\output\before_footer_html_generation;
use mod_quiz\quiz_settings;
use quizaccess_warmup\local\cardview;
use quizaccess_warmup\local\deck;
use quizaccess_warmup\local\settings;
use Throwable;

/**
 * Adds the side panel to the pages of a running attempt.
 */
class hook_callbacks {
    /** Pages of a running attempt. The review is none: it can be open when others still have to write. */
    private const PAGES = ['mod-quiz-attempt', 'mod-quiz-summary'];

    /**
     * Adds the cards that may be used during the attempt.
     *
     * This runs at the end of every page of the site, so it leaves as early as it can. The pages of the quiz have already
     * checked that the person may see the attempt. The secure window prints this part too, blocks it does not.
     *
     * @param before_footer_html_generation $hook
     */
    public static function add_panel(before_footer_html_generation $hook): void {
        global $USER;
        $page = $hook->renderer->get_page();
        if (!in_array($page->pagetype, self::PAGES, true) || !$page->cm || $page->cm->modname !== 'quiz') {
            return;
        }
        try {
            $quizid = (int)$page->cm->instance;
            $settings = settings::stored($quizid);
            $cards = $settings->duty !== settings::DUTY_OFF && $settings->panel ? deck::panel_cards($quizid) : [];
            if (!$cards) {
                return;
            }
            $view = new cardview($page->cm->context, quiz_settings::create($quizid, (int)$USER->id)->get_quiz());
            $cards = array_values(array_filter(array_map($view->export(...), $cards)));
            if ($cards) {
                $hook->add_html($hook->renderer->render_from_template('quizaccess_warmup/panel', [
                    'cards' => $cards,
                    'single' => count($cards) === 1,
                    'key' => $USER->id . '-' . $quizid,
                ]));
                $page->requires->js_call_amd('quizaccess_warmup/panel', 'init');
            }
        } catch (Throwable $e) {
            // An exam goes on without the panel rather than not at all.
            debugging('The side panel of the warm-up cannot be shown: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }
}
