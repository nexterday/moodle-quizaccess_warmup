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
 * Shows the cards one at a time, keeps the place and starts the attempt.
 *
 * @module     quizaccess_warmup/deck
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {call} from 'core/ajax';
import {init as initCards} from 'quizaccess_warmup/card';
import {notifyFilterContentUpdated} from 'core_filters/events';

/** Longest time to wait for the server, in milliseconds. A server that hangs must not hold anybody up. */
const PATIENCE = 12000;
/** Shortest way of a swipe, in pixels. */
const SWIPE = 60;
/** Elements that need the arrow keys or the finger for themselves. */
const OWN_KEYS = 'input, textarea, select, video, audio, iframe, .video-js, .mediaplugin, [contenteditable]';

/**
 * Calls a web service of the plugin. Without an open session it fails instead of loading the login page.
 *
 * @param {String} name
 * @param {Object} args
 * @returns {Promise}
 */
const send = (name, args) => Promise.resolve(
    call([{methodname: `quizaccess_warmup_${name}`, args}], true, true, true, PATIENCE)[0]
);

/**
 * Whether the server has answered that the session is over.
 *
 * @param {Object} error
 * @returns {Boolean}
 */
const isLoggedOut = (error) => ['servicerequireslogin', 'invalidsesskey', 'requireloginerror'].includes(error?.errorcode);

/**
 * Whether an element, or one around it, can be moved sideways.
 *
 * @param {HTMLElement} element
 * @param {HTMLElement} root
 * @returns {Boolean}
 */
const scrollsSideways = (element, root) => {
    for (let e = element; e && e !== root; e = e.parentElement) {
        if (e.scrollWidth > e.clientWidth + 2 && ['auto', 'scroll'].includes(getComputedStyle(e).overflowX)) {
            return true;
        }
    }
    return false;
};

/** The deck of one page. */
class Deck {
    /**
     * Reads the state out of the page.
     *
     * @param {HTMLElement} root
     */
    constructor(root) {
        this.root = root;
        this.cmid = Number(root.dataset.cmid);
        this.all = root.dataset.all === '1';
        this.stores = root.dataset.stores === '1';
        this.places = [...root.querySelectorAll('[data-region="deck"] > li')];
        this.ids = this.places.map((place) => Number(place.dataset.card));
        this.shown = root.dataset.shown.split(',').map(Number);
        this.seen = new Set(this.places.filter((place) => place.dataset.seen).map((place) => Number(place.dataset.card)));
        this.mintime = Number(root.dataset.mintime) * 1000;
        this.readyAt = Date.now() + Number(root.dataset.wait) * 1000;
        this.firstShown = new Map();
        this.current = Number(root.dataset.start);
        this.isDeck = root.classList.contains('is-deck');
        this.busy = false;
        this.saving = Promise.resolve();
    }

    /**
     * One of the parts of the page.
     *
     * @param {String} name
     * @returns {HTMLElement|null}
     */
    part(name) {
        return this.root.querySelector(`[data-region="${name}"]`);
    }

    /**
     * A text that was loaded with the page.
     *
     * @param {String} name
     * @param {String|Number} value
     * @returns {String}
     */
    text(name, value = '') {
        return this.root.querySelector(`[data-text="${name}"]`).textContent.replace('%1', value);
    }

    /** Connects everything. */
    start() {
        initCards(this.root);
        this.root.querySelectorAll('[data-warmup-question]').forEach((form) => {
            form.addEventListener('submit', (event) => this.answer(event, form));
        });
        this.part('finish')?.addEventListener('submit', (event) => this.finish(event));
        this.part('go')?.addEventListener('submit', (event) => this.go(event));
        // Coming back with the button of the browser shows the page as it was left, also a locked button.
        window.addEventListener('pageshow', () => this.setBusy(false));
        if (this.isDeck) {
            this.startDeck();
        }
        window.setInterval(() => this.tick(), 500);
        this.tick();
    }

