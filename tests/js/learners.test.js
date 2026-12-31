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
 * What learners use besides the chat: speaking partners, study buttons, widgets in a text, sources and questions to a teacher.
 *
 * Run from the top folder of the repository: node --test tests/js/*.test.js
 *
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

'use strict';

const assert = require('node:assert/strict');
const {test} = require('node:test');
const {Page, renderTemplate, text} = require('./page.js');

const PARTNERS = [
    {
        name: 'simulation', module: 'mod_aisimulator/attempt', template: 'mod_aisimulator/attempt', region: 'asim',
        send: 'mod_aisimulator_send_turn', speak: 'mod_aisimulator_speak_turn', refused: ['attempt:microphonerefused', 'mod_aisimulator'],
        over: ['attempt:over', 'mod_aisimulator'],
    },
    {
        name: 'speaking exercise', module: 'local_aivideo/dialogue', template: 'local_aivideo/dialogue', region: 'lav',
        send: 'local_aivideo_send_turn', speak: 'local_aivideo_speak_turn', refused: ['dialogue:microphonerefused', 'local_aivideo'],
        over: ['dialogue:over', 'local_aivideo'],
    },
];

/** Open a conversation in which the partner has said one sentence. */
const talk = async(partner, context = {}, prepare = () => null) => {
    const first = {id: 1, speaker: 'partner', text: 'Good morning.', islearner: false};
    const page = new Page(renderTemplate(partner.template, {id: 7, left: 3, cantalk: true, canlisten: false, canrecord: true, isopen: true,
        maxseconds: 60, maxtext: 2000, lang: 'en', turns: [first], role: 'Nurse', ...context}));
    prepare(page);
    await page.load(partner.module).init();
    await page.settle();
    page.field = page.$('textarea');
    page.answer = (texts, left) => ({left, turns: texts.map((one, i) => ({id: 10 + i, speaker: i ? 'partner' : 'learner', text: one,
        sources: []}))});
    page.region = (name) => page.$(`[data-region="${partner.region}-${name}"]`);
    page.said = () => page.document.querySelectorAll(`[data-region="${partner.region}-turn"]`).length;
    return page;
};

/** A microphone that records at once. */
const microphone = (page, allowed = true) => {
    page.tracks = [];
    page.window.navigator.mediaDevices = {getUserMedia: async() => {
        if (!allowed) {
            throw new Error('NotAllowedError');
        }
        const track = {stopped: false, stop: () => {
            track.stopped = true;
        }};
        page.tracks.push(track);
        return {getTracks: () => [track]};
    }};
    page.window.MediaRecorder = class {
        static isTypeSupported(format) {
            return format === 'audio/mp4';
        }

        listeners = {};

        constructor(stream, {mimeType}) {
            this.mimeType = mimeType;
        }

        addEventListener(type, listener) {
            this.listeners[type] = listener;
        }

        start() {
            this.state = 'recording';
        }

        stop() {
            this.state = 'inactive';
            this.listeners.dataavailable({data: 'sound'});
            this.listeners.stop();
        }
    };
    page.window.FileReader = class {
        addEventListener(type, listener) {
            this[type] = listener;
        }

        readAsDataURL() {
            this.result = 'data:audio/mp4;base64,U09VTkQ=';
            this.load();
        }
    };
};

