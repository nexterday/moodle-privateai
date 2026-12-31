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
 * What administrators use, the reader for streamed answers, captions of recordings, and what all modules have to keep to.
 *
 * Run from the top folder of the repository: node --test tests/js/*.test.js
 *
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {test} = require('node:test');
const {FOLDERS, Page, ROOT, slowBody, text} = require('./page.js');

/** All events that readEvents() finds in pieces of a stream. */
const read = async(...pieces) => {
    const {body, send, end} = slowBody();
    pieces.forEach((piece) => send(piece));
    end();
    const events = [];
    await new Page().load('local_privateai/sse').readEvents(body, (type, data) => events.push([type, data]));
    return events;
};

test('Events are read whole, however the network cuts them', async() => {
    const bytes = new TextEncoder().encode('event: token\ndata: "Lagemaße 😀"\n\n');
    assert.deepEqual(await read(...[...bytes].map((byte) => new Uint8Array([byte]))), [['token', 'Lagemaße 😀']]);
    assert.deepEqual(await read(':' + ' '.repeat(2048) + '\n\nevent: a\ndata: 1\n\nevent: b\ndata: 2\n\n'), [['a', 1], ['b', 2]]);
    // An event without its end never arrived.
    assert.deepEqual(await read('event: token\ndata: "half'), []);
});

test('A web server that holds text back is noticed', async(t) => {
    const probe = async(pause) => {
        const page = new Page();
        const answer = page.load('local_privateai/sse').arrivesLive();
        await page.settle();
        const {body, event, end} = slowBody();
        page.requests[0].answer(body);
        for (let i = 1; i <= 5; i++) {
            event('probe', i);
            await page.wait(pause);
        }
        end();
        return answer;
    };
    await t.test('all at once', async() => assert.equal(await probe(0), false));
    await t.test('one by one', async() => assert.equal(await probe(300), true));
    await t.test('refused', async() => {
        const page = new Page();
        const answer = page.load('local_privateai/sse').arrivesLive();
        await page.settle();
        page.requests[0].answer(null, false);
        assert.equal(await answer, false);
    });
});

/** Watch the download of a model. */
const download = (...states) => {
    const page = new Page();
    page.answers.local_privateai_model_action = {ok: true, id: 'x', message: ''};
    page.steps = [];
    page.states = states;
    page.answers.local_privateai_model_status = () => {
        const next = page.states.shift();
        return next instanceof Error ? next : {operations: next ? [next] : []};
    };
    page.result = page.load('local_privateai/models').download('qwen2.5:7b', ({percent}) => page.steps.push(percent));
    page.result.catch(() => null);
    return page;
};
const at = (percent, active = true, message = '') => ({id: 'x', active, percent, message});

test('A download of a model is followed to its end', async() => {
    const page = download(at(10), at(60), at(100, false, 'success'));
    await page.wait(5000);
    assert.deepEqual(page.steps, [10, 60]);
    assert.deepEqual(await page.result, {ok: true, message: 'success'});
});

test('One lost request does not end the view of a download that takes an hour', async() => {
    const page = download(at(10), new TypeError('Failed to fetch'), at(60), at(100, false, 'success'));
    await page.wait(8000);
    assert.equal((await page.result).ok, true);
});

test('A site that stays away ends the view of a download with the reason', async() => {
    const page = download(at(10), ...Array(20).fill(new TypeError('Failed to fetch')));
    await page.wait(60000);
    await assert.rejects(page.result, /Failed to fetch/);
});

test('A download that failed or vanished is not reported as done', async() => {
    const failed = download(at(30, false, 'No space left'));
    await failed.wait(100);
    assert.deepEqual(await failed.result, {ok: false, message: 'No space left'});
    const gone = download();
    await gone.wait(100);
    assert.equal((await gone.result).ok, false);
});