    /** Adds what only the single card needs. */
    startDeck() {
        this.part('nav').hidden = false;
        this.part('track').hidden = false;
        this.root.querySelector('[data-action="next"]').addEventListener('click', () => this.move(1));
        this.root.querySelector('[data-action="back"]').addEventListener('click', () => this.move(-1));
        document.addEventListener('keydown', (event) => this.key(event));
        window.addEventListener('online', () => this.save());
        let from = null;
        this.part('deck').addEventListener('touchstart', (event) => {
            const own = event.target.closest(OWN_KEYS) || scrollsSideways(event.target, this.root);
            from = event.touches.length === 1 && !own ? event.touches[0] : null;
        }, {passive: true});
        this.part('deck').addEventListener('touchend', (event) => {
            const to = event.changedTouches[0];
            const x = from ? to.clientX - from.clientX : 0;
            // More sideways than down, and nobody is selecting text.
            if (Math.abs(x) > SWIPE && Math.abs(x) > 2 * Math.abs(to.clientY - from.clientY)
                    && window.getSelection().isCollapsed) {
                this.move(x < 0 === !this.isRtl() ? 1 : -1);
            }
            from = null;
        }, {passive: true});
        this.root.classList.add('is-ready');
        this.show(this.current, 0);
    }

    /**
     * Whether the page runs from right to left.
     *
     * @returns {Boolean}
     */
    isRtl() {
        return getComputedStyle(this.root).direction === 'rtl';
    }

    /**
     * Moves with the arrow keys.
     *
     * @param {KeyboardEvent} event
     */
    key(event) {
        const step = {ArrowRight: 1, ArrowLeft: -1}[event.key];
        const elsewhere = event.target !== document.body && !this.root.contains(event.target);
        if (!step || elsewhere || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey
                || event.target.closest?.(OWN_KEYS)) {
            return;
        }
        event.preventDefault();
        this.move(this.isRtl() ? -step : step);
    }

    /**
     * Milliseconds that the card on the screen still has to stay.
     *
     * @returns {Number}
     */
    left() {
        const id = this.ids[this.current];
        if (!this.mintime || !id || this.seen.has(id)) {
            return 0;
        }
        return Math.max(0, this.firstShown.get(id) + this.mintime - Date.now());
    }

    /**
     * Goes some cards on or back.
     *
     * @param {Number} by
     */
    move(by) {
        const to = this.current + by;
        if (this.busy || to < 0 || to >= this.places.length || (by > 0 && this.left() > 0)) {
            return;
        }
        if (by > 0) {
            this.seen.add(this.ids[this.current]);
        }
        this.show(to, by);
        this.save();
    }

    /**
     * Shows one card.
     *
     * @param {Number} to
     * @param {Number} by direction, 0 for the first one of the page
     */
    show(to, by) {
        // A film on a card that nobody sees would go on talking.
        this.places[this.current].querySelectorAll('video, audio').forEach((media) => media.pause());
        this.places.forEach((place, i) => place.classList.toggle('is-current', i === to));
        this.current = to;
        const id = this.ids[to];
        const place = this.places[to];
        if (!this.firstShown.has(id)) {
            this.firstShown.set(id, Date.now());
            // Formulas and players measure themselves, which needs a visible card.
            notifyFilterContentUpdated([place]);
        }
        const last = to === this.places.length - 1;
        this.part('count').textContent = last ? this.text('last') : this.text('count', to + 1);
        this.root.querySelectorAll('[data-region="mark"]').forEach((mark, i) => {
            mark.classList.toggle('is-done', i < to);
            mark.classList.toggle('is-here', i === to);
        });
        this.root.style.setProperty('--wu-below', Math.min(2, this.places.length - 1 - to));
        this.root.querySelector('[data-action="back"]').disabled = to === 0;
        this.root.querySelector('[data-action="next"]').hidden = last;
        this.say('');
        this.tick();
        if (by) {
            this.slide(place, by);
            place.querySelector('.warmup-title').focus({preventScroll: true});
            if (this.root.getBoundingClientRect().top < 0) {
                this.root.scrollIntoView({block: 'start'});
            }
        }
    }

    /**
     * Lets the new card come in from its side.
     *
     * @param {HTMLElement} place
     * @param {Number} by
     */
    slide(place, by) {
        if (!place.animate) {
            return;
        }
        const calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const way = (by > 0) === !this.isRtl() ? 28 : -28;
        const from = calm ? {opacity: 0} : {opacity: 0, transform: `translateX(${way}px)`};
        place.firstElementChild.animate([from, {opacity: 1, transform: 'none'}], {duration: 180, easing: 'ease-out'});
    }

    /** Updates the seconds on the buttons. */
    tick() {
        if (this.isDeck) {
            const left = Math.ceil(this.left() / 1000);
            const next = this.root.querySelector('[data-action="next"]');
            next.setAttribute('aria-disabled', left > 0 ? 'true' : 'false');
            next.classList.toggle('disabled', left > 0);
            this.part('seconds').textContent = left > 0 ? `(${left})` : '';
        }
        const wait = this.part('wait');
        if (wait) {
            const left = Math.max(0, Math.ceil((this.readyAt - Date.now()) / 1000));
            wait.hidden = left === 0;
            wait.textContent = left > 0 ? this.text('wait', left) : '';
            this.part('finish').querySelector('button').disabled = this.busy || left > 0;
        }
    }