for (const partner of PARTNERS) {
    test(`In a ${partner.name}, a sentence is sent once and the answer appears`, async() => {
        const page = await talk(partner);
        page.field.value = 'Hello, how are you?';
        page.press(page.field, 'Enter');
        page.press(page.field, 'Enter');
        page.$('[type="submit"]').click();
        await page.settle();
        assert.equal(page.callsOf(partner.send).length, 1);
        page.callsOf(partner.send)[0].resolve(page.answer(['Hello, how are you?', 'My chest <b>hurts</b>.'], 2));
        await page.settle();
        assert.equal(page.said(), 3);
        // Words of a model are text, never HTML.
        assert.match(page.region('turns').textContent, /My chest <b>hurts<\/b>\./);
        assert.equal(page.field.value, '');
        assert.match(page.region('status').textContent, /2/);
        assert.deepEqual(page.pending, []);
    });

    test(`In a ${partner.name}, words typed while the partner thinks are kept`, async() => {
        const page = await talk(partner);
        page.field.value = 'First sentence';
        page.press(page.field, 'Enter');
        await page.settle();
        page.field.value = 'Already the second';
        page.callsOf(partner.send)[0].resolve(page.answer(['First sentence', 'Go on.'], 2));
        await page.settle();
        assert.equal(page.field.value, 'Already the second');
    });

    test(`In a ${partner.name}, a sentence that could not be sent stays in the field`, async() => {
        const page = await talk(partner);
        page.answers[partner.send] = new Error('The AI server does not answer.');
        page.field.value = 'Do you smoke?';
        page.press(page.field, 'Enter');
        await page.settle();
        assert.equal(page.region('error').textContent, 'The AI server does not answer.');
        assert.equal(page.region('error').hidden, false);
        assert.equal(page.field.value, 'Do you smoke?');
        assert.equal(page.said(), 1);
        // The next try takes the message away.
        page.answers[partner.send] = page.answer(['Do you smoke?', 'No.'], 2);
        page.press(page.field, 'Enter');
        await page.settle();
        assert.equal(page.region('error').hidden, true);
        assert.equal(page.said(), 3);
    });

    test(`In a ${partner.name}, a sentence stays in the field after signing out in another tab`, async() => {
        const page = await talk(partner);
        page.answers.local_privateai_waiting = Object.assign(new Error('You are not logged in'), {errorcode: 'servicerequireslogin'});
        page.field.value = 'Do you smoke?';
        page.press(page.field, 'Enter');
        await page.settle();
        assert.equal(page.callsOf(partner.send).length, 0);
        assert.equal(page.region('error').textContent, text('error:signedouttext', 'local_privateai'));
        assert.equal(page.field.value, 'Do you smoke?');
    });

    test(`In a ${partner.name}, the last turn ends it`, async() => {
        const page = await talk(partner, {left: 1});
        page.answers[partner.send] = page.answer(['Goodbye', 'Bye'], 0);
        page.field.value = 'Goodbye';
        page.press(page.field, 'Enter');
        await page.settle();
        assert.equal(page.region('status').textContent, text(...partner.over));
        assert.equal(page.region('controls').hidden, true);
    });

    test(`In a ${partner.name}, the partner begins when nothing was said, and only then`, async() => {
        assert.equal((await talk(partner, {turns: []})).callsOf(partner.send).length, 1);
        assert.equal((await talk(partner)).callsOf(partner.send).length, 0);
    });

    test(`In a ${partner.name}, a refused microphone is explained and typing still works`, async() => {
        const page = await talk(partner, {}, (one) => microphone(one, false));
        page.$('[data-action="record"]').click();
        await page.settle();
        assert.equal(page.region('error').textContent, text(...partner.refused));
        page.field.value = 'Then I type';
        page.press(page.field, 'Enter');
        await page.settle();
        assert.equal(page.callsOf(partner.send).length, 1);
    });

    test(`In a ${partner.name}, a recording is sent, thrown away, or ends by itself, and the microphone goes off`, async() => {
        const page = await talk(partner, {}, microphone);
        const record = page.$('[data-action="record"]');
        record.click();
        await page.settle();
        page.$('[data-action="discard"]').click();
        await page.settle();
        assert.equal(page.callsOf(partner.send).length, 0);
        assert.ok(page.tracks[0].stopped);
        record.click();
        await page.settle();
        record.click();
        await page.settle();
        assert.equal(page.callsOf(partner.send)[0].args.audio, 'U09VTkQ=');
        page.callsOf(partner.send)[0].resolve(page.answer(['Hello', 'Hello'], 2));
        await page.settle();
        record.click();
        await page.wait(61000);
        assert.equal(page.callsOf(partner.send).length, 2);
        assert.ok(page.tracks.every((track) => track.stopped));
    });

    test(`In a ${partner.name}, leaving the page while speaking sends nothing`, async() => {
        const page = await talk(partner, {}, microphone);
        page.$('[data-action="record"]').click();
        await page.settle();
        page.window.dispatchEvent(new page.window.Event('pagehide'));
        await page.settle();
        assert.equal(page.callsOf(partner.send).length, 0);
        assert.ok(page.tracks[0].stopped);
    });

    test(`In a ${partner.name}, a missing voice does not hide the words`, async() => {
        const page = await talk(partner, {canlisten: true});
        page.answers[partner.send] = page.answer(['Hello', 'Good day'], 2);
        page.answers[partner.speak] = new Error('No voice');
        page.field.value = 'Hello';
        page.press(page.field, 'Enter');
        await page.settle();
        assert.equal(page.said(), 3);
        assert.equal(page.region('error').hidden, true);
        // Asked for on purpose, the reason is shown.
        page.document.querySelectorAll('[data-action="listen"]').at(-1).click();
        await page.settle();
        assert.equal(page.region('error').textContent, 'No voice');
    });
}

