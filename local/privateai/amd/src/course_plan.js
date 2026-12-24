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
 * Board of a course plan: sort, change, add and remove sections and activities. Changes are saved by themselves.
 *
 * @module     local_privateai/course_plan
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import jQuery from 'jquery';
import Notification from 'core/notification';
import Pending from 'core/pending';
import SortableList from 'core/sortable_list';
import Templates from 'core/templates';
import {getString, getStrings} from 'core/str';

/** @type {Number} Milliseconds without typing before changes are saved. */
const DELAY = 800;

/** Entries of a list. While one is dragged with the mouse, the list also holds a copy of it. */
const NOT_COPY = ':not(.sortable-list-is-dragged)';

/** Course plan on the page. */
class CoursePlan {
    /**
     * Constructor.
     *
     * @param {HTMLElement} root Plan.
     * @param {Object} strings Texts by name.
     */
    constructor(root, strings) {
        this.root = root;
        this.strings = strings;
        this.version = Number(root.dataset.version);
        this.items = new Map(Object.entries(JSON.parse(root.dataset.items)));
        this.board = this.region('sections');
        this.name = root.querySelector('#lpai-plan-name');
        this.added = 0;
        this.timer = null;
        this.pending = null;
        this.saving = false;
        this.failed = false;
        this.stale = false;
        this.nameHandles();
        this.select(this.sections()[0].dataset.item);
        this.listen();
        this.sort();
    }

    /**
     * A part of the page.
     *
     * @param {String} name Name.
     * @param {HTMLElement} node Where to look.
     * @returns {HTMLElement}
     */
    region(name, node = this.root) {
        return node.querySelector(`[data-region="lpai-${name}"]`);
    }

    /**
     * Sections on the board in their order.
     *
     * @returns {HTMLElement[]}
     */
    sections() {
        return [...this.board.querySelectorAll(`:scope > [data-section]${NOT_COPY}`)];
    }

    /**
     * Activities of a section in their order.
     *
     * @param {HTMLElement} section Section.
     * @returns {HTMLElement[]}
     */
    cards(section) {
        return [...this.region('cards', section).querySelectorAll(`:scope > [data-card]${NOT_COPY}`)];
    }

    /**
     * Entry of a section or activity on the board.
     *
     * @param {String} key Section or activity.
     * @returns {HTMLElement}
     */
    entry(key) {
        return this.board.querySelector(`[data-item="${key}"]${NOT_COPY}`);
    }

    /**
     * Whether a key belongs to an activity.
     *
     * @param {String} key Section or activity.
     * @returns {Boolean}
     */
    isCard(key) {
        return 'type' in this.items.get(key);
    }

    /**
     * Show a section or activity in the fields.
     *
     * @param {String} key Section or activity.
     */
    select(key) {
        this.current = key;
        const item = this.items.get(key);
        this.board.querySelectorAll('[data-item]').forEach((node) => {
            const isCurrent = node.dataset.item === key;
            node.classList.toggle('local-privateai-plan-current', isCurrent);
            node.querySelector('[data-action="lpai-select"]').setAttribute('aria-pressed', isCurrent ? 'true' : 'false');
        });
        const editor = this.region('editor');
        editor.querySelectorAll('[data-for]').forEach((node) => {
            node.hidden = node.dataset.for !== (this.isCard(key) ? 'card' : 'section');
        });
        editor.querySelectorAll('[data-field]').forEach((field) => {
            const value = item[field.dataset.field] ?? '';
            field.value = Array.isArray(value) ? value.join('\n') : value;
        });
    }

    /**
     * Take over what was typed or chosen.
     *
     * @param {HTMLElement} field Field.
     */
    change(field) {
        const item = this.items.get(this.current);
        const entry = this.entry(this.current);
        item[field.dataset.field] = field.dataset.field === 'points'
            ? field.value.split('\n').map((line) => line.trim()).filter((line) => line !== '')
            : field.value;
        if (field.dataset.field === 'title') {
            entry.dataset.name = item.title.trim() || this.strings.untitled;
            this.region('name', entry).textContent = entry.dataset.name;
            this.nameHandles();
        } else if (field.dataset.field === 'type') {
            this.region('type', entry).textContent = field.selectedOptions[0].textContent;
        }
        this.changed();
    }

