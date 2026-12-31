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
 * The assistant in the browser: a hurried learner, a slow or broken AI server, an ended session.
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
const {Page, moodleError, renderTemplate, slowBody, text} = require('./page.js');

const SOURCE = {index: 1, label: 'Lagemaße', url: 'https://school.example/moodle/mod/page/view.php?id=3', type: 'page', id: 3,
    hash: 'abc'};

/**
 * The page of the assistant.
 *
 * @param {Object} context Values of the template that differ.
 * @returns {Page}
 */
const open = (context = {}) => {
    const page = new Page(renderTemplate('local_privateai/chat', {uniqid: 'lpai', courseid: 5, cmid: 0, assistantname: 'Assistant',
        welcome: 'Hello Noah', studytools: true, socratic: true, streammode: 'live', history: [], ...context}));
    page.answers.local_privateai_waiting = {many: false};
    page.chat = page.load('local_privateai/chat').init('[data-region="local-privateai-chat"]');
    page.field = page.$('[data-region="input"]');
    page.say = (words) => {
        page.field.value = words;
        page.press(page.field, 'Enter');
    };
    page.bubbles = () => page.document.querySelectorAll('.local-privateai-msg:not(.local-privateai-welcome) .local-privateai-bubble')
        .map((bubble) => bubble.textContent);
    return page;
};

const word = (key) => text(key, 'local_privateai');

test('An answer arrives word by word and ends as the cleaned text of the server, with its source', async() => {
    const page = open();
    page.say('What is the median?');
    await page.settle();
    assert.deepEqual(page.bubbles(), ['What is the median?', word('thinking')]);
    assert.equal(page.field.value, '');
    const {body, event, end} = slowBody();
    assert.equal(page.requests[0].options.body.values.question, 'What is the median?');
    assert.equal(page.requests[0].options.body.values.sesskey, 'abc123');
    page.requests[0].answer(body);
    event('token', 'The middle ');
    event('token', '<b>value</b> [1]');
    await page.settle();
    // What a model writes is shown as text until the server has cleaned it.
    assert.equal(page.bubbles()[1], 'The middle <b>value</b> [1]');
    event('done', {html: '<p>The middle value [1]</p>', sources: [SOURCE], nosource: false});
    end();
    await page.settle();
    assert.equal(page.$('[data-action="passage"]').textContent, '1');
    assert.match(page.$('[data-region="sources"]').textContent, /Lagemaße/);
    assert.equal(page.$('[data-region="announce"]').textContent, 'The middle value [1]');
    assert.deepEqual(page.pending, []);
});

test('A question in an address would be in the logs of the server, so it goes in the body', async() => {
    const page = open();
    page.say('Did I fail?');
    await page.settle();
    assert.equal(page.requests[0].options.method, 'POST');
    assert.ok(!page.requests[0].url.includes('?'));
});

test('A double press of Enter sends the question once, also before the texts of the page are there', async() => {
    const page = open();
    page.say('What is due next?');
    page.say('What is due next?');
    await page.settle();
    assert.equal(page.requests.length, 1);
    assert.equal(page.bubbles().length, 2);
});

test('Shift and Enter, or the Enter of a Japanese keyboard, do not send', async() => {
    const page = open();
    page.field.value = 'First line';
    page.press(page.field, 'Enter', {shiftKey: true});
    page.press(page.field, 'Enter', {isComposing: true});
    await page.settle();
    assert.equal(page.requests.length, 0);
    assert.equal(page.field.value, 'First line');
});

test('An empty question is not sent', async() => {
    const page = open();
    page.say('   ');
    await page.settle();
    assert.equal(page.requests.length, 0);
});

test('An answer that breaks off is no answer', async(t) => {
    await t.test('when the connection fails', async() => {
        const page = open();
        page.say('Explain the variance');
        await page.settle();
        const {body, event, fail} = slowBody();
        page.requests[0].answer(body);
        event('token', 'The variance is ');
        fail();
        await page.settle();
        assert.equal(page.bubbles()[1], word('error:generic'));
        assert.equal(page.field.value, 'Explain the variance');
    });
    await t.test('when a proxy closes it as if it were complete', async() => {
        const page = open();
        page.say('Explain the variance');
        await page.settle();
        const {body, event, end} = slowBody();
        page.requests[0].answer(body);
        event('token', 'The variance is not ');
        end();
        await page.settle();
        assert.equal(page.bubbles()[1], word('error:generic'));
        assert.ok(page.$('.local-privateai-msg-error'));
        assert.equal(page.field.value, 'Explain the variance');
    });
    await t.test('when nothing came at all', async() => {
        const page = open();
        page.say('Explain the variance');
        await page.settle();
        const {body, end} = slowBody();
        page.requests[0].answer(body);
        end();
        await page.settle();
        assert.equal(page.bubbles()[1], word('error:generic'));
    });
});

