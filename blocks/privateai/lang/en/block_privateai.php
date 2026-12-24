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
 * Texts of the classroom block.
 *
 * @package    block_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['back'] = 'Back to the course';
$string['cachedef_texts'] = 'What a model wrote, for a day';
$string['cachedef_waiting'] = 'Questions in the warm-up of each learner';
$string['client:about'] = 'Suggests ideas for the next lesson, summarises discussions, finds themes in feedback and drafts exit tickets for teachers.';
$string['discussion:short'] = 'There are not enough posts with text.';
$string['discussions'] = 'Summarise a discussion';
$string['discussions:about'] = 'Discussions you may read with at least {$a} posts, the newest first. Names of the people who wrote are taken out before the posts go to the AI server of this site. Private replies are left out.';
$string['discussions:ask'] = 'Summarise';
$string['discussions:name'] = 'Summarise {$a}';
$string['discussions:none'] = 'There is no long discussion in this course yet.';
$string['discussions:posts'] = '{$a} posts';
$string['draft'] = 'Have the questions drafted';
$string['draft:about'] = 'AI writes three questions about an activity and fills in the form below. What stands there is replaced. AI often marks a wrong answer as right, so check every question.';
$string['draft:ask'] = 'Draft the questions';
$string['draft:material'] = 'About';
$string['draft:ready'] = 'The draft is in the form. Check every question and which answer is marked as right.';
$string['draft:topic'] = 'Topic (optional)';
$string['event:ticket_answered'] = 'Exit ticket answered';
$string['event:ticket_closed'] = 'Exit ticket closed';
$string['event:ticket_deleted'] = 'Exit ticket deleted';
$string['event:ticket_opened'] = 'Exit ticket opened';
$string['ideas'] = 'Ideas for the lesson';
$string['ideas:ask'] = 'Suggest ideas';
$string['ideas:figures'] = 'These numbers are not in the question. AI often calculates wrongly, so check them:';
$string['ideas:idea'] = 'Idea:';
$string['ideas:warning'] = 'AI does not know why learners chose an answer, so the reasons are guesses. Ideas can hold mistakes, also in numbers. Check them before the lesson.';
$string['lesson'] = 'Prepare the next lesson';
$string['lesson:about'] = 'The questions of a quiz that most learners got wrong. Moodle counts the last finished attempt of each learner. Essays are left out.';
$string['lesson:difficult'] = 'Most difficult for {$a} learners';
$string['lesson:noquizzes'] = 'There is no quiz here whose results you may see.';
$string['lesson:nothing'] = 'No question was difficult for many learners.';
$string['lesson:quiz'] = 'Quiz';
$string['lesson:show'] = 'Show';
$string['lesson:statistics'] = 'Statistics of the quiz';
$string['lesson:toofew'] = '{$a->learners} learners have finished this quiz. At least {$a->least} are needed, because fewer say little about a class.';
$string['noanswer'] = 'The model gave no usable answer. Try again.';
$string['obstacle'] = '{$a}';
$string['off'] = 'The teaching tools of Private AI are switched off here.';
$string['often'] = 'Most frequent wrong answer ({$a} times)';
$string['opinions'] = 'What people say in feedback';
$string['opinions:about'] = 'Questions with free answers from the feedback activities of this course, with at least {$a} answers. AI sorts the answers by theme, so that you see what many people mention.';
$string['opinions:none'] = 'No question in a feedback activity has enough written answers yet.';
$string['pluginname'] = 'Private AI classroom';
$string['privacy:answer'] = 'What learners answered on exit tickets. Teachers only see how many chose each answer.';
$string['privacy:answer:choices'] = 'Numbers of the chosen answers';
$string['privacy:answer:timecreated'] = 'When it was answered';
$string['privacy:card'] = 'When a learner sees a question of the warm-up again';
$string['privacy:card:questionid'] = 'The question';
$string['privacy:card:step'] = 'How often in a row the learner knew it';
$string['privacy:card:timedue'] = 'When it comes back';
$string['privacy:card:timemodified'] = 'When the learner looked at it last';
$string['privacy:ticket'] = 'Exit tickets of teachers';
$string['privacy:ticket:questions'] = 'The questions';
$string['privacy:ticket:timecreated'] = 'When it was opened';
$string['privacy:ticket:title'] = 'The title';
$string['privacy:ticket:userid'] = 'Who opened it';
$string['privacy:userid'] = 'The learner';
$string['privateai:addinstance'] = 'Add the block Private AI classroom';
$string['privateai:practise'] = 'Use the warm-up and answer exit tickets';
$string['privateai:teach'] = 'Prepare lessons, open exit tickets and have discussions and feedback summarised';
$string['ready'] = 'Ready.';
$string['reload'] = 'Reload';
$string['right'] = 'Right answer';
$string['setup'] = 'Set this up';
$string['summary:cut'] = 'Only the first {$a->read} of {$a->total} posts were read.';
$string['summary:disagreements'] = 'Where opinions differ';
$string['summary:figures'] = 'These figures are not in the posts:';
$string['summary:open'] = 'Questions without a reply';
$string['summary:points'] = 'What was said';
$string['summary:post'] = 'Post {$a}';
$string['summary:warning'] = 'AI can leave out or mix up what was said, and it does not notice when a post is wrong. Open the posts before you rely on it.';
$string['themes:ask'] = 'Find themes';
$string['themes:count'] = 'Answers: {$a}';
$string['themes:cut'] = 'Only {$a->read} of {$a->total} answers were read.';
$string['themes:figures'] = 'These figures are not in the answers:';
$string['themes:good'] = 'What people are happy with';
$string['themes:improve'] = 'What people want changed';
$string['themes:name'] = 'Find themes in the answers to: {$a}';
$string['themes:read'] = 'Read the answers';
$string['themes:rest'] = 'Read these too. AI found no theme in them';
$string['themes:toofew'] = 'At least {$a} written answers are needed.';
$string['themes:warning'] = 'AI can put an answer under the wrong theme, so the numbers are rough. It does not tell you when somebody needs help or insults somebody. Read the answers yourself, above all before you decide something about a person.';
$string['ticket'] = 'Exit ticket';
$string['ticket:about'] = 'Your teacher sees how many people chose each answer, and not who. This gives no grade.';
$string['ticket:answer'] = 'Answer: {$a}';
$string['ticket:answers'] = 'Answers: {$a}.';
$string['ticket:close'] = 'Close now';
$string['ticket:closed'] = 'Closed on {$a}.';
$string['ticket:closes'] = 'Open until {$a}.';
$string['ticket:default'] = 'Exit ticket {$a}';
$string['ticket:delete'] = 'Delete with all answers';
$string['ticket:deleted'] = 'The exit ticket was deleted.';
$string['ticket:group'] = 'For';
$string['ticket:isclosed'] = 'Closed';
$string['ticket:isopen'] = 'Open';
$string['ticket:late'] = 'This answer does not count. The ticket is closed, or you have answered before.';
$string['ticket:new'] = 'New exit ticket';
$string['ticket:nogroup'] = 'You are in no group of this course, so you cannot open an exit ticket.';
$string['ticket:nomaterial'] = 'This activity has no text AI can read. Choose another one.';
$string['ticket:norightoption'] = 'This answer is empty.';
$string['ticket:open'] = 'Open for learners';
$string['ticket:option'] = 'Answer {$a}';
$string['ticket:options'] = 'Write at least two different answers.';
$string['ticket:over'] = 'This exit ticket is closed.';
$string['ticket:question'] = 'Question {$a}';
$string['ticket:right'] = 'The right one is';
$string['ticket:seconds'] = 'Open for';
$string['ticket:send'] = 'Send';
$string['ticket:tell'] = 'Learners find it in the block on the course page. Reload this page to see new answers.';
$string['ticket:text'] = 'Question';
$string['ticket:thanks'] = 'Thank you. Your answer counts.';
$string['ticket:title'] = 'Title';
$string['ticket:toofew'] = 'You see the results once {$a} learners have answered. With fewer, you could tell who it was.';
$string['ticket:wait'] = 'You see the right answers when the ticket closes: {$a}.';
$string['ticket:yours'] = 'Your answer';
$string['tickets'] = 'Exit tickets';
$string['tickets:about'] = 'Up to three questions at the end of a lesson, to see what was understood. You see how many learners chose each answer, and not who.';
$string['tickets:all'] = 'All exit tickets';
$string['tickets:none'] = 'There are no exit tickets yet.';
$string['title'] = 'Learn and teach';
$string['warmup'] = 'Warm-up';
$string['warmup:about'] = 'These are questions you got wrong in a quiz. They come back after some days, and later when you know them.';
$string['warmup:attempt'] = 'See the question in your attempt';
$string['warmup:busy'] = 'You are in the middle of a quiz. Finish it first, then the warm-up is open again.';
$string['warmup:done'] = 'Done for today. Well done!';
$string['warmup:knew'] = 'I knew it';
$string['warmup:left'] = 'Questions today: {$a}';
$string['warmup:none'] = 'No question waits for you today.';
$string['warmup:notyet'] = 'Not yet';
$string['warmup:options'] = 'Choose from:';
$string['warmup:private'] = 'Your teachers do not see how you do here, and it changes no grade. Pictures and tables are only shown in your attempt.';
$string['warmup:show'] = 'Show the answer';
$string['warmup:start'] = 'Start the warm-up';
$string['warmup:think'] = 'Think of the answer first, then look.';
$string['warmup:waiting'] = 'Questions for a short warm-up: {$a}';
$string['warmup:yours'] = 'What you answered in the quiz';
$string['working'] = 'AI is working. This can take a minute.';
$string['wrong'] = 'Wrong: {$a->count} of {$a->of} ({$a->percent} %)';
