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
 * Storyboard of a video: sort, change, add and remove scenes with a live preview. Changes are saved by themselves.
 *
 * @module     local_aivideo/storyboard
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

/** @type {String[]} Keys of a scene the server takes. */
const KEYS = ['id', 'scene_type', 'title', 'narration', 'points', 'visual_prompt', 'asset_refs'];

/** Storyboard on the page. */
class Storyboard {
    /**
     * Constructor.
     *
     * @param {HTMLElement} root Storyboard.
     * @param {Object} strings Texts by name.
     */
    constructor(root, strings) {
        this.root = root;
        this.strings = strings;
        this.version = Number(root.dataset.version);
        this.list = this.region('scenes');
        this.title = root.querySelector('#lav-title');
        // A scene keeps its key on the page. Its id is 0 until the server has stored it for the first time.
        this.scenes = new Map(JSON.parse(root.dataset.scenes).map((scene) => [String(scene.id), scene]));
        this.added = 0;
        this.timer = null;
        this.pending = null;
        this.saving = false;
        this.failed = false;
        this.stale = false;
        this.select(this.keys()[0]);
        this.listen();
    }

    /**
     * A part of the page.
     *
     * @param {String} name Name.
     * @param {HTMLElement} node Where to look.
     * @returns {HTMLElement}
     */
    region(name, node = this.root) {
        return node.querySelector(`[data-region="lav-${name}"]`);
    }

    /**
     * Keys of the scenes in the order of the list.
     *
     * @returns {String[]}
     */
    keys() {
        // While a scene is dragged with the mouse, the list also holds a copy of it.
        return [...this.list.querySelectorAll(':scope > [data-scene]:not(.sortable-list-is-dragged)')]
            .map((node) => node.dataset.scene);
    }

    /**
     * Entry of a scene in the list.
     *
     * @param {String} key Scene.
     * @returns {HTMLElement}
     */
    entry(key) {
        return this.list.querySelector(`:scope > [data-scene="${key}"]`);
    }

    /**
     * Show a scene in the preview and the fields.
     *
     * @param {String} key Scene.
     */
    select(key) {
        this.current = key;
        this.list.querySelectorAll('[data-scene]').forEach((node) => {
            const isCurrent = node.dataset.scene === key;
            node.classList.toggle('local-aivideo-current', isCurrent);
            node.querySelector('[data-action="lav-select"]').setAttribute('aria-pressed', isCurrent ? 'true' : 'false');
        });
        const scene = this.scenes.get(key);
        this.root.querySelectorAll('[data-field]').forEach((field) => {
            const value = scene[field.dataset.field];
            field.value = Array.isArray(value) ? value.join('\n') : value;
        });
        this.preview();
    }

    /**
     * Bring the preview and the entry in the list up to date.
     */
    preview() {
        const scene = this.scenes.get(this.current);
        const type = scene.scene_type;
        this.root.querySelectorAll('[data-for]').forEach((node) => {
            node.hidden = !node.dataset.for.split(' ').includes(type);
        });
        this.region('preview-title').textContent = scene.title;
        this.region('preview-narration').textContent = scene.narration || this.strings.silent;
        const visual = this.region('preview-visual');
        visual.hidden = !['diagram', 'clip'].includes(type);
        visual.textContent = scene.visual_prompt || (type === 'clip' ? this.strings.nofilm : this.strings.novisual);
        const points = this.region('preview-points');
        points.hidden = type !== 'slide';
        points.replaceChildren(...scene.points.map((point) => {
            const item = document.createElement('li');
            item.textContent = point;
            return item;
        }));
        const image = this.region('preview-image');
        const option = [...this.root.querySelectorAll('#lav-scene-image option')]
            .find((node) => node.value === scene.asset_refs[0]);
        image.hidden = type !== 'image' || !option;
        if (!image.hidden) {
            const picture = document.createElement('img');
            picture.className = 'local-aivideo-picture';
            picture.src = option.dataset.url;
            picture.alt = option.value;
            image.replaceChildren(picture);
        }
        const entry = this.entry(this.current);
        const name = scene.title.trim() || this.strings.untitled;
        entry.dataset.name = name;
        this.region('name', entry).textContent = name;
        this.region('type', entry).textContent = this.strings[type];
        this.nameHandles();
    }

    /**
     * Take over what was typed or chosen.
     *
     * @param {HTMLElement} field Field.
     */
    change(field) {
        const scene = this.scenes.get(this.current);
        const name = field.dataset.field;
        if (name === 'points') {
            scene.points = field.value.split('\n').map((line) => line.trim()).filter((line) => line !== '');
        } else if (name === 'asset_refs') {
            scene[name] = [field.value];
        } else {
            scene[name] = field.value;
        }
        if (name === 'scene_type' && field.value === 'image' && !scene.asset_refs.length) {
            const images = this.root.querySelector('#lav-scene-image');
            images.selectedIndex = Math.max(0, images.selectedIndex);
            scene[images.dataset.field] = [images.value];
        }
        this.preview();
        this.changed();
    }

    /**
     * Add an empty scene after the chosen one.
     */
    async add() {
        if (this.scenes.size >= Number(this.root.dataset.max)) {
            Notification.alert('', await getString('error:scenes', 'local_aivideo', this.root.dataset.max));
            return;
        }
        const pending = new Pending('local_aivideo/storyboard:add');
        try {
            const key = `new${++this.added}`;
            const {html} = await Templates.renderForPromise('local_aivideo/storyboard_scene', {
                id: key, name: this.strings.untitled, type: this.strings.slide, duration: '',
            });
            this.scenes.set(key, {id: 0, 'scene_type': 'slide', title: '', narration: '', points: [], 'visual_prompt': '',
                'asset_refs': []});
            this.entry(this.current).insertAdjacentHTML('afterend', html);
            this.select(key);
            this.root.querySelector('#lav-scene-title').focus();
            this.changed();
        } finally {
            pending.resolve();
        }
    }

