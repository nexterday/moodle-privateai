<?php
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
 * English language strings for assignfeedback_privateai.
 *
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['allowhints'] = 'Allow hints before handing in';
$string['allowhints_help'] = 'Teachers can let learners ask for hints on a draft, assignment by assignment. Each request asks the model once for each criterion of the rubric or marking guide.';
$string['batch:label'] = 'Draft feedback';
$string['batch:question'] = 'Have feedback drafted for the selected submissions? This runs in the background. You get a message when it is finished. Learners see nothing until you have checked a draft and saved it as your feedback.';
$string['batch:start'] = 'Draft feedback';
$string['batch:title'] = 'Draft feedback';
$string['card:again'] = 'Draft again';
$string['card:approved'] = 'Used in the feedback';
$string['card:draft'] = 'Draft';
$string['card:evidence'] = 'From the work';
$string['card:incomplete'] = 'Only a part of the work could be read. Please look at the rest yourself.';
$string['card:outdated'] = 'The work changed since';
$string['card:suggestion'] = 'Suggestion:';
$string['card:use'] = 'Use this draft';
$string['client:about'] = 'Drafts feedback for graders of assignments, and rubrics and marking guides.';
$string['default'] = 'Enabled by default';
$string['default_help'] = 'If set, drafted feedback will be offered in all new assignments.';
$string['enabled'] = 'Feedback drafted by Private AI';
$string['enabled_help'] = 'If enabled, graders can have feedback on each criterion drafted. A draft is a suggestion for the grader. Learners only see what the grader has checked and saved.';
$string['error:empty'] = 'There is no text in this submission to read.';
$string['error:formexists'] = 'This assignment already has a form of this kind. It was not changed.';
$string['error:hintslate'] = 'The AI server was not free for a whole day.';
$string['error:hintsoff'] = 'This assignment offers no hints.';
$string['error:logclosed'] = 'Submissions are closed, so this list can no longer be changed.';
$string['error:logfull'] = 'You have reached the number of entries for one assignment.';
$string['error:lognotasked'] = 'This assignment does not ask how you used AI.';
$string['error:longnotes'] = 'The notes are too long. At most {$a} characters are possible.';
$string['error:noanswer'] = 'The model gave no usable answer. Please try again.';
$string['error:nocriterion'] = 'This criterion is gone. Please reload the page.';
$string['error:nonotes'] = 'Please write a few notes first.';
$string['error:nosubmission'] = 'Nothing has been submitted yet, so there is nothing to draft.';
$string['error:notenabled'] = 'Drafted feedback is not switched on in this assignment.';
$string['error:notyourlearner'] = 'You do not grade this learner.';
$string['error:off'] = 'Private AI is not available for teachers here.';
$string['error:resting'] = '{$a}';
$string['error:scanpending'] = 'The scanned pages are still being read. Please try again later.';
$string['error:unreadable'] = 'The files in this submission have no text that can be read.';
$string['event:draftapproved'] = 'Feedback draft used';
$string['event:draftcreated'] = 'Feedback drafted';
$string['event:gradingformdrafted'] = 'Grading form drafted';
$string['event:hintsrequested'] = 'Hints on a draft requested';
$string['event:logentrycreated'] = 'AI use entry added';
$string['event:logentrydeleted'] = 'AI use entry removed';
$string['fill:done'] = 'The draft for "{$a}" is in the form. Check it, change what you like, then save.';
$string['fill:nofield'] = 'There is no field for this text, because feedback comments are switched off in this assignment. You can copy the text.';
$string['form:criteria'] = 'Number of criteria';
$string['form:done'] = 'Here is a draft. Check every line, then save it to make it ready for use.';
$string['form:intro'] = 'The draft is written from the description of the assignment and your notes. It opens in the usual editor, where you can change everything before anybody is graded with it.';
$string['form:levels'] = 'Levels for each criterion';
$string['form:notes'] = 'What matters to you';
$string['form:notes_help'] = 'For example what you taught, what learners should show, or criteria you want to have in any case.';
$string['form:offer_guide'] = 'You can start with a marking guide drafted from the description of the assignment.';
$string['form:offer_rubric'] = 'You can start with a rubric drafted from the description of the assignment.';
$string['form:start'] = 'Write a draft';
$string['form:title_guide'] = 'Draft a marking guide';
$string['form:title_rubric'] = 'Draft a rubric';
$string['guidance'] = 'Notes for drafted feedback';
$string['guidance_help'] = 'What a good answer contains, typical mistakes, or the tone you like. Only used to draft feedback. Learners never see these notes.';
$string['hints'] = 'Hints on your draft';
$string['hints:ask'] = 'Get hints';
$string['hints:choose'] = 'You can mark each hint, or leave it as it is. What you want to change goes on your list for this draft. Only you see your marks and your list, your teachers do not.';
$string['hints:closed'] = 'You can no longer ask for hints on this assignment.';
$string['hints:days'] = 'Hints: until';
$string['hints:days_help'] = 'After this, learners can no longer ask. Extensions for single learners count. Without a due date, hints end when submissions close.';
$string['hints:daysbefore'] = 'Days before the due date: {$a}';
$string['hints:done'] = 'Done';
$string['hints:failed'] = 'It did not work this time, and the try does not count.';
$string['hints:fine'] = 'Nothing found. There can still be mistakes.';
$string['hints:incomplete'] = 'A part of your draft could not be read, for example a picture, or it was too long.';
$string['hints:intro'] = 'AI reads the draft you have saved in this assignment and shows where something may be missing. You decide what to change.';
$string['hints:left'] = 'Tries left: {$a}.';
$string['hints:list'] = 'Your list for this draft';
$string['hints:log'] = 'Your teacher asks how you used AI. Add that you used these hints:';
$string['hints:look'] = 'Look at this passage again:';
$string['hints:nodraft'] = 'Save a draft in the assignment first.';
$string['hints:noform'] = 'Hints before handing in are on, but learners do not see them yet. They need a rubric or marking guide that is ready for use.';
$string['hints:nonleft'] = 'You have used all your tries.';
$string['hints:notshared'] = 'Your teachers see how often you used hints, but not the hints.';
$string['hints:of'] = 'Hints from {$a}';
$string['hints:offer'] = 'You can get hints on your draft before you hand it in.';
$string['hints:open'] = 'Hints on your draft';
$string['hints:outdated'] = 'You have changed your draft since then.';
$string['hints:quiz'] = 'You have an open quiz attempt in this course. You can ask for hints once you have handed it in.';
$string['hints:reload'] = 'Look again';
$string['hints:setting'] = 'Hints before handing in';
$string['hints:setting_help'] = 'Learners can ask AI for hints on their draft. They see where something may be missing for each criterion of your rubric or marking guide, but no points and no text to copy. You need a rubric or marking guide for this. Learners see the names of its criteria, and hints can show what the criteria ask for, even if you hide the form before grading. Your notes for drafted feedback and the texts for markers are not used.

