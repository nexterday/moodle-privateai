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
 * Improve answers: ask a question, try a change, compare both, and use or undo the change.
 *
 * @module     local_privateai/improve
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Pending from 'core/pending';
import Templates from 'core/templates';
import {getString} from 'core/str';

/** @type {Number} Points an answer may lose by chance before it counts as worse. */
const TOLERANCE = 10;

/**
 * The page.
 */
class Improve {
    /**
     * Constructor.
     *
     * @param {HTMLElement} root Page.
     */
    constructor(root) {
        this.root = root;
        this.courseid = Number(root.dataset.courseid);
        this.question = root.querySelector('#lpai-improve-question');
        this.form = this.region('change');
        this.cmid = 0;
        // What was asked last, so that a change is never saved for another question than the one that was tried.
        this.asked = '';
        this.tried = null;
        this.region('ask').addEventListener('submit', (e) => {
            e.preventDefault();
            this.work(() => this.askNow());
        });
        this.form.addEventListener('submit', (e) => {
            e.preventDefault();
            this.work(() => this.tryChange());
        });
        this.form.addEventListener('change', () => this.choose());
        this.form.addEventListener('input', () => this.forget());
        this.question.addEventListener('input', () => {
            this.cmid = 0;
            this.forget();
        });
        root.addEventListener('click', (e) => this.click(e));
    }

    /**
     * Part of the page.
     *
     * @param {String} name Name.
     * @return {HTMLElement}
     */
    region(name) {
        return this.root.querySelector(`[data-region="${name}"]`);
    }

    /**
     * React to a button.
     *
     * @param {Event} e Click.
     */
    click(e) {
        const button = e.target.closest('button[data-action]');
        if (!button) {
            return;
        }
        const actions = {
            choose: () => {
                this.question.value = button.dataset.question;
                this.cmid = Number(button.dataset.cmid);
                return this.askNow();
            },
            tests: () => this.tryTests(),
            apply: () => this.apply(),
            undo: () => this.undo(Number(button.dataset.id)),
        };
        this.work(actions[button.dataset.action]);
    }

    /**
     * Do one thing at a time, and show problems.
     *
     * @param {Function} action What to do.
     */
    async work(action) {
        if (this.busy) {
            return;
        }
        this.busy = true;
        this.root.setAttribute('aria-busy', 'true');
        const pending = new Pending('local_privateai/improve:work');
        const problem = this.region('problem');
        problem.hidden = true;
        try {
            await action();
        } catch (error) {
            this.region('status').textContent = '';
            problem.textContent = error.message;
            problem.hidden = false;
        } finally {
            this.busy = false;
            this.root.removeAttribute('aria-busy');
            pending.resolve();
        }
    }

    /**
     * Say what is going on.
     *
     * @param {String} key Text.
     * @param {Object|String} a Values.
     */
    async say(key, a = null) {
        this.region('status').textContent = await getString(key, 'local_privateai', a);
    }

    /**
     * Ask a question.
     *
     * @param {Object} args Arguments of the service.
     * @return {Promise<Object>}
     */
    request(args) {
        return Ajax.call([{methodname: 'local_privateai_improve_try', args: {courseid: this.courseid, ...args}, timeout: 0}])[0];
    }

    /**
     * Show an answer.
     *
     * @param {String} region Where.
     * @param {Object} result Answer.
     */
    async show(region, result) {
        const {html, js} = await Templates.renderForPromise('local_privateai/improve_result', {...result,
            hassources: result.sources.length > 0, hasevidence: result.evidence.length > 0});
        await Templates.replaceNodeContents(this.region(region), html, js);
    }