test('Ending a speaking exercise loads the page with the feedback, but not after a failure', async() => {
    const page = await talk(PARTNERS[1], {hasspoken: true});
    page.answers.local_aivideo_finish_dialogue = new Error('Try again');
    page.$('[data-action="finish"]').click();
    await page.settle();
    assert.equal(page.window.location.reloads, 0);
    page.answers.local_aivideo_finish_dialogue = null;
    page.$('[data-action="finish"]').click();
    await page.settle();
    assert.equal(page.window.location.reloads, 1);
});

test('Enter makes a paragraph in a logbook', async() => {
    const page = await talk(PARTNERS[0], {islogbook: true});
    page.field.value = 'Today I learned';
    page.press(page.field, 'Enter');
    await page.settle();
    assert.equal(page.callsOf('mod_aisimulator_send_turn').length, 0);
});

/** The study buttons above an activity. */
const bar = (context = {}) => {
    const page = new Page(renderTemplate('aiplacement_privateai/bar', {uniqid: 'bar', contextid: 20, userid: 4,
        tools: [{tool: 'summary', name: 'Summary'}, {tool: 'flashcards', name: 'Flashcards'}], ...context}));
    page.load('aiplacement_privateai/bar').init('bar');
    page.region = (name) => page.$(`[data-region="${name}"]`);
    page.tool = (name) => page.$(`[data-tool="${name}"]`);
    return page;
};

test('Two study buttons in a row: the late answer of the first does not replace the second', async() => {
    const page = bar();
    page.tool('summary').click();
    await page.settle();
    page.tool('flashcards').click();
    await page.settle();
    const [first, second] = page.callsOf('aiplacement_privateai_study');
    second.resolve({html: '<p>Cards</p>'});
    await page.settle();
    first.resolve({html: '<p>Summary</p>'});
    await page.settle();
    assert.equal(page.region('content').textContent, 'Cards');
    assert.equal(page.tool('flashcards').getAttribute('aria-expanded'), 'true');
    assert.equal(page.tool('summary').getAttribute('aria-expanded'), 'false');
});

test('A result that arrives after closing does not open the panel again', async() => {
    const page = bar();
    page.tool('summary').click();
    await page.settle();
    page.$('[data-action="close"]').click();
    page.callsOf('aiplacement_privateai_study')[0].resolve({html: '<p>Late</p>'});
    await page.settle();
    assert.equal(page.region('panel').hidden, true);
    assert.equal(page.region('content').textContent, '');
    assert.ok(page.document.activeElement === page.tool('summary'));
});