test('The reason of the server is shown, and the question is still there', async() => {
    const page = open();
    page.say('Hello?');
    await page.settle();
    const {body, event, end} = slowBody();
    page.requests[0].answer(body);
    event('error', {message: 'The AI server does not answer.'});
    end();
    await page.settle();
    assert.equal(page.bubbles()[1], 'The AI server does not answer.');
    assert.equal(page.field.value, 'Hello?');
    // The next question works.
    page.say('Hello again?');
    await page.settle();
    assert.equal(page.requests.length, 2);
});

test('What somebody typed meanwhile is not replaced by the question that failed', async() => {
    const page = open();
    page.say('First question');
    await page.settle();
    page.field.value = 'Second question';
    page.requests[0].fail(new TypeError('Failed to fetch'));
    await page.settle();
    assert.equal(page.field.value, 'Second question');
    assert.equal(page.bubbles()[1], word('error:generic'));
});

test('After signing out in another tab the question stays, and nothing is sent', async() => {
    const page = open();
    page.answers.local_privateai_waiting = moodleError('servicerequireslogin', 'You are not logged in');
    page.say('A long question');
    await page.settle();
    assert.equal(page.requests.length, 0);
    assert.equal(page.bubbles()[1], word('error:signedout'));
    assert.equal(page.field.value, 'A long question');
});

test('A site that does not say whether the session is open does not hold the question back for ever', async() => {
    const page = open();
    delete page.answers.local_privateai_waiting;
    page.say('Is anybody there?');
    await page.wait(2900);
    assert.equal(page.requests.length, 0);
    await page.wait(200);
    assert.equal(page.requests.length, 1);
});

test('A hanging server: after six seconds people read why, and can stop', async() => {
    const page = open();
    page.answers.local_privateai_waiting = {many: true};
    page.say('A slow one');
    await page.settle();
    await page.wait(5900);
    assert.equal(page.$('.local-privateai-slow'), null);
    await page.wait(200);
    assert.match(page.$('.local-privateai-slow').textContent, new RegExp(word('chat:slowmany').slice(0, 20)));
    // The page can be used while the answer is on its way.
    assert.deepEqual(page.pending, []);
    page.$('[data-action="stop"]').click();
    await page.settle();
    assert.equal(page.bubbles()[1], word('chat:stopped'));
    assert.equal(page.$('.local-privateai-slow'), null);
    page.say('The next one');
    await page.settle();
    assert.equal(page.requests.length, 2);
});

test('The notice about a slow answer goes away with the first word', async() => {
    const page = open();
    page.say('A slow one');
    await page.wait(7000);
    assert.ok(page.$('.local-privateai-slow'));
    const {body, event} = slowBody();
    page.requests[0].answer(body);
    event('token', 'Finally');
    await page.settle();
    assert.equal(page.$('.local-privateai-slow'), null);
});

test('Without a network from the start, the question stays and the next try works', async() => {
    const page = open();
    page.online = false;
    page.say('Typed in the tunnel');
    await page.settle();
    assert.equal(page.field.value, 'Typed in the tunnel');
    assert.equal(page.requests.length, 0);
    assert.equal(page.dialogues.length, 1);
    page.online = true;
    page.say('Typed in the tunnel');
    await page.settle();
    assert.equal(page.requests.length, 1);
});

test('Behind a proxy that holds answers back, the text is collected once per second', async(t) => {
    const start = async() => {
        const page = open({streammode: 'poll'});
        page.say('What is the mode?');
        await page.settle();
        page.pollid = page.requests[0].options.body.values.pollid;
        return page;
    };
    await t.test('and is complete when the server says so', async() => {
        const page = await start();
        assert.match(page.pollid, /^[0-9a-f]{32}$/);
        page.answers.local_privateai_stream_poll = {state: 'writing', text: 'The most ', cards: []};
        await page.wait(1000);
        assert.equal(page.bubbles()[1], 'The most ');
        page.answers.local_privateai_stream_poll = {state: 'done', html: '<p>The most frequent value</p>', sources: [], nosource: true,
            cards: []};
        await page.wait(1000);
        assert.equal(page.bubbles()[1], 'The most frequent value');
        assert.match(page.$('[data-region="sources"]').textContent, new RegExp(word('passage:none').slice(0, 20)));
    });
    await t.test('also when the proxy ended the first request', async() => {
        const page = await start();
        page.answers.local_privateai_stream_poll = {state: 'writing', text: 'The most ', cards: []};
        page.requests[0].fail(new TypeError('Failed to fetch'));
        await page.wait(1000);
        page.answers.local_privateai_stream_poll = {state: 'done', html: 'The most frequent value', sources: [], nosource: false,
            cards: []};
        await page.wait(1000);
        assert.equal(page.bubbles()[1], 'The most frequent value');
    });
    await t.test('one lost request does not end it, four in a row do', async() => {
        const page = await start();
        page.answers.local_privateai_stream_poll = new TypeError('Failed to fetch');
        await page.wait(3000);
        assert.equal(page.bubbles()[1], word('thinking'));
        await page.wait(1000);
        assert.equal(page.bubbles()[1], word('error:generic'));
        assert.equal(page.field.value, 'What is the mode?');
    });
    await t.test('and stopping tells the server', async() => {
        const page = await start();
        page.answers.local_privateai_stream_poll = {state: 'waiting', text: '', cards: []};
        page.answers.local_privateai_stop_answer = null;
        await page.wait(7000);
        page.$('[data-action="stop"]').click();
        await page.wait(1000);
        assert.deepEqual(page.callsOf('local_privateai_stop_answer').map((call) => call.args), [{pollid: page.pollid}]);
        assert.equal(page.bubbles()[1], word('chat:stopped'));
    });
});