    /**
     * Remove the chosen scene after a question.
     */
    async remove() {
        if (this.scenes.size < 2) {
            Notification.alert('', this.strings.last);
            return;
        }
        try {
            await Notification.deleteCancelPromise(
                this.strings.remove,
                await getString('storyboard:removesure', 'local_aivideo', this.entry(this.current).dataset.name)
            );
        } catch {
            return;
        }
        const keys = this.keys();
        const index = keys.indexOf(this.current);
        this.entry(this.current).remove();
        this.scenes.delete(this.current);
        const next = keys[index + 1] ?? keys[index - 1];
        this.select(next);
        this.entry(next).querySelector('[data-action="lav-select"]').focus();
        this.changed();
    }

    /**
     * Name the handles after their scenes, for people who do not see the list.
     */
    nameHandles() {
        this.list.querySelectorAll('[data-scene]').forEach((node) => {
            const handle = node.querySelector('[data-drag-type="move"]');
            const text = this.strings.move.replace('{name}', node.dataset.name);
            handle.title = text;
            handle.setAttribute('aria-label', text);
        });
    }

    /**
     * Something changed: save it in a moment.
     */
    changed() {
        this.failed = false;
        this.pending = this.pending ?? new Pending('local_aivideo/storyboard:save');
        this.region('state').textContent = this.strings.saving;
        window.clearTimeout(this.timer);
        this.timer = window.setTimeout(() => this.save(), DELAY);
    }

    /**
     * Send all scenes to the server.
     */
    async save() {
        this.timer = null;
        if (this.saving) {
            // The answer to the running request brings the version this one needs.
            this.stale = true;
            return;
        }
        this.saving = true;
        const keys = this.keys();
        try {
            const answer = await Promise.resolve(Ajax.call([{
                methodname: 'local_aivideo_save_storyboard',
                args: {
                    jobid: Number(this.root.dataset.jobid),
                    version: this.version,
                    title: this.title.value,
                    scenes: keys.map((key) => Object.fromEntries(KEYS.map((name) => [name, this.scenes.get(key)[name]]))),
                },
            }])[0]);
            this.version = answer.version;
            this.region('summary').textContent = answer.summary;
            answer.scenes.forEach((scene, i) => {
                // A scene can have been removed in the meantime.
                if (this.scenes.has(keys[i])) {
                    this.scenes.get(keys[i]).id = scene.id;
                    this.region('duration', this.entry(keys[i])).textContent = scene.duration;
                }
            });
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
        this.region('state').textContent = this.failed ? this.strings.failed : this.strings.saved;
        this.pending?.resolve();
        this.pending = null;
    }

    /**
     * Have the video made, with everything that was typed until now.
     *
     * @param {Event} e Submission of the form.
     */
    async make(e) {
        if (!this.pending && !this.failed) {
            return;
        }
        e.preventDefault();
        const button = e.target.querySelector('button');
        button.disabled = true;
        while (this.pending) {
            await new Promise((resolve) => window.setTimeout(resolve, 100));
        }
        button.disabled = false;
        if (!this.failed) {
            e.target.submit();
        }
    }

    /**
     * React to the user.
     */
    listen() {
        this.region('make')?.addEventListener('submit', (e) => this.make(e));
        this.root.addEventListener('input', (e) => {
            if (e.target === this.title) {
                this.changed();
            } else if (e.target.matches('[data-field]:not(select)')) {
                this.change(e.target);
            }
        });
        this.root.addEventListener('change', (e) => {
            if (e.target.matches('select[data-field]')) {
                this.change(e.target);
            }
        });
        this.root.addEventListener('click', (e) => {
            const target = e.target.closest('[data-action]');
            if (target?.dataset.action === 'lav-select') {
                this.select(target.closest('[data-scene]').dataset.scene);
            } else if (target?.dataset.action === 'lav-add') {
                this.add();
            } else if (target?.dataset.action === 'lav-remove') {
                this.remove();
            }
        });
        window.addEventListener('beforeunload', (e) => {
            if (this.timer || this.saving || this.failed) {
                e.preventDefault();
            }
        });
        const sortable = new SortableList(this.list);
        sortable.getElementName = (element) => jQuery.Deferred().resolve(element.attr('data-name'));
        jQuery(this.list).on(SortableList.EVENTS.DROP, '[data-scene]', (e, info) => {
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
    const root = document.querySelector('[data-region="lav-storyboard"]');
    if (!root) {
        return;
    }
    const pending = new Pending('local_aivideo/storyboard:init');
    const names = ['saving', 'saved', 'failed', 'silent', 'novisual', 'nofilm', 'untitled', 'last', 'remove', 'type_slide',
        'type_diagram', 'type_image', 'type_clip'];
    const texts = await getStrings([
        ...names.map((name) => ({key: `storyboard:${name}`, component: 'local_aivideo'})),
        {key: 'storyboard:move', component: 'local_aivideo', param: '{name}'},
    ]);
    const strings = Object.fromEntries([...names, 'move'].map((name, i) => [name.replace('type_', ''), texts[i]]));
    new Storyboard(root, strings);
    pending.resolve();
};