test('Without the policy of Moodle nothing is sent', async() => {
    const page = bar();
    page.policy = false;
    page.stubs['core/templates'].default.renderForPromise = async() => ({js: '',
        html: '<button data-action="accept">Accept</button><button data-action="decline">Decline</button>'});
    page.tool('summary').click();
    await page.settle();
    page.$('[data-action="decline"]').click();
    await page.settle();
    assert.equal(page.calls.length, 0);
    assert.equal(page.region('panel').hidden, true);
    page.tool('summary').click();
    await page.settle();
    page.$('[data-action="accept"]').click();
    await page.settle();
    assert.equal(page.callsOf('aiplacement_privateai_study').length, 1);
});

test('A study button that fails says why, and the next try works', async() => {
    const page = bar();
    page.answers.aiplacement_privateai_study = new Error('AI rests during the exam.');
    page.tool('summary').click();
    await page.settle();
    assert.equal(page.region('status').textContent, 'AI rests during the exam.');
    page.answers.aiplacement_privateai_study = {html: '<p>Short</p>'};
    page.tool('summary').click();
    await page.settle();
    assert.equal(page.region('content').textContent, 'Short');
    assert.equal(page.region('note').hidden, false);
});

/** A checkpoint or a question field in the text of an activity. */
const widget = async(online = true) => {
    const page = new Page(renderTemplate('filter_privateai/widget', {courseid: 5, cmid: 9, mode: 'checkpoint', prompt: 'Why?',
        checkpoint: true, label: 'Check'}));
    page.online = online;
    page.load('filter_privateai/widget').init();
    page.$('textarea').value = 'Because of outliers';
    page.$('[type="submit"]').click();
    await page.settle();
    return page;
};

test('A checkpoint sends the answer with its question, and links the sources', async() => {
    const page = await widget();
    const [call] = page.callsOf('local_privateai_ask');
    assert.deepEqual(call.args, {question: 'Because of outliers', courseid: 5, cmid: 9, mode: 'checkpoint', prompt: 'Why?'});
    assert.equal(page.$('[type="submit"]').disabled, true);
    call.resolve({answerhtml: '<p>Right</p>', sources: [{index: 1, label: 'A & <b>B</b>', url: '#a'}]});
    await page.settle();
    assert.equal(page.$('.filter-privateai-sources').textContent, '[1] A & <b>B</b>');
    assert.equal(page.$('[type="submit"]').disabled, false);
});

test('A checkpoint without a network can be sent again, and the answer is still there', async() => {
    const page = await widget(false);
    assert.equal(page.$('[type="submit"]').disabled, false);
    assert.equal(page.$('textarea').value, 'Because of outliers');
    assert.equal(page.dialogues.length, 1);
    page.online = true;
    page.$('[type="submit"]').click();
    await page.settle();
    assert.equal(page.callsOf('local_privateai_ask').length, 1);
});

test('An empty checkpoint is marked instead of sent', async() => {
    const page = new Page(renderTemplate('filter_privateai/widget', {courseid: 5, cmid: 9, mode: 'ask', label: 'Ask'}));
    page.load('filter_privateai/widget').init();
    page.$('[type="submit"]').click();
    await page.settle();
    assert.equal(page.$('textarea').getAttribute('aria-invalid'), 'true');
    assert.equal(page.calls.length, 0);
});

/** "Ask your teacher" below an answer. */
const askTeacher = async() => {
    const page = new Page('<div id="actions"></div>');
    await page.load('local_privateai/ask_teacher').addButton(page.$('#actions'), 5, 'When is the report "A & B" due?');
    return page;
};

test('A question reaches the teacher once', async() => {
    const page = await askTeacher();
    const button = page.$('button');
    button.click();
    button.click();
    await page.settle();
    assert.equal(page.document.querySelectorAll('form').length, 1);
    assert.equal(page.$('textarea').value, 'When is the report "A & B" due?');
    page.$('[type="submit"]').click();
    page.$('[type="submit"]').click();
    await page.settle();
    assert.equal(page.callsOf('local_privateai_ask_teacher').length, 1);
    page.callsOf('local_privateai_ask_teacher')[0].resolve({url: 'https://school.example/q'});
    await page.settle();
    assert.equal(page.$('[role="status"] a').href, 'https://school.example/q');
});