test('With streaming off, one web service answers', async() => {
    const page = open({streammode: 'off'});
    page.answers.local_privateai_ask = {answerhtml: '<p>42 [2]</p>', sources: [SOURCE], nosource: true, cards: []};
    page.say('The answer?');
    await page.settle();
    assert.equal(page.bubbles()[1], '42 [2]');
    // The model named a passage it never received, so the number is no link.
    assert.ok(!page.$('.local-privateai-bubble [data-action="passage"]'));
});

test('Guided learning is sent along once it is switched on', async() => {
    const page = open();
    page.$('[data-action="socratic"]').click();
    page.say('Give me the solution');
    await page.settle();
    assert.equal(page.requests[0].options.body.values.mode, 'socratic');
});

test('A study tool uses the words in the field and shows cards that turn', async() => {
    const page = open();
    page.answers.local_privateai_study_tool = {html: '', sources: [], items: [{front: 'a < b', back: 'Mean & median'}]};
    page.field.value = 'averages';
    page.$('[data-tool="flashcards"]').click();
    page.$('[data-tool="flashcards"]').click();
    await page.settle();
    assert.equal(page.callsOf('local_privateai_study_tool').length, 1);
    assert.equal(page.callsOf('local_privateai_study_tool')[0].args.topic, 'averages');
    const card = page.$('[data-action="flip"]');
    assert.match(card.querySelector('.local-privateai-card-front').textContent, /a < b/);
    card.click();
    assert.equal(card.getAttribute('aria-pressed'), 'true');
    assert.equal(card.querySelector('.local-privateai-card-back').hidden, false);
});

test('A practice question counts only with an answer, and only once', async() => {
    const page = open();
    page.answers.local_privateai_study_tool = {html: '', sources: [], items: [{question: 'Middle value?', explanation: 'By order',
        options: ['Mean', 'Median'], correct: 1}]};
    page.$('[data-tool="practice"]').click();
    await page.settle();
    const question = page.$('[data-region="practice-question"]');
    question.querySelector('[data-action="check"]').click();
    await page.settle();
    assert.equal(question.querySelector('[data-region="feedback"]').hidden, true);
    question.querySelectorAll('input')[0].click();
    question.querySelector('[data-action="check"]').click();
    await page.settle();
    assert.equal(question.querySelector('[data-region="verdict"]').textContent, word('study:incorrect'));
    assert.ok(question.querySelectorAll('input').every((input) => input.disabled));
});

test('A study tool that fails says why and lets go', async() => {
    const page = open();
    page.answers.local_privateai_study_tool = new Error('AI rests during the exam.');
    page.$('[data-tool="summary"]').click();
    await page.settle();
    assert.equal(page.bubbles()[0], 'AI rests during the exam.');
    page.say('Then a question');
    await page.settle();
    assert.equal(page.requests.length, 1);
});

test('Clearing takes the conversation away and keeps the welcome', async() => {
    const page = open({history: [{isuser: true, html: 'Old question'}, {isuser: false, html: 'Old answer', sources: '[]'}]});
    page.answers.local_privateai_clear_conversation = null;
    page.$('[data-action="clear"]').click();
    await page.settle();
    assert.deepEqual(page.bubbles(), [word('cleared')]);
    assert.ok(page.$('.local-privateai-welcome'));
});

test('A chat that is started twice asks once', async() => {
    const page = open();
    assert.equal(page.load('local_privateai/chat').init('[data-region="local-privateai-chat"]'), null);
    page.say('Once?');
    await page.settle();
    assert.equal(page.requests.length, 1);
});
