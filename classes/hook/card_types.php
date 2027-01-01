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
 * Hook for new kinds of cards.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup\hook;

use quizaccess_warmup\card\base;

/**
 * Lets other plugins add kinds of cards.
 *
 * A callback calls {@see self::add()} with the name of a class that extends {@see base}.
 */
#[\core\attribute\label('Lets plugins add kinds of cards to the quiz warm-up')]
#[\core\attribute\tags('quizaccess_warmup')]
final class card_types {
    /** @var string[] class by key. */
    private array $types = [];

    /**
     * Adds a kind of card. The name of an existing kind cannot be used again.
     *
     * @param string $class
     */
    public function add(string $class): void {
        if (!is_subclass_of($class, base::class)) {
            debugging("$class does not extend " . base::class, DEBUG_DEVELOPER);
            return;
        }
        $key = $class::key();
        if (isset($this->types[$key]) || !preg_match('/^[a-z][a-z0-9_]{0,29}$/', $key)) {
            debugging("The kind of card '$key' is not valid or exists already.", DEBUG_DEVELOPER);
            return;
        }
        $this->types[$key] = $class;
    }

    /**
     * All kinds that were added.
     *
     * @return string[] class by key
     */
    public function all(): array {
        return $this->types;
    }
}