    /**
     * Stores the place in the background, one request after the other, and always the newest state. If it fails, the next
     * card tries again. Nobody has to wait or to know.
     */
    save() {
        if (!this.stores) {
            return;
        }
        this.unsaved = true;
        this.saving = this.saving.then(() => {
            if (!this.unsaved) {
                return null;
            }
            this.unsaved = false;
            const seen = [...this.seen].filter((id) => id > 0);
            return send('save_place', {cmid: this.cmid, card: this.ids[this.current], seen});
        }).catch(() => null);
    }

    /**
     * Shows a message under the card.
     *
     * @param {String} text
     * @param {Boolean} reload whether a link to load the page again helps
     */
    say(text, reload = false) {
        const box = this.part('message');
        box.textContent = text;
        if (reload) {
            const link = document.createElement('a');
            link.href = window.location.href;
            link.textContent = this.text('reload');
            box.append(' ', link);
        }
    }

    /**
     * Locks the page while an answer of the server is awaited.
     *
     * @param {Boolean} busy
     */
    setBusy(busy) {
        this.busy = busy;
        this.root.toggleAttribute('data-busy', busy);
        this.root.querySelectorAll('form button[type="submit"]').forEach((button) => {
            button.disabled = busy;
        });
        this.tick();
    }

    /**
     * Has an answer judged.
     *
     * @param {SubmitEvent} event
     * @param {HTMLFormElement} form
     */
    async answer(event, form) {
        event.preventDefault();
        if (this.busy) {
            return;
        }
        // The button itself is the answer on some cards.
        const response = event.submitter?.name === 'response' ? event.submitter.value : new FormData(form).get('response') ?? '';
        const result = form.closest('[data-warmup-card]').querySelector('[data-region="result"]');
        this.setBusy(true);
        this.say('');
        try {
            const args = {cmid: this.cmid, card: Number(form.dataset.warmupQuestion), response, all: this.all};
            const verdict = await send('check_answer', args);
            if (verdict.valid) {
                result.innerHTML = verdict.html;
                notifyFilterContentUpdated([result]);
            } else {
                result.textContent = this.text('noanswer');
            }
            form.querySelectorAll('li').forEach((step) => {
                step.classList.toggle('is-chosen', step.contains(event.submitter));
            });
            result.scrollIntoView({block: 'nearest'});
        } catch (error) {
            const over = isLoggedOut(error);
            this.say(this.text(over ? 'loggedout' : 'answeroffline'), over);
        }
        this.setBusy(false);
    }

    /**
     * Ends the warm-up and starts the attempt. Only this step needs the server.
     *
     * @param {SubmitEvent} event
     */
    async finish(event) {
        event.preventDefault();
        if (this.busy) {
            return;
        }
        const box = this.root.querySelector('[name="confirmed"]');
        this.setBusy(true);
        this.say('');
        try {
            const reply = await send('finish', {cmid: this.cmid, shown: this.shown, confirmed: box ? box.checked : false});
            if (reply.problem === '') {
                this.leave();
                return;
            }
            if (reply.problem === 'newcards') {
                window.location.reload();
                return;
            }
            this.readyAt = Date.now() + reply.wait * 1000;
            this.say(reply.problem === 'confirmfirst' ? this.text('confirmfirst') : '');
        } catch (error) {
            const over = isLoggedOut(error);
            this.say(this.text(over ? 'loggedout' : 'startoffline'), over);
        }
        this.setBusy(false);
    }

    /** Goes on to the attempt, or to the page of the quiz if it cannot start from here. */
    leave() {
        const go = this.part('go');
        if (go) {
            // This way skips the handler for the click.
            go.submit();
        } else {
            window.location.assign(this.part('quiz').href);
        }
    }

    /**
     * Starts an attempt without anything to store. A second click must not send it twice.
     *
     * @param {SubmitEvent} event
     */
    go(event) {
        if (this.busy) {
            event.preventDefault();
            return;
        }
        this.busy = true;
    }
}

/** Starts the deck of the page. */
export const init = () => {
    const root = document.querySelector('[data-region="warmup"]');
    if (root && !root.dataset.ready) {
        root.dataset.ready = '1';
        new Deck(root).start();
    }
};
