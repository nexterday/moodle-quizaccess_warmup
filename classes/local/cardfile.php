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
 * Finds the files of cards for the people who may have them.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup\local;

use context;
use mod_quiz\quiz_settings;
use stdClass;
use stored_file;

/**
 * Pictures, films and captions. A file is open exactly as long as its card.
 */
class cardfile {
    /** File areas of a card. */
    private const AREAS = ['content', 'film'];

    /**
     * Keeps a file that may be sent.
     *
     * @param stored_file $file
     * @param int|null $lifetime
     */
    private function __construct(
        /** @var stored_file the file. */
        public readonly stored_file $file,
        /** @var int|null seconds for which a browser keeps it, null for the usual time of the site. */
        public readonly ?int $lifetime,
    ) {
    }

    /**
     * The file behind an address, if the current user may open its card now.
     *
     * @param stdClass $cm of the quiz
     * @param context $context
     * @param string $area
     * @param array $args id of the card, folders and name
     * @return self|null
     */
    public static function find(stdClass $cm, context $context, string $area, array $args): ?self {
        global $DB;
        if ($context->contextlevel != CONTEXT_MODULE || !in_array($area, self::AREAS, true) || count($args) < 2) {
            return null;
        }
        $cardid = (int)array_shift($args);
        $card = $DB->get_record('quizaccess_warmup_card', ['id' => $cardid, 'quizid' => $cm->instance], 'id, inpanel');
        if (!$card || !self::is_open($cm, $context, $cardid)) {
            return null;
        }
        $name = array_pop($args);
        $path = $args ? '/' . implode('/', $args) . '/' : '/';
        $file = get_file_storage()->get_file($context->id, 'quizaccess_warmup', $area, $cardid, $path, $name);
        // The browser asks each time for what will be closed during the attempt. A kept copy would still open then.
        return $file && !$file->is_directory() ? new self($file, $card->inpanel ? null : 0) : null;
    }

    /**
     * Whether the current user may open a card now. Students go by the same rules as on the page with the cards.
     *
     * @param stdClass $cm
     * @param context $context
     * @param int $cardid
     * @return bool
     */
    private static function is_open(stdClass $cm, context $context, int $cardid): bool {
        global $CFG, $USER;
        if (has_capability('mod/quiz:preview', $context) || access::may('quizaccess/warmup:manage', $context)) {
            return true;
        }
        if (!has_capability('mod/quiz:attempt', $context)) {
            return false;
        }
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $userid = (int)$USER->id;
        $walk = new walk(quiz_settings::create((int)$cm->instance, $userid), $userid, true);
        return isset($walk->cards()[$cardid]);
    }
}
