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
 * List of the kinds of cards.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup\local;

use quizaccess_warmup\card;
use quizaccess_warmup\hook\card_types;

/**
 * Knows all kinds of cards, the own ones and those of other plugins.
 */
class cardtypes {
    /** Own kinds, in the order of the menu. */
    private const OWN = [
        card\text::class, card\formula::class, card\flash::class, card\example::class,
        card\question::class, card\slip::class, card\film::class, card\rules::class,
    ];

    /**
     * All kinds.
     *
     * @return string[] class by key
     */
    public static function all(): array {
        $hook = new card_types();
        foreach (self::OWN as $class) {
            $hook->add($class);
        }
        \core\di::get(\core\hook\manager::class)->dispatch($hook);
        return $hook->all();
    }

    /**
     * Kinds that teachers can add. The site can take some away; cards that exist already stay and can be edited.
     *
     * @return string[] class by key
     */
    public static function offered(): array {
        $off = array_filter(explode(',', (string)get_config('quizaccess_warmup', 'hiddentypes')));
        return array_diff_key(self::all(), array_flip($off));
    }

    /**
     * The kind with this key.
     *
     * @param string $key
     * @return card\base|null null if the plugin that brought it is gone
     */
    public static function get(string $key): ?card\base {
        $class = self::all()[$key] ?? null;
        return $class ? new $class() : null;
    }
}
