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
 * Loads the browser modules of the suite in Node, with small stand-ins for Moodle.
 *
 * Templates and English texts are the real ones of the plugins, so a wrong name of a template or a text fails a test.
 *
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

'use strict';

const fs = require('node:fs');
const path = require('node:path');
const {Document, Event, Target} = require('./dom.js');

const ROOT = path.join(__dirname, '..', '..');

/** Folders of the plugins that have JavaScript or templates used by it. */
const FOLDERS = {
    aiplacement_privateai: 'ai/placement/privateai',
    assignfeedback_privateai: 'mod/assign/feedback/privateai',
    block_privateai: 'blocks/privateai',
    filter_privateai: 'filter/privateai',
    local_aivideo: 'local/aivideo',
    local_paperexams: 'local/paperexams',
    local_privateai: 'local/privateai',
    mod_aisimulator: 'mod/aisimulator',
    tiny_aivideo: 'lib/editor/tiny/plugins/aivideo',
    tiny_privateai: 'lib/editor/tiny/plugins/privateai',
};

const escape = (text) => String(text).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

const texts = {};

/**
 * Text of a plugin. Texts of Moodle itself are shown as their name.
 *
 * @param {String} key Name.
 * @param {String} component Plugin.
 * @param {*} param Value or values to fill in.
 * @returns {String}
 */
