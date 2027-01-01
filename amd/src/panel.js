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
 * Side panel with the cards that may be used during an attempt.
 *
 * @module     quizaccess_warmup/panel
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {init as initCards} from 'quizaccess_warmup/card';
import {notifyFilterContentUpdated} from 'core_filters/events';

/** Widest window in which the panel would cover the whole question. There it does not open by itself. */
const NARROW = 767;

/**
 * Reads or writes what was open. Some browsers forbid the storage, and then the panel just starts closed.
 *
 * @param {String} key
 * @param {Object} [state]
 * @returns {Object}
 */
const remember = (key, state) => {
    try {
        if (state) {
            sessionStorage.setItem(key, JSON.stringify(state));
        }
        return JSON.parse(sessionStorage.getItem(key)) ?? {};
    } catch (error) {
        return {};
    }
};

/** Turns the cards below the questions into a panel at the side. */
export const init = () => {
    const panel = document.querySelector('[data-region="warmup-panel"]');
    const dock = document.querySelector('[data-region="warmup-dock"]');
    if (!panel || panel.dataset.ready) {
        return;
    }
    panel.dataset.ready = '1';
    const key = `quizaccess_warmup-panel-${panel.dataset.key}`;
    const button = dock.querySelector('button');
    const cards = [...panel.querySelectorAll('details[data-card]')];
    const save = () => remember(key, {
        open: !panel.hidden, cards: cards.filter((card) => card.open).map((card) => card.dataset.card), top: panel.scrollTop,
    });
    const show = (open) => {
        panel.hidden = !open;
        button.setAttribute('aria-expanded', String(open));
        dock.classList.toggle('is-open', open);
    };

    // Outside of the form of the quiz: nothing in the panel may look like an answer to its autosave.
    const before = document.querySelector('#responseform') ?? document.querySelector('.quizsummaryofattempt');
    if (before) {
        before.before(dock);
    }
    // Directly in the page, so that no part of the theme can clip it.
    document.body.append(panel);
    panel.classList.add('is-side');
    panel.querySelector('[data-action="close"]').hidden = false;
    dock.hidden = false;
    initCards(panel);

    const last = remember(key);
    cards.forEach((card) => {
        card.open = last.cards ? last.cards.includes(card.dataset.card) : card.open;
        card.addEventListener('toggle', () => {
            if (card.open) {
                // Formulas measure themselves, which needs a visible card.
                notifyFilterContentUpdated([card]);
            }
            save();
        });
    });
    show(last.open === true && window.innerWidth > NARROW);
    panel.scrollTop = last.top ?? 0;

    const close = () => {
        show(false);
        save();
        button.focus({preventScroll: true});
    };
    button.addEventListener('click', () => {
        if (!panel.hidden) {
            close();
            return;
        }
        show(true);
        save();
        panel.querySelector('#warmup-panel-title').focus({preventScroll: true});
    });
    panel.querySelector('[data-action="close"]').addEventListener('click', close);
    panel.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            event.stopPropagation();
            close();
        }
    });
    window.addEventListener('pagehide', save);
};
