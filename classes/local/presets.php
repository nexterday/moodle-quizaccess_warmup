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
 * Sets of settings for typical situations.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup\local;

use core_text;

/**
 * Presets fill in the settings of a quiz. Everything can be changed afterwards, and a quiz does not remember its preset.
 *
 * Three come with the plugin; people with the right to configure the site can add own ones.
 */
class presets {
    /** Most own presets of a site. */
    public const MAX = 20;

    /**
     * All presets, those of the plugin first.
     *
     * @return array[] name, hint and values, by key
     */
    public static function all(): array {
        $own = [];
        foreach (self::own() as $key => $preset) {
            $own[$key] = $preset + ['hint' => ''];
        }
        return self::included() + $own;
    }

    /**
     * Presets of the plugin.
     *
     * @return array[]
     */
    private static function included(): array {
        $values = [
            'refresh' => ['duty' => settings::DUTY_EACH, 'allowskip' => 1],
            'lab' => ['duty' => settings::DUTY_EACH, 'allowskip' => 0, 'panel' => 0,
                'confirmtext' => get_string('preset_lab_confirm', 'quizaccess_warmup')],
            'exam' => ['duty' => settings::DUTY_ONCE, 'panel' => 1],
        ];
        $presets = [];
        foreach ($values as $key => $set) {
            $presets[$key] = [
                'name' => get_string('preset_' . $key, 'quizaccess_warmup'),
                'hint' => get_string('preset_' . $key . '_hint', 'quizaccess_warmup'),
                'values' => (array)settings::clean($set),
            ];
        }
        return $presets;
    }

    /**
     * Presets of the site.
     *
     * @return array[] name and values, by key
     */
    public static function own(): array {
        $stored = json_decode((string)get_config('quizaccess_warmup', 'presets'), true);
        $presets = [];
        foreach (is_array($stored) ? $stored : [] as $key => $preset) {
            if (is_array($preset) && isset($preset['name'])) {
                $presets[(string)$key] = [
                    'name' => (string)$preset['name'], 'values' => (array)settings::clean((array)($preset['values'] ?? [])),
                ];
            }
        }
        return $presets;
    }

    /**
     * Adds a preset of the site.
     *
     * @param string $name
     * @param array $values settings by field
     * @return bool false if there are too many already
     */
    public static function add(string $name, array $values): bool {
        $presets = self::own();
        if (count($presets) >= self::MAX) {
            return false;
        }
        $presets['site' . random_string(8)] = [
            'name' => core_text::substr(trim(fix_utf8($name)), 0, 100), 'values' => (array)settings::clean($values),
        ];
        self::store($presets);
        return true;
    }

    /**
     * Removes a preset of the site. Quizzes that were set up with it keep their settings.
     *
     * @param string $key
     */
    public static function delete(string $key): void {
        self::store(array_diff_key(self::own(), [$key => 1]));
    }

    /**
     * Stores the presets of the site.
     *
     * @param array $presets
     */
    private static function store(array $presets): void {
        set_config('presets', json_encode($presets, JSON_UNESCAPED_UNICODE), 'quizaccess_warmup');
    }
}