const text = (key, component, param = null) => {
    if (!(component in FOLDERS)) {
        return `[${key}]`;
    }
    if (!texts[component]) {
        const name = component.replace(/^mod_/, '');
        const file = path.join(ROOT, FOLDERS[component], 'lang/en', name + '.php');
        texts[component] = new Map([...fs.readFileSync(file, 'utf8')
            .matchAll(/^\$string\['([^']+)'\]\s*=\s*'((?:[^'\\]|\\.)*)';/gm)]
            .map(([, id, value]) => [id, value.replace(/\\(['\\])/g, '$1')]));
    }
    if (!texts[component].has(key)) {
        throw new Error(`The text "${key}" is missing in ${component}.`);
    }
    return texts[component].get(key).replace(/\{\$a(?:->(\w+))?\}/g, (all, name) => String(name ? param?.[name] : param));
};

/** Value of a name in a list of nested contexts, as in Mustache. */
const lookup = (name, stack) => {
    if (name === '.') {
        return stack.at(-1);
    }
    const [first, ...rest] = name.split('.');
    const owner = [...stack].reverse().find((one) => one !== null && typeof one === 'object' && first in one);
    return rest.reduce((value, key) => value?.[key], owner?.[first]);
};

/**
 * Fill in a template of a plugin.
 *
 * @param {String} name Template.
 * @param {Object} context Values.
 * @returns {String}
 */
const renderTemplate = (name, context) => {
    const read = (template) => {
        const [component, ...file] = template.split('/');
        if (!(component in FOLDERS)) {
            return `<div data-template="${template}"></div>`;
        }
        return fs.readFileSync(path.join(ROOT, FOLDERS[component], 'templates', file.join('/') + '.mustache'), 'utf8');
    };
    const fill = (source, stack) => {
        let out = '';
        let rest = source;
        for (;;) {
            const tag = /\{\{\{\s*([\w.]+)\s*\}\}\}|\{\{\s*([!#^>]?)\s*([\s\S]*?)\s*\}\}/.exec(rest);
            if (!tag) {
                return out + rest;
            }
            out += rest.slice(0, tag.index);
            rest = rest.slice(tag.index + tag[0].length);
            const [, raw, kind, key] = tag;
            if (raw) {
                out += lookup(raw, stack) ?? '';
            } else if (kind === '') {
                out += escape(lookup(key, stack) ?? '');
            } else if (kind === '>') {
                out += fill(read(key), stack);
            } else if (kind !== '!') {
                let depth = 1;
                let inner = '';
                for (const part of rest.matchAll(/\{\{\s*([#^/])\s*([\w.]+)\s*\}\}/g)) {
                    depth += part[2] !== key ? 0 : part[1] === '/' ? -1 : 1;
                    if (!depth) {
                        inner = rest.slice(0, part.index);
                        rest = rest.slice(part.index + part[0].length);
                        break;
                    }
                }
                if (key === 'str') {
                    const [id, component = 'core', ...param] = inner.split(',').map((one) => one.trim());
                    out += text(id, component, fill(param.join(','), stack));
                } else if (key !== 'pix' && key !== 'js') {
                    const value = key === 'uniqid' ? 'u1' : lookup(key, stack);
                    const list = Array.isArray(value) ? value : value ? [value] : [];
                    if (kind === '^') {
                        out += list.length ? '' : fill(inner, stack);
                    } else {
                        out += list.map((one) => fill(inner, [...stack, one])).join('');
                    }
                }
            }
        }
    };
    return fill(read(name), [{uniqid: 'u1', ...context}]);
};

/** Turn the import and export lines of a module into calls. */
const transform = (source) => {
    const names = [];
    const code = source
        .replace(/^import\s+([\s\S]*?)\s+from\s+'([^']+)';/gm, (all, what, name) => {
            const module = `$load('${name}')`;
            const [, main, everything, some] = /^(?:(\w+)\s*,?\s*)?(?:\*\s+as\s+(\w+))?(\{[\s\S]*\})?$/.exec(what);
            return (main ? `const ${main} = ${module}.default;` : '')
                + (everything ? `const ${everything} = ${module};` : '')
                + (some ? `const ${some.replace(/(\w+)\s+as\s+(\w+)/g, '$1: $2')} = ${module};` : '');
        })
        .replace(/^export\s+default\s+/gm, 'exports.default = ')
        .replace(/^export\s+((?:async\s+)?(?:const|let|function|class))\s+(\w+)/gm, (all, kind, name) => {
            names.push(name);
            return `${kind} ${name}`;
        })
        .replace(/^export\s+\{([^}]*)\};/gm, (all, list) => {
            names.push(...list.split(',').map((name) => name.trim()).filter(Boolean));
            return '';
        });
    return `'use strict';\n${code}\nObject.assign(exports, {${names.join(', ')}});`;
};

/** A browser window with one page of Moodle. */
class Page {
    /**
     * Constructor.
     *
     * @param {String} html Content of the page.
     */
    constructor(html = '') {
        this.document = new Document(html);
        /** @type {Object[]} Calls of web services: name, args, and resolve and reject to answer them. */
        this.calls = [];
        /** @type {Object} Answers of web services by name: a value, an error or a function of the arguments. */
        this.answers = {local_privateai_waiting: {many: false}};
        /** @type {Object[]} Requests with fetch: url, options, and answer or fail. */
        this.requests = [];
        /** @type {String[]} Work in progress that Behat would wait for. */
        this.pending = [];
        /** @type {Error[]} Errors shown in a dialogue of Moodle. */
        this.dialogues = [];
        /** @type {Object[]} Windows of Moodle that were opened. */
        this.windows = [];
        /** @type {Boolean} Whether the person accepted the rules for AI of Moodle. */
        this.policy = true;
        /** @type {String[]} Short messages. */
        this.toasts = [];
        /** @type {Boolean} Whether texts and templates can be fetched. */
        this.online = true;
        /** @type {Number} Milliseconds since the page was opened. */
        this.now = 0;
        this.timers = [];
        this.loaded = {};
        this.stubs = this.moodle();
        this.window = this.browser();
    }

    /**
     * Wait until everything that can go on has gone on.
     */
    async settle() {
        for (let i = 0; i < 25; i++) {
            await new Promise((resolve) => {
                setImmediate(resolve);
            });
        }
    }

    /**
     * Let time pass.
     *
     * @param {Number} ms Milliseconds.
     */
    async wait(ms) {
        await this.settle();
        const end = this.now + ms;
        for (;;) {
            const next = this.timers.filter((timer) => timer.at <= end).sort((a, b) => a.at - b.at)[0];
            if (!next) {
                break;
            }
            this.timers = this.timers.filter((timer) => timer !== next);
            this.now = Math.max(this.now, next.at);
            next.run();
            await this.settle();
        }
        this.now = end;
        await this.settle();
    }

    /** The first element that fits a selector. */
    $(selector) {
        return this.document.querySelector(selector);
    }

    /** The calls of one web service. */
    callsOf(name) {
        return this.calls.filter((call) => call.name === name);
    }

    /** Press a key in a field. */
    press(field, key, more = {}) {
        field.dispatchEvent(new Event('keydown', {bubbles: true, key, shiftKey: false, isComposing: false, ...more}));
    }

    /** A window of Moodle with two buttons. Its save() and close() are what a person does. */
    openWindow(options) {
        const root = this.document.createElement('div');
        root.innerHTML = options.body;
        this.document.body.appendChild(root);
        const listeners = {};
        const tell = (type) => (listeners[type] ?? []).forEach((listener) => listener());
        const modal = {
            options,
            getRoot: () => ({0: root, on: (type, listener) => (listeners[type] ??= []).push(listener)}),
            close: () => {
                root.remove();
                tell('hidden');
            },
            save: () => {
                tell('save');
                modal.close();
            },
        };
        this.windows.push(modal);
        return modal;
    }

    /** Stand-ins for the modules of Moodle. */
    moodle() {
        const fetched = async(make) => {
            if (!this.online) {
                throw new TypeError('Failed to fetch');
            }
            return make();
        };
        const call = (list) => list.map(({methodname, args}) => new Promise((resolve, reject) => {
            const one = {name: methodname, args, resolve, reject};
            this.calls.push(one);
            if (methodname in this.answers) {
                const answer = this.answers[methodname];
                const value = typeof answer === 'function' ? answer(args) : answer;
                if (value instanceof Error) {
                    reject(value);
                } else {
                    resolve(value);
                }
            }
        }));
        const page = this;
        const contents = (element, html) => {
            element.innerHTML = html;
        };
        const getString = (key, component, param) => fetched(() => text(key, component, param));
        const notification = {
            exception: (error) => this.dialogues.push(error),
            saveCancelPromise: async() => null,
        };
        return {
            'core/ajax': {call, default: {call}},
            'core/config': {default: {wwwroot: 'https://school.example/moodle', sesskey: 'abc123'}},
            'core/fragment': {default: {loadFragment: (component, name, contextid, args) => call([{
                methodname: `fragment:${component}/${name}`, args: {contextid, ...args}}])[0]}},
            'core/modal': {default: {create: async(options) => this.windows.push(options)}},
            'core/modal_events': {default: {save: 'save', hidden: 'hidden'}},
            'core/modal_save_cancel': {default: {create: async(options) => this.openWindow(options)}},
            'core/notification': {...notification, default: notification},
            'core/pending': {default: class {
                constructor(name) {
                    this.name = name;
                    page.pending.push(name);
                }

                resolve() {
                    page.pending = page.pending.filter((name) => name !== this.name);
                }
            }},
            'core/str': {
                getString,
                getStrings: (list) => fetched(() => list.map(({key, component, param}) => text(key, component, param))),
            },
            'core/templates': {default: {
                renderForPromise: (name, context) => fetched(() => ({html: renderTemplate(name, context), js: ''})),
                replaceNodeContents: async(element, html) => contents(element, html),
                appendNodeContents: async(element, html) => element.insertAdjacentHTML('beforeend', html),
            }},
            'editor_tiny/options': {
                getContextId: (editor) => editor.contextid,
                getPluginOptionName: (component, name) => `${component}:${name}`,
            },
            'core_filters/events': {eventTypes: {filterContentUpdated: 'filterContentUpdated'}},
            'core_ai/policy': {default: {
                getPolicyStatus: async() => this.policy,
                acceptPolicy: async() => {
                    this.policy = true;
                },
            }},
            'core/toast': {add: async(message) => this.toasts.push(message)},
            'core_user/repository': {setUserPreference: async() => null},
        };
    }

    /** Stand-ins for the parts of a browser. */
    browser() {
        const window = new Target();
        const later = (run, ms = 0) => {
            const timer = {run, at: this.now + ms};
            this.timers.push(timer);
            return timer;
        };
        const clear = (timer) => {
            this.timers = this.timers.filter((one) => one !== timer);
        };
        const stored = new Map();
        return Object.assign(window, {
            document: this.document,
            setTimeout: later,
            clearTimeout: clear,
            crypto: globalThis.crypto,
            console,
            location: {href: 'https://school.example/moodle/', reloads: 0, reload() {
                this.reloads++;
            }},
            sessionStorage: {getItem: (key) => stored.get(key) ?? null, setItem: (key, value) => stored.set(key, String(value))},
            navigator: {},
            performance: {now: () => this.now},
            fetch: (url, options = {}) => new Promise((resolve, reject) => {
                options.signal?.addEventListener('abort', () => reject(new DOMException('Aborted', 'AbortError')));
                this.requests.push({url, options, answer: (body, ok = true) => resolve({ok, body}), fail: reject});
            }),
            Event,
            FormData: class {
                values = {};

                append(name, value) {
                    this.values[name] = value;
                }
            },
            Audio: class {
                pause() {
                    this.playing = false;
                }

                async play() {
                    this.playing = true;
                }
            },
            NodeFilter: {SHOW_TEXT: 4},
        });
    }

    /**
     * Load a module and everything it needs.
     *
     * @param {String} name Name, such as local_privateai/chat.
     * @returns {Object} What it exports.
     */
    load(name) {
        if (name in this.stubs) {
            return this.stubs[name];
        }
        if (!this.loaded[name]) {
            const [component, ...file] = name.split('/');
            if (!(component in FOLDERS)) {
                throw new Error(`There is no stand-in for ${name}.`);
            }
            const place = path.join(ROOT, FOLDERS[component], 'amd/src', file.join('/') + '.js');
            const names = ['window', 'document', 'fetch', 'FormData', 'Audio', 'Event', 'NodeFilter', 'navigator', 'performance',
                'setTimeout', 'clearTimeout', 'MediaRecorder', 'FileReader'];
            const exports = {};
            this.loaded[name] = exports;
            const run = new Function('$load', 'exports', ...names, `${transform(fs.readFileSync(place, 'utf8'))}\n//# sourceURL=${name}`);
            run((other) => this.load(other), exports, ...names.map((one) => one === 'window' ? this.window : this.window[one]));
            if (Object.keys(exports).join() === 'default') {
                // Moodle hands out a module with only a default as that default, so its keys can be imported by name.
                Object.assign(exports, exports.default);
            }
        }
        return this.loaded[name];
    }
}

/**
 * The body of an answer that arrives piece by piece.
 *
 * @returns {Object} body for fetch, and send, end and fail to go on.
 */
const slowBody = () => {
    const pieces = [];
    let wake = () => null;
    const give = (piece) => {
        pieces.push(piece);
        wake();
    };
    return {
        send: (data) => give({value: typeof data === 'string' ? new TextEncoder().encode(data) : data, done: false}),
        event: (type, data) => give({value: new TextEncoder().encode(`event: ${type}\ndata: ${JSON.stringify(data)}\n\n`), done: false}),
        end: () => give({done: true}),
        fail: () => give(new TypeError('network error')),
        body: {getReader: () => ({read: async() => {
            while (!pieces.length) {
                await new Promise((resolve) => {
                    wake = resolve;
                });
            }
            const piece = pieces.shift();
            if (piece instanceof Error) {
                throw piece;
            }
            return piece;
        }})},
    };
};

/** An error of a web service of Moodle. */
const moodleError = (errorcode, message) => Object.assign(new Error(message), {errorcode});

module.exports = {FOLDERS, Page, ROOT, moodleError, renderTemplate, slowBody, text};