    /**
     * Add an empty section or activity and start editing it.
     *
     * @param {HTMLElement|null} section Section that gets the activity, null to add a section.
     */
    async add(section) {
        const isFull = section
            ? this.board.querySelectorAll(`[data-card]${NOT_COPY}`).length >= Number(this.root.dataset.maxcards)
            : this.sections().length >= Number(this.root.dataset.maxsections);
        if (isFull) {
            Notification.alert(this.strings.title, this.strings.full);
            return;
        }
        const pending = new Pending('local_privateai/course_plan:add');
        try {
            const key = `new${++this.added}`;
            const type = this.root.querySelector('#lpai-item-type').options[0];
            const {html} = await Templates.renderForPromise(
                section ? 'local_privateai/course_plan_card' : 'local_privateai/course_plan_section',
                {key, name: this.strings.untitled, type: type.textContent, cards: []}
            );
            this.items.set(key, section
                ? {type: type.value, title: '', description: '', points: []}
                : {title: '', summary: ''});
            (section ? this.region('cards', section) : this.board).insertAdjacentHTML('beforeend', html);
            this.nameHandles();
            this.select(key);
            this.root.querySelector('#lpai-item-title').focus();
            this.changed();
        } catch (error) {
            Notification.exception(error);
        }
        pending.resolve();
    }

    /**
     * Remove the chosen section or activity after a question.
     */
    async remove() {
        const entry = this.entry(this.current);
        const isCard = this.isCard(this.current);
        if (!isCard && this.sections().length < 2) {
            Notification.alert(this.strings.title, this.strings.lastsection);
            return;
        }
        try {
            await Notification.deleteCancelPromise(
                this.strings.remove,
                await getString(isCard ? 'builder:removecard' : 'builder:removesection', 'local_privateai', entry.dataset.name)
            );
        } catch {
            return;
        }
        const siblings = isCard ? this.cards(entry.closest('[data-section]')) : this.sections();
        const index = siblings.indexOf(entry);
        const next = siblings[index + 1] ?? siblings[index - 1] ?? entry.closest('[data-section]');
        [entry, ...entry.querySelectorAll('[data-item]')].forEach((node) => this.items.delete(node.dataset.item));
        entry.remove();
        this.select(next.dataset.item);
        next.querySelector('[data-action="lpai-select"]').focus();
        this.changed();
    }

    /**
     * Name the handles and buttons after what they belong to, for people who do not see the board.
     */
    nameHandles() {
        this.board.querySelectorAll('[data-item]').forEach((node) => {
            const handle = node.querySelector('[data-drag-type="move"]');
            const text = this.strings.move.replace('{name}', node.dataset.name);
            handle.title = text;
            handle.setAttribute('aria-label', text);
        });
        this.sections().forEach((node) => {
            node.querySelector('[data-action="lpai-addcard"]')
                .setAttribute('aria-label', this.strings.addcardto.replace('{name}', node.dataset.name));
        });
    }

    /**
     * Something changed: save it in a moment.
     */
    changed() {
        this.failed = false;
        this.pending = this.pending ?? new Pending('local_privateai/course_plan:save');
        this.region('state').textContent = this.strings.saving;
        window.clearTimeout(this.timer);
        this.timer = window.setTimeout(() => this.save(), DELAY);
    }