    /**
     * Ask the question as it is now.
     */
    async askNow() {
        this.asked = this.question.value.trim();
        this.forget();
        await this.say('improve:asking');
        const result = await this.request({question: this.asked, cmid: this.cmid, explain: true});
        await this.show('now', result);
        this.region('then').textContent = await getString('improve:nothing', 'local_privateai');
        this.region('advice').textContent = result.cause ? await getString('improve:cause_' + result.cause, 'local_privateai') : '';
        const field = this.form.querySelector('[data-value="answer"]');
        if (field) {
            field.value = result.evidence.join('\n');
        }
        this.region('workplace').hidden = false;
        await this.say('improve:asked');
    }

    /**
     * The change that is chosen.
     *
     * @return {Object} Keys: kind and value.
     */
    change() {
        const kind = this.form.querySelector('[name="kind"]:checked').value;
        return {kind, value: this.form.querySelector(`[data-value="${kind}"]`).value};
    }

    /**
     * Show the fields of the chosen change.
     */
    choose() {
        const chosen = this.form.querySelector('[name="kind"]:checked');
        if (!chosen) {
            return;
        }
        this.form.querySelectorAll('[data-for]').forEach((part) => {
            part.hidden = part.dataset.for !== chosen.value;
        });
        this.region('buttons').hidden = false;
        this.forget();
    }

    /**
     * Something is different now, so the change must be tried again before it can be used.
     */
    forget() {
        this.tried = null;
        this.root.querySelector('[data-action="apply"]').hidden = true;
        this.region('comparison').textContent = '';
    }

    /**
     * Ask the question with the change.
     */
    async tryChange() {
        const change = this.change();
        this.forget();
        await this.say('improve:asking');
        await this.show('then', await this.request({question: this.asked, cmid: this.cmid, ...change}));
        // A model is chosen for the whole site, on another page.
        if (change.kind !== 'model') {
            this.tried = {question: this.asked, ...change};
            this.root.querySelector('[data-action="apply"]').hidden = false;
        }
        await this.say('improve:tried');
    }

    /**
     * Ask the test questions of the course before and after the change.
     */
    async tryTests() {
        const tests = [...this.region('tests').children];
        const change = this.change();
        const rows = [];
        // One after the other, because a small server cannot do more at once.
        for (const [i, test] of tests.entries()) {
            const args = {question: test.textContent, cmid: Number(test.dataset.cmid)};
            await this.say('improve:testing', {done: i + 1, total: tests.length});
            const before = await this.request(args);
            const after = await this.request({...args, ...change});
            const score = (result) => Math.round((result.grounded + result.citations) / 2);
            rows.push({question: args.question, before: score(before), after: score(after), answerhtml: after.answerhtml,
                worse: score(after) < score(before) - TOLERANCE});
        }
        const worse = rows.filter((row) => row.worse).length;
        const {html, js} = await Templates.renderForPromise('local_privateai/improve_tests', {rows, worse});
        await Templates.replaceNodeContents(this.region('comparison'), html, js);
        await this.say(worse ? 'improve:testsworse' : 'improve:testsfine', worse);
    }

    /**
     * Save or undo a change, and show the list again.
     *
     * @param {Object} args Arguments of the service.
     * @param {String} text What to say.
     */
    async save(args, text) {
        const all = {courseid: this.courseid, ...args};
        const result = await Ajax.call([{methodname: 'local_privateai_improve_change', args: all}])[0];
        const {html, js} = await Templates.renderForPromise('local_privateai/improve_changes', JSON.parse(result.changes));
        await Templates.replaceNodeContents(this.region('changes'), html, js);
        await this.say(text);
    }

    /**
     * Use the change that was tried.
     */
    async apply() {
        const tried = this.tried;
        await this.save(tried, 'improve:applied_' + tried.kind);
        this.root.querySelector('[data-action="apply"]').hidden = true;
        this.tried = null;
    }

    /**
     * Undo a change.
     *
     * @param {Number} id Change.
     */
    async undo(id) {
        await this.save({undo: id}, 'improve:undone');
    }
}

/**
 * Start.
 */
export const init = () => {
    const root = document.querySelector('[data-region="lpai-improve"]');
    if (root) {
        new Improve(root);
    }
};