test('A question to the teacher that could not be sent can be sent again', async() => {
    const page = await askTeacher();
    page.$('button').click();
    await page.settle();
    page.answers.local_privateai_ask_teacher = new Error('You have asked enough for today.');
    page.$('[type="submit"]').click();
    await page.settle();
    assert.equal(page.$('[data-region="ask-teacher-error"]').textContent, 'You have asked enough for today.');
    assert.equal(page.$('[type="submit"]').disabled, false);
});

test('Without a network, the form for the teacher opens at the next click', async() => {
    const page = await askTeacher();
    page.online = false;
    page.$('button').click();
    await page.settle();
    assert.equal(page.dialogues.length, 1);
    assert.deepEqual(page.pending, []);
    page.online = true;
    page.$('button').click();
    await page.settle();
    assert.equal(page.document.querySelectorAll('form').length, 1);
});

/** Show an answer with sources. */
const cite = async(answer, sources, nosource = false) => {
    const page = new Page(`<div id="msg"><div class="local-privateai-bubble">${answer}</div></div>`);
    await page.load('local_privateai/passages').show(page.$('#msg'), sources, nosource);
    page.links = page.document.querySelectorAll('.local-privateai-bubble [data-action="passage"]').map((one) => one.textContent);
    return page;
};
const source = (index, more = {}) => ({index, label: `Page ${index}`, url: `#${index}`, type: 'page', id: index, hash: 'h', ...more});

test('Numbers in an answer lead to their passages', async(t) => {
    const all = [source(1), source(2), source(3), source(4)];
    for (const [answer, links] of [
        ['See [1] and [3].', ['1', '3']],
        ['See [1, 3].', ['1', '3']],
        ['See [2-4].', ['2', '3', '4']],
        ['The list [7] has no source.', []],
        ['Years [1-9] are no range of sources.', []],
        ['Code <code>a[1]</code> stays code, <a href="#">[2]</a> stays a link.', []],
        ['Empty [] and [0].', []],
    ]) {
        await t.test(answer, async() => {
            assert.deepEqual((await cite(answer, all)).links, links);
        });
    }
});

test('A passage is opened with the hash of its answer, and its title is text', async() => {
    const page = await cite('See [1].', [source(1, {label: '<img src=x onerror=alert(1)>'})]);
    page.$('.local-privateai-bubble [data-action="passage"]').click();
    await page.settle();
    const [call] = page.callsOf('local_privateai_get_passage');
    assert.deepEqual(call.args, {type: 'page', id: 1, hash: 'h'});
    call.resolve({text: 'The <i>median</i>', state: 'ok', url: '#', label: '<img src=x onerror=alert(1)>'});
    await page.settle();
    assert.ok(!page.windows[0].title.includes('<img'));
    assert.match(page.windows[0].body, /The &lt;i&gt;median/);
});

test('The drawer opens with a click, closes with Escape and gives the focus back', async() => {
    const page = new Page(renderTemplate('local_privateai/drawer', {uniqid: 'd', courseid: 5, assistantname: 'Assistant', history: []}));
    page.load('local_privateai/drawer').init();
    const button = page.$('[data-action="lpai-toggle-drawer"]');
    const panel = page.$('[data-region="panel"]');
    button.click();
    assert.equal(panel.hidden, false);
    assert.ok(page.document.activeElement === page.$('[data-region="input"]'));
    page.press(page.$('[data-region="input"]'), 'Escape');
    assert.equal(panel.hidden, true);
    assert.equal(button.getAttribute('aria-expanded'), 'false');
    assert.ok(page.document.activeElement === button);
});
