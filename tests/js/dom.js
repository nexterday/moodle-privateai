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
 * A small document for the JavaScript tests: elements, events, selectors and a parser for simple HTML.
 *
 * It keeps only what the modules of the suite use. How real browsers behave is tested with Behat.
 *
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

'use strict';

const VOID = new Set(['area', 'br', 'col', 'hr', 'img', 'input', 'link', 'meta', 'source']);
const ENTITIES = {amp: '&', lt: '<', gt: '>', quot: '"', nbsp: '\u00a0'};

const decode = (text) => text.replace(/&(#x[0-9a-f]+|#\d+|[a-z]+);/gi, (all, name) => {
    if (name[0] === '#') {
        return String.fromCodePoint(name[1].toLowerCase() === 'x' ? parseInt(name.slice(2), 16) : Number(name.slice(1)));
    }
    return ENTITIES[name] ?? all;
});
const encode = (text) => text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
const camel = (name) => name.replace(/-([a-z])/g, (all, letter) => letter.toUpperCase());
const dashed = (name) => name.replace(/[A-Z]/g, (letter) => '-' + letter.toLowerCase());

/** Something that happens. */
class Event {
    constructor(type, {bubbles = false, cancelable = true, ...rest} = {}) {
        Object.assign(this, {type, bubbles, cancelable, defaultPrevented: false, stopped: false}, rest);
    }

    preventDefault() {
        this.defaultPrevented = this.cancelable;
    }

    stopPropagation() {
        this.stopped = true;
    }
}

/** Anything that can be listened to. */
class Target {
    listeners = {};

    addEventListener(type, listener) {
        (this.listeners[type] ??= []).push(listener);
    }

    removeEventListener(type, listener) {
        this.listeners[type] = (this.listeners[type] ?? []).filter((one) => one !== listener);
    }

    dispatchEvent(event) {
        event.target ??= this;
        for (let node = this; node; node = event.bubbles && !event.stopped ? node.parentNode : null) {
            [...(node.listeners[event.type] ?? [])].forEach((listener) => listener(event));
        }
        return !event.defaultPrevented;
    }
}

/** A node of the tree. */
class Node extends Target {
    parentNode = null;
    childNodes = [];

    get parentElement() {
        return this.parentNode instanceof Element ? this.parentNode : null;
    }

    get nextSibling() {
        const all = this.parentNode?.childNodes ?? [];
        return all[all.indexOf(this) + 1] ?? null;
    }

    get isConnected() {
        let node = this;
        while (node.parentNode) {
            node = node.parentNode;
        }
        return node instanceof Document;
    }

    remove() {
        if (this.parentNode) {
            this.parentNode.childNodes = this.parentNode.childNodes.filter((node) => node !== this);
            this.parentNode = null;
        }
    }

    insertBefore(node, next) {
        const nodes = node instanceof Fragment ? [...node.childNodes] : [node];
        nodes.forEach((one) => {
            one.remove();
            const place = next ? this.childNodes.indexOf(next) : this.childNodes.length;
            this.childNodes.splice(place, 0, one);
            one.parentNode = this;
        });
        return node;
    }

    appendChild(node) {
        return this.insertBefore(node, null);
    }

    append(...nodes) {
        nodes.forEach((node) => this.appendChild(node instanceof Node ? node : new Text(String(node))));
    }

    prepend(...nodes) {
        const first = this.childNodes[0] ?? null;
        nodes.forEach((node) => this.insertBefore(node instanceof Node ? node : new Text(String(node)), first));
    }

    replaceChildren(...nodes) {
        [...this.childNodes].forEach((node) => node.remove());
        this.append(...nodes);
    }

    replaceWith(...nodes) {
        const {parentNode, nextSibling} = this;
        this.remove();
        nodes.forEach((node) => parentNode.insertBefore(node instanceof Node ? node : new Text(String(node)), nextSibling));
    }

    contains(node) {
        for (let one = node; one; one = one.parentNode) {
            if (one === this) {
                return true;
            }
        }
        return false;
    }

    get children() {
        return this.childNodes.filter((node) => node instanceof Element);
    }

    get childElementCount() {
        return this.children.length;
    }

    get lastElementChild() {
        return this.children.at(-1) ?? null;
    }

    get textContent() {
        return this.childNodes.map((node) => node.textContent).join('');
    }

    set textContent(text) {
        this.replaceChildren(...(text === '' || text === null ? [] : [new Text(String(text))]));
    }

    querySelectorAll(selector) {
        const found = [];
        const visit = (node) => node.children.forEach((child) => {
            if (child.matches(selector)) {
                found.push(child);
            }
            visit(child);
        });
        visit(this);
        return found;
    }

    querySelector(selector) {
        return this.querySelectorAll(selector)[0] ?? null;
    }
}

/** Text. */
class Text extends Node {
    constructor(data) {
        super();
        this.data = data;
    }

