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
 * What teachers use: feedback drafts while grading, points for paper exams, the classroom block and the tools in the editor.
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

/** The grading form of an assignment with a rubric of two criteria and the panel for drafts. */
const grading = ({cards, format = '1', comments = '', remarks = true}) => {
    const criterion = (id) => `<div class="level"><input type="radio" name="advancedgrading[criteria][${id}][levelid]" value="11"></div>`
        + `<div class="level"><input type="radio" name="advancedgrading[criteria][${id}][levelid]" value="12"></div>`
        + `<input name="advancedgrading[criteria][${id}][score]" value="">`
        + (remarks ? `<textarea name="advancedgrading[criteria][${id}][remark]"></textarea>` : '');
    const page = new Page('<form>' + criterion(1) + criterion(2)
        + `<textarea id="c" name="assignfeedbackcomments_editor[text]">${comments}</textarea>`
        + `<input name="assignfeedbackcomments_editor[format]" value="${format}">`
        + '<input name="assignfeedbackprivateai_used" value="">'
        + renderTemplate('assignfeedback_privateai/panel', {cmid: 9, userid: 4, attempt: 0, candraft: true, canask: true, cards})
        + '</form>');
    page.load('assignfeedback_privateai/grading').init();
    page.named = (name) => page.$('form').elements[name];
    page.status = () => page.$('[data-region="apai-status"]').textContent;
    page.use = async(i = 0) => {
        page.document.querySelectorAll('[data-action="apai-use"]')[i].click();
        await page.settle();
    };
    return page;
};
const card = (criterionid, more = {}) => ({criterionid, draftid: 100 + criterionid, title: `Criterion ${criterionid}`, hasdraft: true,
    text: 'Good structure.', level: 12, points: '', canask: true, ...more});

test('A draft goes into the form: level, remark and which draft was used', async() => {
    const page = grading({cards: [card(1)]});
    let clicked = 0;
    page.document.querySelectorAll('.level')[1].addEventListener('click', () => clicked++);
    await page.use();
    assert.equal(clicked, 1);
    assert.equal(page.named('advancedgrading[criteria][1][remark]').value, 'Good structure.');
    assert.equal(page.named('assignfeedbackprivateai_used').value, '101');
});

test('Using a draft twice adds it once, and words of the teacher stay', async() => {
    const page = grading({cards: [card(1)]});
    page.named('advancedgrading[criteria][1][remark]').value = 'My own words.';
    await page.use();
    await page.use();
    assert.equal(page.named('advancedgrading[criteria][1][remark]').value, 'My own words.\nGood structure.');
    assert.equal(page.named('assignfeedbackprivateai_used').value, '101');
});

test('A new draft replaces the old one between words of the teacher', async() => {
    const page = grading({cards: [card(1)]});
    await page.use();
    const remark = page.named('advancedgrading[criteria][1][remark]');
    remark.value = `Before. ${remark.value} After.`;
    page.answers.assignfeedback_privateai_draft_criterion = card(1, {draftid: 150, text: 'Costs $& more.'});
    page.$('[data-action="apai-draft"]').click();
    await page.settle();
    await page.use();
    assert.equal(remark.value, 'Before. Costs $& more. After.');
    assert.equal(page.named('assignfeedbackprivateai_used').value, '101,150');
});

test('Without remarks, the comments name the criterion, and signs of learners are escaped', async() => {
    const page = grading({cards: [card(2, {text: 'p < 0.05 & <b>bold</b>'})], remarks: false, comments: '&lt;p&gt;Hello&lt;/p&gt;'});
    await page.use();
    assert.equal(page.named('assignfeedbackcomments_editor[text]').value,
        '<p>Hello</p><p>Criterion 2: p &lt; 0.05 &amp; &lt;b&gt;bold&lt;/b&gt;</p>');
});

test('In a plain text field no HTML appears', async() => {
    const page = grading({cards: [card(0, {level: 0, text: 'p < 0.05'})], format: '2'});
    await page.use();
    assert.equal(page.named('assignfeedbackcomments_editor[text]').value, 'p < 0.05');
});