test('Captions are offered for recordings of the site only, once per player', async() => {
    const page = new Page(`<video src="https://school.example/pluginfile.php/1/a.mp4"></video>
        <video src="https://elsewhere.example/b.mp4"></video><audio src="https://school.example/pluginfile.php/1/c.mp3"></audio>`);
    page.document.querySelectorAll('video, audio').forEach((media) => {
        media.textTracks = [];
    });
    const {init} = page.load('local_aivideo/captions');
    init(5);
    await page.settle();
    const [call] = page.callsOf('local_aivideo_get_captions');
    assert.deepEqual(call.args.urls, ['https://school.example/pluginfile.php/1/a.mp4', 'https://school.example/pluginfile.php/1/c.mp3']);
    call.resolve([{index: 0, captionsurl: 'https://school.example/a.vtt', transcripturl: 'https://school.example/t', language: 'en',
        label: 'English'}, {index: 1, captionsurl: '', transcripturl: 'https://school.example/t2', language: 'en', label: 'English'}]);
    await page.settle();
    assert.equal(page.document.querySelectorAll('track').length, 1);
    assert.equal(page.document.querySelectorAll('a').length, 2);
    page.document.dispatchEvent(new page.window.Event('filterContentUpdated'));
    await page.settle();
    assert.equal(page.callsOf('local_aivideo_get_captions').length, 1);
});

/** Source of every module: name, plugin and code. */
const modules = Object.entries(FOLDERS).flatMap(([component, folder]) => {
    const place = path.join(ROOT, folder, 'amd/src');
    return fs.readdirSync(place).map((file) => ({name: `${component}/${file}`, component,
        file: path.join(place, file), code: fs.readFileSync(path.join(place, file), 'utf8')}));
});

test('Every text a module names exists', () => {
    let count = 0;
    for (const {name, code} of modules) {
        const own = /^const COMPONENT = '(\w+)';/m.exec(code)?.[1];
        const found = [
            ...code.matchAll(/getString\(\s*'([\w:]+)',\s*(?:'(\w+)'|(COMPONENT))/g),
            ...code.matchAll(/\{key: '([\w:]+)', component: (?:'(\w+)'|(COMPONENT))/g),
        ];
        found.forEach(([, key, component]) => {
            count++;
            assert.doesNotThrow(() => text(key, component ?? own), `${name}: ${key}`);
        });
    }
    assert.ok(count > 30, `Only ${count} texts found, so the search no longer fits the code.`);
});

test('Every template a module names exists', () => {
    let count = 0;
    for (const {name, code} of modules) {
        for (const [, component, file] of code.matchAll(/renderForPromise\(\s*'(\w+)\/([\w/]+)'/g)) {
            if (component in FOLDERS) {
                count++;
                assert.ok(fs.existsSync(path.join(ROOT, FOLDERS[component], 'templates', file + '.mustache')), `${name}: ${file}`);
            }
        }
    }
    assert.ok(count > 10, `Only ${count} templates found, so the search no longer fits the code.`);
});

test('Every web service a module calls exists and may be called from a page', () => {
    const services = Object.values(FOLDERS).map((folder) => path.join(ROOT, folder, 'db/services.php')).filter(fs.existsSync)
        .map((file) => fs.readFileSync(file, 'utf8')).join('\n');
    let count = 0;
    for (const {name, code} of modules) {
        const calls = [...code.matchAll(/(?:methodname: |call\(\s*)'((?:local|mod|block|tiny|aiplacement|assignfeedback)_\w+)'/g)];
        calls.forEach(([, method]) => {
            count++;
            const entry = new RegExp(`'${method}' => \\[([\\s\\S]*?)\\n    \\]`).exec(services)?.[1];
            assert.ok(entry, `${name}: ${method}`);
            assert.match(entry, /'ajax' => true/, `${name}: ${method}`);
        });
    }
    assert.ok(count > 25, `Only ${count} calls found, so the search no longer fits the code.`);
});

test('Every module has its built file', () => {
    modules.forEach(({name, file}) => {
        assert.ok(fs.existsSync(file.replace('/src/', '/build/').replace(/\.js$/, '.min.js')), name);
    });
});