    /**
     * Send the plan to the server.
     */
    async save() {
        this.timer = null;
        if (this.saving) {
            // The answer to the running request brings the version this one needs.
            this.stale = true;
            return;
        }
        this.saving = true;
        try {
            const answer = await Promise.resolve(Ajax.call([{
                methodname: 'local_privateai_save_course_plan',
                args: {
                    planid: Number(this.root.dataset.planid),
                    version: this.version,
                    name: this.name.value,
                    sections: this.sections().map((section) => ({
                        ...this.items.get(section.dataset.item),
                        cards: this.cards(section).map((card) => this.items.get(card.dataset.item)),
                    })),
                },
            }])[0]);
            this.version = answer.version;
        } catch (error) {
            this.failed = true;
            Notification.exception(error);
        }
        this.saving = false;
        if (this.timer) {
            return;
        }
        if (!this.failed && this.stale) {
            this.stale = false;
            this.save();
            return;
        }
        this.stale = false;
        this.region('state').textContent = this.failed ? this.strings.savefailed : this.strings.saved;
        this.pending?.resolve();
        this.pending = null;
    }

    /**
     * Add the plan to the course, with everything that was typed until now.
     *
     * @param {Event} e Submission of the form.
     */
    async make(e) {
        e.preventDefault();
        const button = e.target.querySelector('button');
        // One click is enough: a big plan takes a while.
        button.disabled = true;
        while (this.pending) {
            await new Promise((resolve) => window.setTimeout(resolve, 100));
        }
        if (this.failed) {
            button.disabled = false;
            return;
        }
        this.region('state').textContent = this.strings.building;
        e.target.submit();
    }

    /**
     * React to the user.
     */
    listen() {
        this.region('make')?.addEventListener('submit', (e) => this.make(e));
        this.root.addEventListener('input', (e) => {
            if (e.target === this.name) {
                this.changed();
            } else if (e.target.matches('[data-field]')) {
                this.change(e.target);
            }
        });
        this.root.addEventListener('click', (e) => {
            const target = e.target.closest('[data-action]');
            switch (target?.dataset.action) {
                case 'lpai-select':
                    this.select(target.closest('[data-item]').dataset.item);
                    break;
                case 'lpai-addcard':
                    this.add(target.closest('[data-section]'));
                    break;
                case 'lpai-addsection':
                    this.add(null);
                    break;
                case 'lpai-remove':
                    this.remove();
                    break;
            }
        });
        window.addEventListener('beforeunload', (e) => {
            if (this.timer || this.saving || this.failed) {
                e.preventDefault();
            }
        });
    }

    /**
     * Make sections and activities sortable. Activities can move to other sections.
     */
    sort() {
        const name = (element) => jQuery.Deferred().resolve(element.attr('data-name'));
        const sections = new SortableList('[data-region="lpai-sections"]', {
            moveHandlerSelector: '[data-handle="section"] [data-drag-type="move"]',
        });
        sections.getElementName = name;
        const cards = new SortableList('[data-region="lpai-cards"]', {
            moveHandlerSelector: '[data-handle="card"] [data-drag-type="move"]',
        });
        cards.getElementName = name;
        cards.getDestinationName = (list, after) => getString(
            after.length ? 'builder:movebelow' : 'builder:movetop',
            'local_privateai',
            {section: list.closest('[data-section]').attr('data-name'), name: after.attr('data-name')}
        );
        jQuery(this.board).on(SortableList.EVENTS.DROP, (e, info) => {
            if (info.positionChanged) {
                this.changed();
            }
        });
    }
}

/**
 * Start.
 */
export const init = async() => {
    const root = document.querySelector('[data-region="lpai-plan"]');
    if (!root) {
        return;
    }
    const pending = new Pending('local_privateai/course_plan:init');
    const names = ['title', 'saving', 'saved', 'savefailed', 'building', 'untitled', 'full', 'lastsection', 'remove'];
    const texts = await getStrings([
        ...names.map((name) => ({key: `builder:${name}`, component: 'local_privateai'})),
        {key: 'builder:move', component: 'local_privateai', param: '{name}'},
        {key: 'builder:addcardto', component: 'local_privateai', param: '{name}'},
    ]);
    new CoursePlan(root, Object.fromEntries([...names, 'move', 'addcardto'].map((name, i) => [name, texts[i]])));
    pending.resolve();
};