test('Drafts for all criteria are asked for one after the other', async() => {
    const page = grading({cards: [card(1), card(2)]});
    page.$('[data-action="apai-draft-all"]').click();
    page.$('[data-action="apai-draft-all"]').click();
    await page.settle();
    const calls = () => page.callsOf('assignfeedback_privateai_draft_criterion');
    assert.equal(calls().length, 1);
    calls()[0].resolve(card(1, {text: 'New'}));
    await page.settle();
    assert.equal(calls().length, 2);
    calls()[1].reject(new Error('The AI server does not answer.'));
    await page.settle();
    assert.equal(page.status(), 'The AI server does not answer.');
    // The first draft is there, and the buttons work again.
    assert.match(page.$('[data-region="apai-text"]').textContent, /New/);
    assert.ok(page.document.querySelectorAll('[data-action="apai-draft"]').every((button) => !button.disabled));
    assert.deepEqual(page.pending, []);
});

test('A draft for a learner who is no longer on the screen asks for nothing more', async() => {
    const page = grading({cards: [card(1), card(2)]});
    page.$('[data-action="apai-draft-all"]').click();
    await page.settle();
    page.$('form').remove();
    page.callsOf('assignfeedback_privateai_draft_criterion')[0].resolve(card(1));
    await page.settle();
    assert.equal(page.callsOf('assignfeedback_privateai_draft_criterion').length, 1);
});

test('Suggested points for a paper exam go into the form only with a click', async() => {
    const page = new Page('<input name="advancedgrading[criteria][3][score]" value="">'
        + renderTemplate('local_paperexams/suggestions', {hasitems: true, model: 'mock', items: [
            {id: 3, has: true, level: 0, value: '4.5', name: 'Task <b>1</b>'}, {id: 8, has: true, level: 0, value: '2', name: 'Task 2'}]}));
    page.load('local_paperexams/suggestions').init();
    const field = page.$('input');
    assert.equal(field.value, '');
    const [first, second] = page.document.querySelectorAll('[data-action="local-paperexams-use"]');
    first.click();
    await page.settle();
    assert.equal(field.value, '4.5');
    const status = page.$('[data-region="local-paperexams-status"]');
    assert.equal(status.textContent, text('suggest:used', 'local_paperexams', 'Task <b>1</b>'));
    second.click();
    await page.settle();
    assert.equal(status.textContent, text('suggest:nofield', 'local_paperexams', 'Task 2'));
});

test('A discussion is summarised once per click, and a failure can be tried again', async() => {
    const page = new Page(renderTemplate('block_privateai/discussions', {hasdiscussions: true, least: 5, discussions: [
        {name: 'A & B', url: '#', forum: 'Forum', posts: 6, time: 'today', args: '{"discussionid":12}'}]}));
    page.load('block_privateai/assist').init();
    const button = page.$('[data-action="lpaib-assist"]');
    button.click();
    button.click();
    await page.settle();
    const [call, ...more] = page.callsOf('block_privateai_summarise');
    assert.equal(more.length, 0);
    assert.deepEqual(call.args, {discussionid: 12});
    call.reject(new Error('Too busy'));
    await page.settle();
    assert.equal(page.$('[data-region="problem"]').textContent, 'Too busy');
    page.answers.block_privateai_summarise = {read: 5, total: 6, figures: '', points: [{text: 'x < y', links: [{url: '#p', number: 1}]}],
        disagreements: [], open: []};
    button.click();
    await page.settle();
    assert.equal(page.$('[data-region="problem"]').hidden, true);
    assert.match(page.$('[data-region="result"]').textContent, /x < y/);
});

