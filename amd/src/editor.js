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
 * Editor of the cards: order by dragging, and a preview that follows the form.
 *
 * @module     quizaccess_warmup/editor
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import jQuery from 'jquery';
import Ajax from 'core/ajax';
import Fragment from 'core/fragment';
import Notification from 'core/notification';
import Pending from 'core/pending';
import SortableList from 'core/sortable_list';
import Templates from 'core/templates';
import {init as initCards} from 'quizaccess_warmup/card';

/** How often the form is compared with the preview. Editors tell about changes in different ways, so we look ourselves. */
const LOOK_EVERY = 700;
/** Milliseconds until a failed preview is asked for again. */
const RETRY_AFTER = 5000;

/**
 * Switches the preview between the width of a phone and that of a laptop.
 *
 * @param {HTMLElement} preview
 */
const initWidth = (preview) => {
    const group = preview.querySelector('[data-region="width"]');
    const screen = preview.querySelector('[data-region="screen"]');
    group.hidden = false;
    group.addEventListener('click', (e) => {
        const button = e.target.closest('[data-width]');
        if (button) {
            screen.classList.toggle('is-phone', button.dataset.width === 'phone');
            group.querySelectorAll('[data-width]').forEach((other) => other.setAttribute('aria-pressed', String(other === button)));
        }
    });
};

/**
 * Numbers the buttons of the rows again after a move, so the first card cannot go up and the last one cannot go down.
 *
 * @param {HTMLElement} list
 */
const updateArrows = (list) => {
    const rows = [...list.children];
    rows.forEach((row, i) => {
        row.querySelector('[value="up"]').disabled = i === 0;
        row.querySelector('[value="down"]').disabled = i === rows.length - 1;
    });
};

/**
 * Starts the list of the cards.
 */
export const initList = () => {
    const editor = document.querySelector('[data-warmup-editor]');
    const list = editor.querySelector('[data-region="list"]');
    const preview = editor.querySelector('[data-region="preview"]');
    if (!preview) {
        return;
    }
    initCards(preview);
    initWidth(preview);
    list.querySelectorAll('[data-region="handle"]').forEach((handle) => {
        handle.hidden = false;
    });
    const sortable = new SortableList(list, {moveHandlerSelector: '[data-drag-type="move"]'});
    // The dialogue for moving without a mouse prints names as HTML.
    sortable.getElementName = (element) => {
        const name = document.createElement('span');
        name.textContent = element.attr('data-name');
        return jQuery.Deferred().resolve(name.innerHTML);
    };
    list.querySelectorAll(':scope > li').forEach((row) => {
        // The list of core speaks jQuery. Its events do not reach addEventListener.
        jQuery(row).on(SortableList.EVENTS.DROP, async(e, info) => {
            e.stopPropagation();
            if (!info.positionChanged) {
                return;
            }
            const pending = new Pending('quizaccess_warmup/sort');
            const ids = [...list.children].map((item) => Number(item.dataset.id));
            updateArrows(list);
            // The preview shows the same order.
            const screen = preview.querySelector('[data-region="screen"]');
            ids.forEach((id) => {
                const card = screen.querySelector(`[data-warmup-card="${id}"]`);
                if (card) {
                    screen.append(card);
                }
            });
            try {
                await Ajax.call([{
                    methodname: 'quizaccess_warmup_sort_cards',
                    args: {cmid: Number(editor.dataset.warmupEditor), ids},
                }])[0];
            } catch (error) {
                await Notification.exception(error);
            }
            pending.resolve();
        });
    });
};

/**
 * Starts the preview beside the form of a card.
 */
export const initForm = () => {
    const editor = document.querySelector('[data-warmup-form]');
    const form = editor.querySelector('form.mform');
    const preview = editor.querySelector('[data-region="preview"]');
    const screen = preview.querySelector('[data-region="screen"]');
    const offline = preview.querySelector('[data-region="offline"]');
    let shown = null;
    let busy = false;
    let leaving = false;

    const read = () => {
        window.tinymce?.triggerSave();
        const data = new URLSearchParams(new FormData(form));
        data.delete('sesskey');
        return data.toString();
    };
    const look = async() => {
        if (busy || leaving || document.hidden) {
            return;
        }
        const data = read();
        if (data === shown) {
            return;
        }
        busy = true;
        const pending = new Pending('quizaccess_warmup/preview');
        try {
            const {html, js} = await new Promise((resolve, reject) => {
                Fragment.loadFragment('quizaccess_warmup', 'preview', editor.dataset.contextid, {type: editor.dataset.type, data})
                    .then((html, js) => resolve({html, js})).catch(reject);
            });
            // Somebody who writes the back of a card, or the last step, wants to go on seeing it.
            const turned = screen.querySelector('.is-turned') !== null;
            const open = screen.querySelectorAll('[data-warmup-steps] > li:not([hidden])').length;
            await Templates.replaceNodeContents(screen, html, js);
            initCards(screen);
            if (turned) {
                screen.querySelector('[data-action="turn"]')?.click();
            }
            screen.querySelectorAll('[data-warmup-steps] > li').forEach((step, i, steps) => {
                step.hidden = step.hidden && i >= open;
                screen.querySelector('[data-action="nextstep"]').hidden = steps[steps.length - 1].hidden === false;
            });
            offline.hidden = true;
        } catch (error) {
            // Typing goes on. The text itself is only in the form.
            offline.hidden = false;
            setTimeout(() => {
                shown = null;
            }, RETRY_AFTER);
        }
        shown = data;
        busy = false;
        pending.resolve();
    };
    preview.hidden = false;
    initWidth(preview);
    // A preview asked for after "Save" would take the message "saved" out of the session before the next page can show it.
    window.addEventListener('submit', (event) => {
        leaving = event.target === form && !event.defaultPrevented;
    });
    window.addEventListener('pageshow', () => {
        leaving = false;
    });
    look();
    setInterval(look, LOOK_EVERY);
};
