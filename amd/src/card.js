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
 * Makes cards move: turns flashcards, opens steps, loads films.
 *
 * @module     quizaccess_warmup/card
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {notifyFilterContentUpdated} from 'core_filters/events';

/**
 * Turns a flashcard over. Until this runs, the back is a part that opens below the front.
 *
 * @param {HTMLElement} flash
 */
const initFlash = (flash) => {
    const back = flash.querySelector('[data-region="back"]');
    const front = flash.querySelector('[data-region="front"]');
    const button = flash.querySelector('[data-action="turn"]');
    const show = (turned) => {
        flash.classList.toggle('is-turned', turned);
        // The side that cannot be seen must not be read out or reached with the keyboard either.
        front.inert = turned;
        back.inert = !turned;
    };
    flash.classList.add('is-flip');
    back.open = true;
    button.hidden = false;
    show(false);
    button.addEventListener('click', () => show(!flash.classList.contains('is-turned')));
};

/**
 * Opens the steps of an example one after the other.
 *
 * @param {HTMLElement} list
 */
const initSteps = (list) => {
    const button = list.parentElement.querySelector('[data-action="nextstep"]');
    const steps = [...list.children];
    if (steps.length < 2) {
        return;
    }
    steps.slice(1).forEach((step) => {
        step.hidden = true;
    });
    button.hidden = false;
    button.addEventListener('click', () => {
        const next = steps.find((step) => step.hidden);
        if (!next) {
            return;
        }
        next.hidden = false;
        button.hidden = !steps.some((step) => step.hidden);
        next.focus({preventScroll: true});
        next.scrollIntoView({block: 'nearest'});
    });
};

/**
 * Loads a film from another site after a click.
 *
 * @param {HTMLElement} film
 */
const initFilm = (film) => {
    const ask = film.querySelector('[data-region="ask"]');
    if (!ask) {
        return;
    }
    ask.hidden = false;
    ask.querySelector('[data-action="loadfilm"]').addEventListener('click', () => {
        const player = film.querySelector('[data-region="player"]');
        player.append(film.querySelector('template').content.cloneNode(true));
        ask.hidden = true;
        // The media player of Moodle waits for this to set its players up.
        notifyFilterContentUpdated([player]);
    });
};

/**
 * Prepares all cards inside of an element. Calling it twice for the same element does no harm.
 *
 * @param {HTMLElement} root
 */
export const init = (root) => {
    [['flash', initFlash], ['steps', initSteps], ['film', initFilm]].forEach(([name, start]) => {
        root.querySelectorAll(`[data-warmup-${name}]:not([data-ready])`).forEach((element) => {
            element.dataset.ready = '1';
            start(element);
        });
    });
};