Hints are often wrong. Tell your learners that good hints do not mean a good grade.';
$string['hints:shared'] = 'Your teachers can read these hints and see how often you used them.';
$string['hints:sharedsetting'] = 'Hints: teachers can read them';
$string['hints:sharedsetting_help'] = 'You always see how often a learner used hints. With "Yes" you can read the hints too, and learners are told so before they ask. A change counts only for hints that are asked for afterwards.';
$string['hints:skip'] = 'Does not fit';
$string['hints:take'] = 'I will change this';
$string['hints:toend'] = 'Submissions close';
$string['hints:tries'] = 'Hints: number of tries';
$string['hints:unsaid'] = 'Something seems to be missing or wrong here. Compare your draft with the criterion.';
$string['hints:until'] = 'You can ask until {$a}.';
$string['hints:waiting'] = 'Your draft is being read. This can take a few minutes, and longer when many others ask. You get a message.';
$string['hints:warning'] = 'Hints can be wrong. They can miss a mistake, and they often find something in a part that is already good. Good hints do not mean a good grade: your teacher judges your work, not the AI.';
$string['log'] = 'How I used AI';
$string['log:add'] = 'Add';
$string['log:added'] = 'Added.';
$string['log:ask'] = 'Your teacher asks how you used AI for this assignment.';
$string['log:back'] = 'Back to the assignment';
$string['log:deleted'] = 'Removed.';
$string['log:intro'] = 'Say in your own words where AI helped you. Your teacher sees this list when they grade your work. Nothing is added automatically, and your conversations with the course assistant stay private.';
$string['log:none'] = 'You have not added anything yet. If you used no AI, you do not need to.';
$string['log:note'] = 'What you did with it';
$string['log:note_help'] = 'For example what you asked, what you kept, and what you changed or checked yourself.';
$string['log:open'] = 'Say how you used AI (entries: {$a})';
$string['log:purpose'] = 'What it helped with';
$string['log:remove'] = 'Remove';
$string['log:tool'] = 'Tool';
$string['log:tool_help'] = 'For example the course assistant, a chatbot, or a translation or grammar tool.';
$string['message:body'] = 'The feedback drafts you asked for in "{$a}" are finished. Please check them before you save them as your feedback.';
$string['message:failed'] = 'Submissions without a draft: {$a}. The overview says why.';
$string['message:hints'] = 'Hints on your draft for "{$a}"';
$string['message:hints_body'] = 'The hints on your draft for "{$a}" are there. They can be wrong, and good hints do not mean a good grade.';
$string['message:nohints'] = 'No hints on your draft for "{$a}"';
$string['message:nohints_body'] = 'The hints on your draft for "{$a}" did not work this time. The try does not count, so you can ask again.';
$string['message:subject'] = 'Feedback drafts for "{$a}" are finished';
$string['messageprovider:draftsfinished'] = 'Feedback drafts are finished';
$string['messageprovider:hintsready'] = 'Hints on your draft are there';
$string['notes:about'] = 'Write what is good and what is missing in a few words. AI puts your notes into sentences. It does not read the work and does not judge it.';
$string['notes:check'] = 'Look closely: this may say something else than your note';
$string['notes:compare'] = 'Compare each sentence with your note. AI can add or twist something, and not every mistake is marked. Change a sentence, or empty it to leave it out.';
$string['notes:done'] = 'The sentences are below. Nothing is saved yet.';
$string['notes:empty'] = 'There is no sentence to put into the form.';
$string['notes:for'] = 'The notes are about';
$string['notes:label'] = 'Your notes';
$string['notes:missing'] = 'Nothing was written for these notes:';
$string['notes:note'] = 'Your note:';
$string['notes:title'] = 'Turn your notes into feedback';
$string['notes:use'] = 'Put into the form';
$string['notes:used'] = 'Your text for "{$a}" is in the form. Read it once more, then save.';
$string['notes:working'] = 'Writing sentences…';
$string['notes:write'] = 'Write sentences';
$string['overall'] = 'Overall feedback';
$string['overview'] = 'Feedback drafts';
$string['overview:about'] = 'Drafts are made in the background, one submission after the other. You find them next to each work when you grade it. Learners see nothing until you have checked a draft and saved it as your feedback.';
$string['overview:added'] = 'Submissions added to the list: {$a}. You get a message when their drafts are finished.';
$string['overview:all'] = 'Draft feedback for all ungraded submissions';
$string['overview:back'] = 'Go to the submissions';
$string['overview:cancel'] = 'Cancel what is waiting';
$string['overview:cancelled'] = 'The list is empty now. Finished drafts are still there.';
$string['overview:connections'] = 'Open the Connections page';
$string['overview:failed'] = 'Submissions without a draft after an error: {$a}';
$string['overview:nothing'] = 'There was nothing to add. The submissions have drafts already, are waiting, or have not been submitted.';
$string['overview:ready'] = 'Submissions with drafts: {$a}';
$string['overview:waiting'] = 'Submissions waiting: {$a}';
$string['panel:about'] = 'Suggestions for you. Learners only see what you take over and save.';
$string['panel:done'] = 'The draft is ready. The feedback and the suggested points can be wrong, even when they sound sure. Read the work and decide for yourself.';
$string['panel:draftall'] = 'Draft feedback';
$string['panel:draftallagain'] = 'Draft everything again';
$string['panel:failed'] = 'The draft in the background did not work: {$a}';
$string['panel:hints'] = 'Hints used before handing in: {$a}';
$string['panel:log'] = 'What the learner says about using AI';
$string['panel:nolog'] = 'No entries.';
$string['panel:waiting'] = 'This submission is waiting for a draft in the background.';
$string['panel:working'] = 'Reading the work and writing: {$a->number} of {$a->total}…';
$string['pluginname'] = 'Private AI feedback drafts';
$string['privacy:metadata:drafts'] = 'Feedback drafted for graders. It is removed after 180 days.';
$string['privacy:metadata:drafts:approvedby'] = 'The grader who used the draft';
$string['privacy:metadata:drafts:draft'] = 'The drafted feedback';
$string['privacy:metadata:drafts:draftedby'] = 'The grader who asked for the draft';
$string['privacy:metadata:drafts:evidence'] = 'Words from the submission the draft refers to';
$string['privacy:metadata:drafts:status'] = 'Whether a grader used the draft';
$string['privacy:metadata:drafts:suggestedlevel'] = 'The suggested level of the rubric';
$string['privacy:metadata:drafts:suggestedscore'] = 'The suggested points in the marking guide';
$string['privacy:metadata:drafts:timeapproved'] = 'When the draft was used';
$string['privacy:metadata:drafts:timemodified'] = 'When the draft was made';
$string['privacy:metadata:hints'] = 'Hints that learners asked for on a draft';
$string['privacy:metadata:hints:content'] = 'The hints, with short passages of the draft';
$string['privacy:metadata:hints:marks'] = 'Which hints the learner wants to follow, has done or has set aside. Teachers do not see this.';
$string['privacy:metadata:hints:shared'] = 'Whether teachers can read the hints';
$string['privacy:metadata:hints:timecreated'] = 'When the learner asked';
$string['privacy:metadata:hub'] = 'Submissions are sent to the Private AI Engine and the AI servers of the site through Private AI, without the name of the learner.';
$string['privacy:metadata:learner'] = 'The learner';
$string['privacy:metadata:log'] = 'What learners say about their use of AI for an assignment.';
$string['privacy:metadata:log:note'] = 'What they did with it';
$string['privacy:metadata:log:purpose'] = 'What it helped with';
$string['privacy:metadata:log:timecreated'] = 'When the entry was added';
$string['privacy:metadata:log:tool'] = 'The tool they used';
$string['privacy:metadata:message'] = 'Graders get a message when their drafts are finished.';
$string['privacy:metadata:reqs'] = 'Submissions waiting for a draft in the background.';
$string['privacy:metadata:reqs:requestedby'] = 'The grader who asked for the draft';
$string['privacy:metadata:reqs:status'] = 'Whether the submission waits or the draft failed';
$string['privacy:metadata:reqs:timecreated'] = 'When the grader asked';
$string['privacy:you'] = 'You';
$string['privateai:draft'] = 'Have feedback and grading forms drafted';
$string['purpose:code'] = 'Writing or checking code';
$string['purpose:explain'] = 'Understanding something';
$string['purpose:feedback'] = 'Feedback on my draft';
$string['purpose:ideas'] = 'Finding ideas';
$string['purpose:language'] = 'Spelling, grammar or translation';
$string['purpose:other'] = 'Something else';
$string['purpose:sources'] = 'Finding sources';
$string['purpose:text'] = 'Writing parts of the text';
$string['suggestion:level'] = '{$a->text} ({$a->points} points)';
$string['suggestion:points'] = '{$a->points} of {$a->max} points';
$string['task:cleanup'] = 'Remove old feedback drafts';
$string['task:draftsubmission'] = 'Draft feedback for a submission';
$string['task:givehints'] = 'Write hints on a draft';
$string['transparency'] = 'Ask learners how they used AI';
$string['transparency_help'] = 'Learners can list where AI helped them until submissions close. You see the list when you grade. It is what learners say themselves, not a check.';
