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
 * Fills the settings of a quiz from a preset.
 *
 * @module     quizaccess_warmup/presets
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Waits for a choice. The values stay changeable, and nothing is stored before the form is saved.
 */
export const init = () => {
    const data = document.querySelector('[data-warmup-presets]');
    const select = document.querySelector('select[name="warmup_preset"]');
    if (!data || !select) {
        return;
    }
    const presets = JSON.parse(data.dataset.warmupPresets);
    select.addEventListener('change', () => {
        Object.entries(presets[select.value] ?? {}).forEach(([field, value]) => {
            const input = select.form.elements[`warmup_${field}`];
            // A field that the site has locked is only text, or a hidden field that must stay as it is.
            if (input && input.type !== 'hidden') {
                input.value = value;
                input.dispatchEvent(new Event('change', {bubbles: true}));
            }
        });
    });
};
