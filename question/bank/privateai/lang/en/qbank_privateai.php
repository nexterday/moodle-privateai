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
 * English language strings for qbank_privateai.
 *
 * @package    qbank_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['check'] = 'Check questions with AI';
$string['check:advice'] = 'These are hints, not decisions. AI misses problems and sometimes sees some where there are none.';
$string['check:again'] = 'Check again';
$string['check:changed'] = 'The quiz has changed since this check. Check again for a complete picture.';
$string['check:count'] = 'Questions';
$string['check:edit'] = 'Edit';
$string['check:estimate'] = 'estimate';
$string['check:failed'] = 'The check did not work. Please try again, or ask your administrator if it keeps happening.';
$string['check:incomplete'] = 'This quiz is very long. Every question was checked, but only the first ones were compared with each other by AI.';
$string['check:intro'] = 'See how demanding the questions of this quiz are, and have them checked for unclear wording, bias, and questions that give away the answer to another one. Nothing is changed in your quiz.';
$string['check:last'] = 'Last check: {$a}';
$string['check:level'] = 'Level';
$string['check:levels'] = 'Levels of thinking';
$string['check:levels_about'] = 'Levels come from the tags of the questions, for example "Bloom: apply". For questions without such a tag, the check estimates the level.';
$string['check:marks'] = 'Marks';
$string['check:nofindings'] = 'Nothing stood out. Well done.';
$string['check:noquestions'] = 'There are no questions to check in this quiz yet.';
$string['check:question'] = '{$a->number}. {$a->name}';
$string['check:questions'] = 'Questions';
$string['check:random'] = 'Random questions: {$a}. They are different in each attempt and are not part of this check.';
$string['check:share'] = 'Share of the questions';
$string['check:start'] = 'Check the questions';
$string['check:suggestion'] = 'Suggestion:';
$string['check:waiting'] = 'The questions are being checked in the background. You can leave this page. A message tells you when the check is finished.';
$string['client:about'] = 'Writes questions for the question bank from course material, and checks the questions of a quiz.';
$string['error:category'] = 'This category does not belong to this question bank. Please choose another one.';
$string['error:gone'] = 'This list of questions no longer exists. Lists are deleted 90 days after their last change.';
$string['error:noanswer'] = 'The model wrote no usable question. Please try again with more material or fewer questions.';
$string['error:nomaterial'] = 'No text was found to write questions from. Please choose other activities or another topic.';
$string['error:noquestions'] = 'There are no questions to check in this quiz.';
$string['error:notallowed'] = 'You are no longer allowed to do this here.';
$string['error:notyours'] = 'This list belongs to somebody else.';
$string['error:off'] = 'Private AI is not available for teachers here.';
$string['event:questionssaved'] = 'Written questions saved';
$string['event:questionswritten'] = 'Questions written';
$string['event:quizchecked'] = 'Quiz questions checked';
$string['finding:bias'] = 'Possible bias';
$string['finding:leak'] = 'Gives away an answer';
$string['finding:leak_text'] = 'These words are the right answer to the other question.';
$string['finding:leak_to'] = '(question {$a})';
$string['finding:wording'] = 'Unclear wording';
$string['hint:low'] = 'Most questions ask learners to remember or understand. If your course also trains applying and judging, add questions on higher levels.';
$string['hint:single'] = 'All questions are on the same level. A mix shows better what learners can do.';
$string['level:analyse'] = 'Analyse';
$string['level:analyse_about'] = 'Find causes, patterns and relations';
$string['level:apply'] = 'Apply';
$string['level:apply_about'] = 'Use a rule or method in a new situation';
$string['level:create'] = 'Create';
$string['level:create_about'] = 'Plan or make something new';
$string['level:evaluate'] = 'Evaluate';
$string['level:evaluate_about'] = 'Judge by criteria and give reasons';
$string['level:none'] = 'Not known yet';
$string['level:remember'] = 'Remember';
$string['level:remember_about'] = 'Recall facts, terms and definitions';
$string['level:understand'] = 'Understand';
$string['level:understand_about'] = 'Explain, compare or sum up ideas';
$string['message:check'] = 'Your quiz has been checked: {$a}';
$string['message:check_body'] = 'The check of your questions is finished: {$a}';
$string['message:failed'] = 'This did not work: {$a}';
$string['message:failed_body'] = 'The work you asked for could not be finished. Open the page to see why. It belongs to: {$a}';
$string['message:write'] = 'Your questions are ready: {$a}';
$string['message:write_body'] = 'The questions you asked for are written and wait for you to check them. They belong to: {$a}';
$string['messageprovider:finished'] = 'Questions written or checked by AI';
$string['obstacle:connections'] = 'Open the Connections page';
$string['pluginname'] = 'Private AI questions';
$string['privacy:metadata:hub'] = 'The plugin local_privateai sends course material and questions to the Private AI Engine and the AI servers of this site.';
$string['privacy:metadata:jobs'] = 'Questions that were written for somebody, and checks of quizzes they asked for';
$string['privacy:metadata:jobs:kind'] = 'Whether questions were written or a quiz was checked';
$string['privacy:metadata:jobs:params'] = 'What was asked for: activities, topic, number of questions and levels';
$string['privacy:metadata:jobs:result'] = 'The questions that were written, or what the check found';
$string['privacy:metadata:jobs:status'] = 'Whether it is finished';
$string['privacy:metadata:jobs:timecreated'] = 'When it was asked for';
$string['privacy:metadata:jobs:timemodified'] = 'When it last changed';
$string['privacy:metadata:jobs:userid'] = 'Who asked for it';
$string['privacy:metadata:message'] = 'A message tells people that the work they asked for is finished.';
$string['privacy:metadata:question'] = 'Questions that are saved belong to the question bank.';
$string['privateai:generate'] = 'Have questions written and checked by AI';
$string['review'] = 'Check the written questions';
$string['review:back'] = 'Write other questions';
$string['review:category'] = 'Save in this category';
$string['review:delete'] = 'Delete this list';
$string['review:deleted'] = 'The list was deleted. Questions you saved are still in the question bank.';
$string['review:empty'] = 'No text was found in: {$a}';
$string['review:explanation'] = 'Explanation:';
$string['review:failed'] = 'The questions could not be written. Delete this and start again, or ask your administrator if it keeps happening.';
$string['review:incomplete'] = 'There was more material than could be read at once, so only the beginning of the longer texts was used.';
$string['review:intro'] = 'AI makes mistakes. Please read every question and its answers, and take the tick away from those you do not want. You can change the texts in the question bank after saving.';
$string['review:issaved'] = 'Saved';
$string['review:level'] = 'Level of question {$a}';
$string['review:missing'] = 'Only {$a->written} of {$a->wanted} questions were good enough to show. More material or fewer questions can help.';
$string['review:nothing'] = 'No question was chosen, so nothing was saved.';
$string['review:pair'] = '{$a->item} → {$a->match}';
$string['review:pick'] = 'Save question {$a}';
$string['review:progress'] = 'Written so far: {$a->written} of {$a->wanted}';
$string['review:question'] = 'Question {$a}';
$string['review:right'] = 'Right:';
$string['review:save'] = 'Save in the question bank';
$string['review:saved'] = 'Questions saved: {$a}.';
$string['review:source'] = 'From: {$a}';
$string['review:status'] = 'Save as';
$string['review:status_about'] = 'Drafts cannot be added to a quiz until you set them to ready in the question bank. For an exam that counts, have a second person check them.';
$string['review:status_draft'] = 'Draft';
$string['review:status_ready'] = 'Ready to use';
$string['review:tobank'] = 'Open the question bank';
$string['review:waiting'] = 'Your questions are being written in the background. You can leave this page. A message tells you when they are ready.';
$string['review:wrong'] = 'Wrong:';
$string['state:done'] = 'Ready to check';
$string['state:failed'] = 'Did not work';
$string['state:queued'] = 'Being written';
$string['task:cleanup'] = 'Remove old lists of written questions and old checks';
$string['task:runjob'] = 'Write or check questions';
$string['write'] = 'Write questions with AI';
$string['write:activities'] = 'Material';
$string['write:activities_help'] = 'The questions are written from the text of these activities. Without a choice, the whole course is searched for your topic.';
$string['write:activity'] = '{$a->section}: {$a->name}';
$string['write:badcount'] = 'Choose between 1 and {$a} questions altogether.';
$string['write:counts'] = 'How many questions';
$string['write:earlier'] = 'Questions written for you before';
$string['write:intro'] = 'Choose material from your course and how many questions you would like. You look at every question before anything is saved in the question bank.';
$string['write:levels'] = 'Levels of thinking';
$string['write:levels_about'] = 'The questions take turns between the levels you choose. Each question gets a tag with its level.';
$string['write:new'] = 'New questions';
$string['write:nolevels'] = 'Choose at least one level.';
$string['write:nomaterial'] = 'Choose at least one activity above, or enter a topic to search the course for.';
$string['write:questions'] = 'Questions: {$a}';
$string['write:start'] = 'Write questions';
$string['write:topic'] = 'Topic';
$string['write:topic_help'] = 'What the questions should be about, for example "how rivers shape valleys". You can leave this empty when you have chosen material.';
$string['write:wholecourse'] = 'Whole course';