test('A drafted exit ticket fills the form and empties what an older draft left', async() => {
    const options = [0, 1, 2].map((i) => `<input name="option[0][${i}]" value="old ${i}">`).join('');
    const page = new Page(`<form><input name="text[0]"><input name="right[0]">${options}
        <div data-region="lpaib-assist"><select data-region="material"><option value="9">Page</option></select>
        <input data-region="topic" value="median"><p data-region="status"></p><p data-region="problem" hidden></p>
        <button type="button" data-action="lpaib-draft" data-courseid="5">Draft</button></div></form>`);
    page.load('block_privateai/assist').init();
    page.answers.block_privateai_draft_ticket = {questions: [{text: 'Middle value?', right: 1, options: ['Mean', 'Median']}]};
    page.$('[data-action="lpaib-draft"]').click();
    await page.settle();
    assert.deepEqual(page.calls[0].args, {courseid: 5, cmid: 9, topic: 'median'});
    const fields = page.$('form').elements;
    assert.deepEqual([0, 1, 2].map((i) => fields[`option[0][${i}]`].value), ['Mean', 'Median', '']);
    assert.equal(fields['right[0]'].value, '1');
});

/** An editor with a selection. */
const editor = (selected) => {
    const page = new Page('<div id="body"><p id="first">Old text</p><p>Rest</p></div>');
    page.document.documentElement.lang = 'de-CH';
    const body = page.$('#body');
    page.set = [];
    page.editor = {
        contextid: 20,
        options: {get: () => [{code: 'de', name: 'Deutsch'}, {code: 'fr', name: 'Français'}]},
        selection: {
            getBookmark: () => 'here', moveToBookmark: () => null, getEnd: () => page.$('#first'), getNode: () => page.$('#first'),
            getContent: ({format}) => format === 'text' ? selected : `<p>${selected}</p>`,
            setContent: (html) => page.set.push(html),
        },
        focus: () => null, getBody: () => body, undoManager: {transact: (work) => work()},
        dom: {createFragment: (html) => {
            const holder = page.document.createElement('div');
            holder.innerHTML = html;
            return holder.childNodes[0];
        }},
    };
    page.run = (action) => page.load('tiny_privateai/ui').runAction(page.editor, action);
    return page;
};

test('Text in the editor changes only after the teacher has seen the suggestion', async() => {
    const page = editor('Old text');
    page.answers.tiny_privateai_transform = {html: '<p>New text</p>', text: 'New text'};
    await page.run('simplify');
    assert.deepEqual(page.set, []);
    page.windows[0].close();
    assert.deepEqual(page.set, []);
    await page.run('simplify');
    page.windows[1].save();
    assert.deepEqual(page.set, ['<p>New text</p>']);
});

test('A version for other needs goes below the text unless the teacher wants to replace it', async() => {
    const page = editor('Old text');
    page.answers.tiny_privateai_transform = {html: '<ul><li>One</li></ul>', text: 'One'};
    await page.run('checklist');
    page.windows[0].save();
    assert.equal(page.$('#body').children[1].localName, 'ul');
    assert.equal(page.$('#first').textContent, 'Old text');
    await page.run('checklist');
    page.windows[1].getRoot()[0].querySelector('#tiny-privateai-keep').click();
    page.windows[1].save();
    assert.equal(page.set.length, 1);
});

test('A translation starts with the language of the site and can be called off', async() => {
    const page = editor('Old text');
    const first = page.run('translate');
    await page.settle();
    page.windows[0].close();
    await first;
    assert.equal(page.calls.length, 0);
    page.answers.tiny_privateai_transform = {html: '<p>Neu</p>', text: 'Neu'};
    const second = page.run('translate');
    await page.settle();
    page.windows[1].save();
    await second;
    assert.equal(page.calls[0].args.language, 'de');
});

test('Without a selection the editor asks for one, and a failure changes nothing', async() => {
    const page = editor('');
    await page.run('simplify');
    assert.equal(page.calls.length, 0);
    assert.equal(page.toasts.length, 1);
    const other = editor('Old text');
    other.answers.tiny_privateai_transform = new Error('No answer');
    await other.run('simplify');
    assert.equal(other.dialogues[0].message, 'No answer');
    assert.equal(other.windows.length, 0);
    assert.deepEqual(other.pending, []);
});