    get textContent() {
        return this.data;
    }

    get html() {
        return encode(this.data);
    }
}

/** Nodes without a parent. */
class Fragment extends Node {
}

/** Whether an element fits a selector without spaces and commas. */
const fits = (element, selector) => {
    let rest = selector;
    while (rest) {
        const part = /^(?:([a-z][\w-]*)|\*|#([\w-]+)|\.([\w-]+)|\[([\w-]+)(?:="([^"]*)"|=([^\]]*))?\]|:not\(([^()]*)\)|:(checked|disabled))/i
            .exec(rest);
        if (!part) {
            throw new Error('The stand-in for the browser does not know the selector ' + selector);
        }
        const [all, tag, id, name, attribute, quoted, plain, not, state] = part;
        const value = quoted ?? plain;
        const fit = (tag ? element.localName === tag.toLowerCase() : true)
            && (id ? element.id === id : true)
            && (name ? element.classList.contains(name) : true)
            && (attribute ? element.hasAttribute(attribute) && (value === undefined || element.getAttribute(attribute) === value) : true)
            && (not ? !element.matches(not) : true)
            && (state ? element[state] : true);
        if (!fit) {
            return false;
        }
        rest = rest.slice(all.length);
    }
    return true;
};

/** Cut a selector at a character that is not inside of brackets. */
const cut = (selector, at) => {
    const parts = [''];
    let depth = 0;
    for (const letter of selector.trim()) {
        depth += '[('.includes(letter) ? 1 : 0;
        depth -= '])'.includes(letter) ? 1 : 0;
        if (letter === at && !depth) {
            parts.push('');
        } else {
            parts[parts.length - 1] += letter;
        }
    }
    return parts.map((part) => part.trim()).filter(Boolean);
};

/** An element. */
class Element extends Node {
    constructor(tag, document) {
        super();
        this.localName = tag.toLowerCase();
        this.ownerDocument = document;
        this.attributes = {};
        this.style = {};
        this.dataset = new Proxy({}, {
            get: (all, name) => this.attributes['data-' + dashed(String(name))],
            set: (all, name, value) => {
                this.attributes['data-' + dashed(name)] = String(value);
                return true;
            },
            deleteProperty: (all, name) => delete this.attributes['data-' + dashed(name)],
            has: (all, name) => 'data-' + dashed(name) in this.attributes,
            ownKeys: () => Object.keys(this.attributes).filter((name) => name.startsWith('data-')).map((name) => camel(name.slice(5))),
            getOwnPropertyDescriptor: () => ({enumerable: true, configurable: true}),
        });
        const names = () => (this.attributes.class ?? '').split(/\s+/).filter(Boolean);
        const write = (list) => {
            this.attributes.class = [...new Set(list)].join(' ');
        };
        this.classList = {
            contains: (name) => names().includes(name),
            add: (...list) => write([...names(), ...list]),
            remove: (...list) => write(names().filter((name) => !list.includes(name))),
            toggle: (name, on = !names().includes(name)) => write(on ? [...names(), name] : names().filter((one) => one !== name)),
        };
    }

    get tagName() {
        return this.localName.toUpperCase();
    }

    get nodeName() {
        return this.tagName;
    }

    getAttribute(name) {
        return this.attributes[name] ?? null;
    }

    setAttribute(name, value) {
        this.attributes[name] = String(value);
    }

    removeAttribute(name) {
        delete this.attributes[name];
    }

    hasAttribute(name) {
        return name in this.attributes;
    }

    get value() {
        if (this.written !== undefined) {
            return this.written;
        }
        if (this.localName === 'select') {
            const options = this.querySelectorAll('option');
            return (options.find((option) => option.hasAttribute('selected')) ?? options[0])?.getAttribute('value') ?? '';
        }
        return this.localName === 'textarea' ? this.textContent : this.getAttribute('value') ?? '';
    }

    set value(value) {
        this.written = String(value);
    }

    get checked() {
        return this.ticked ?? this.hasAttribute('checked');
    }

    set checked(on) {
        this.ticked = Boolean(on);
    }

    get innerHTML() {
        return this.childNodes.map((node) => node.html).join('');
    }

    set innerHTML(html) {
        this.replaceChildren(parse(html, this.ownerDocument));
    }

    get html() {
        const attributes = Object.entries(this.attributes)
            .map(([name, value]) => ` ${name}="${encode(value).replace(/"/g, '&quot;')}"`).join('');
        return `<${this.localName}${attributes}>` + (VOID.has(this.localName) ? '' : `${this.innerHTML}</${this.localName}>`);
    }

    get outerHTML() {
        return this.html;
    }

    insertAdjacentHTML(place, html) {
        const nodes = parse(html, this.ownerDocument);
        if (place === 'afterend') {
            this.parentNode.insertBefore(nodes, this.nextSibling);
        } else if (place === 'beforeend') {
            this.appendChild(nodes);
        } else {
            throw new Error('Not in the stand-in: ' + place);
        }
    }

    matches(selector) {
        return cut(selector, ',').some((one) => {
            const steps = cut(one, ' ');
            if (!fits(this, steps.pop())) {
                return false;
            }
            for (let node = this.parentElement; steps.length && node; node = node.parentElement) {
                if (fits(node, steps.at(-1))) {
                    steps.pop();
                }
            }
            return !steps.length;
        });
    }

    closest(selector) {
        for (let node = this; node; node = node.parentElement) {
            if (node.matches(selector)) {
                return node;
            }
        }
        return null;
    }

    /** Fields of a form by name. */
    get elements() {
        return new Proxy({}, {get: (all, name) => this.querySelectorAll('input, textarea, select')
            .find((field) => field.getAttribute('name') === name)});
    }

    /** A click of a person: nothing on a button that is switched off, and forms are sent. */
    click() {
        if (this.disabled) {
            return;
        }
        if (this.localName === 'input' && ['checkbox', 'radio'].includes(this.getAttribute('type'))) {
            this.checked = this.getAttribute('type') === 'radio' || !this.checked;
            this.dispatchEvent(new Event('change', {bubbles: true}));
        }
        const goes = this.dispatchEvent(new Event('click', {bubbles: true}));
        if (goes && this.getAttribute('type') === 'submit') {
            this.closest('form')?.requestSubmit();
        }
    }

    requestSubmit() {
        this.dispatchEvent(new Event('submit', {bubbles: true}));
    }

    focus() {
        this.ownerDocument.activeElement = this;
    }

    scrollIntoView() {
        // Nothing to scroll here.
    }
}

['id', 'type', 'href', 'src', 'name', 'lang'].forEach((name) => Object.defineProperty(Element.prototype, name, {
    get() {
        return this.attributes[name] ?? '';
    },
    set(value) {
        this.attributes[name] = String(value);
    },
}));
Object.defineProperty(Element.prototype, 'className', {
    get() {
        return this.attributes.class ?? '';
    },
    set(value) {
        this.attributes.class = String(value);
    },
});
['hidden', 'disabled', 'open'].forEach((name) => Object.defineProperty(Element.prototype, name, {
    get() {
        return name in this.attributes;
    },
    set(on) {
        if (on) {
            this.attributes[name] = '';
        } else {
            delete this.attributes[name];
        }
    },
}));

/** Read simple HTML. Scripts and comments are left out. */
const parse = (html, document) => {
    const top = new Fragment();
    let place = top;
    const pattern = /<!--[\s\S]*?-->|<(script|style)\b[\s\S]*?<\/\1>|<\/([a-z][\w-]*)\s*>|<([a-z][\w-]*)((?:\s+[^\s=>/]+(?:\s*=\s*(?:"[^"]*"|'[^']*'|[^\s>]+))?)*)\s*\/?>|[^<]+|</gi;
    for (const [all, , end, start, attributes] of String(html).matchAll(pattern)) {
        if (start) {
            const element = new Element(start, document);
            for (const [, name, , double, single, plain] of attributes
                .matchAll(/([^\s=>/]+)(\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s>]+)))?/g)) {
                element.attributes[name.toLowerCase()] = decode(double ?? single ?? plain ?? '');
            }
            place.appendChild(element);
            place = VOID.has(element.localName) ? place : element;
        } else if (end) {
            let node = place;
            while (node !== top && node.localName !== end.toLowerCase()) {
                node = node.parentNode;
            }
            place = node === top ? place : node.parentNode;
        } else if (!/^<(!--|script|style)/i.test(all)) {
            place.appendChild(new Text(decode(all)));
        }
    }
    return top;
};

/** The page. */
class Document extends Node {
    constructor(html = '') {
        super();
        this.documentElement = new Element('html', this);
        this.body = new Element('body', this);
        this.documentElement.appendChild(this.body);
        this.appendChild(this.documentElement);
        this.activeElement = this.body;
        this.body.innerHTML = html;
    }

    createElement(tag) {
        return new Element(tag, this);
    }

    createTextNode(text) {
        return new Text(text);
    }

    createDocumentFragment() {
        return new Fragment();
    }

    getElementById(id) {
        return this.querySelectorAll('[id]').find((element) => element.id === id) ?? null;
    }

    createTreeWalker(root) {
        const texts = [];
        const visit = (node) => node.childNodes.forEach((child) => child instanceof Text ? texts.push(child) : visit(child));
        visit(root);
        const walker = {currentNode: root, nextNode: () => {
            const next = texts.shift() ?? null;
            walker.currentNode = next ?? walker.currentNode;
            return next;
        }};
        return walker;
    }
}

module.exports = {Document, Element, Event, Node, Target};
