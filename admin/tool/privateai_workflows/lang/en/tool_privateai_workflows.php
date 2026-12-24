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
 * Language strings of the workflow recipes.
 *
 * @package    tool_privateai_workflows
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['about:copy'] = 'When somebody makes a new course from this one, the course check-up looks for old dates, dead links and missing files in the copy and tells its teachers. This needs no AI.';
$string['about:reply'] = 'When nobody has replied to a new topic in a forum, AI drafts a reply from the material of the course. You check it and post it under your name.';
$string['about:sheet'] = 'When the grade of a learner in a quiz is low, AI drafts a study sheet about the questions that went wrong. You check it and send it to the learner.';
$string['allowed'] = 'Allowed recipes';
$string['allowed_desc'] = 'Teachers can switch on only these. The recipe for study sheets looks at grades of learners. Check whether your rules on data protection allow that, and tell learners about it.';
$string['allquizzes'] = 'All quizzes';
$string['anyquiz'] = 'any quiz';
$string['blank:hours'] = 'Hours without a reply';
$string['blank:hours_help'] = 'From 1 to 336 hours. Weekends count too.';
$string['blank:limit'] = 'At most a day';
$string['blank:limit_help'] = 'The recipe prepares no more than this within 24 hours. The rest waits until the next day. You get at most three messages a day, however many drafts there are.';
$string['blank:percent'] = 'Grade below (percent)';
$string['blank:percent_help'] = 'Percent of the highest grade of the quiz. The grade is the one Moodle works out from all attempts. Quizzes that still have to be marked by hand count when their grade is there.';
$string['blank:quiz'] = 'Quiz';
$string['blank:quiz_help'] = 'Choose one quiz, or all quizzes of the course.';
$string['change'] = 'Change';
$string['check'] = 'Check';
$string['checkname'] = 'Check: {$a}';
$string['client:about'] = 'Prepares drafts for teachers when something happens in a course.';
$string['dismiss'] = 'Throw away';
$string['dismissed'] = 'The draft was thrown away.';
$string['draft:reply'] = 'Reply';
$string['draft:sheet'] = 'Study sheet';
$string['drafts'] = 'Waiting for you';
$string['error:activityhidden'] = 'The learner cannot open this activity at the moment.';
$string['error:done'] = 'This draft was handled already.';
$string['error:empty'] = 'There is no text yet.';
$string['error:gradehidden'] = 'The learner may not see the grade of this quiz yet, and a study sheet would reveal it. Try again when the review options of the quiz and the gradebook show the grade.';
$string['error:hold'] = 'This cannot be sent now. {$a}';
$string['error:left'] = 'The learner is no longer active in this course, or the activity is gone.';
$string['error:nosheet'] = 'This study sheet is not available.';
$string['error:notposted'] = 'The reply could not be posted. {$a}';
$string['error:range'] = 'Please enter a number from {$a->least} to {$a->most}.';
$string['error:recipe'] = 'This recipe does not exist.';
$string['event:draft_dismissed'] = 'Draft of a workflow recipe thrown away';
$string['event:draft_released'] = 'Draft of a workflow recipe posted or sent';
$string['event:recipe_switched'] = 'Workflow recipe switched on or off';
$string['evidence'] = 'What the draft is based on';
$string['exercise'] = 'This looks like an exercise. The draft may give the solution away.';
$string['failedabout'] = 'No draft could be written. You can write one yourself, or throw this away.';
$string['history'] = 'What was done';
$string['intro'] = 'A recipe watches the course for you and prepares something. Nothing reaches a learner before a teacher has read it.';
$string['keepdays'] = 'Keep for days';
$string['keepdays_desc'] = 'Drafts and study sheets are deleted after this time, at least 30 days. Replies in forums stay there.';
$string['message:copy'] = 'The copied course {$a->course} was checked';
$string['message:copy_body'] = 'The course check-up looked at {$a->course} for old dates, dead links and missing files. Places to look at: {$a->count}. Links to other websites are checked a little later.';
$string['message:copy_link'] = 'Open the check-up';
$string['message:ready'] = 'Drafts wait for you in {$a->course}';
$string['message:ready_body'] = 'Drafts that wait for you in {$a->course}: {$a->count}. Nothing is posted or sent before you check it.';
$string['message:ready_link'] = 'Check the drafts';
$string['message:sheet'] = 'A study sheet for you: {$a->quiz}';
$string['message:sheet_body'] = 'Your teacher in {$a->course} sent you a study sheet about {$a->quiz}.';
$string['message:sheet_link'] = 'Read the study sheet';
$string['messageprovider:ready'] = 'Drafts of workflow recipes that wait for you';
$string['messageprovider:sheet'] = 'Study sheets from your teacher';
$string['missing'] = 'There is no draft, because the material does not seem to answer this. You can write a reply yourself.';
$string['nocheckup'] = 'The plugin for the course check-up is not installed.';
$string['nodrafts'] = 'No drafts wait for you.';
$string['nomaterial'] = 'Nothing about it was found in the material this learner may see.';
$string['noquestions'] = 'No question of the last attempt was clearly wrong.';
$string['notactive'] = 'Off';
$string['notallowed'] = 'Administrators do not allow this recipe.';
$string['note'] = 'Note about AI';
$string['note:add'] = 'Say that AI drafted this';
$string['note:text'] = 'Drafted with AI and checked by a teacher.';
$string['note_help'] = 'Adds one sentence, so that readers know how the text was made.';
$string['off'] = 'AI for teachers is switched off here, so this recipe prepares nothing.';
$string['on'] = 'On';
$string['opentopic'] = 'Open the topic';
$string['outdated:reply'] = 'Somebody has replied in the meantime. Look at the topic first.';
$string['outdated:sheet'] = 'The grade of the learner is no longer below your limit.';
$string['ownerleft'] = 'This recipe was switched off, because the person who had switched it on can no longer use recipes in this course.';
$string['paused'] = 'Pause all recipes';
$string['paused_desc'] = 'No recipe does anything anywhere on the site. Drafts that are ready stay, and teachers can still post or send them.';
$string['pausednow'] = 'Administrators have paused all recipes on this site.';
$string['pluginname'] = 'Workflow recipes';
$string['preview'] = 'Preview';
$string['preview:about'] = 'The preview uses the same search as the recipe. Nothing is prepared or sent. The next week can be different.';
$string['preview:busiest'] = 'Most on one day: {$a}.';
$string['preview:count'] = 'In the last seven days: {$a}';
$string['preview:more'] = 'And {$a} more.';
$string['preview:toomany'] = 'Your limit is {$a}, so some would have waited until the next day.';
$string['privacy:item'] = 'What recipes found and prepared';
$string['privacy:item:content'] = 'The draft or the study sheet';
$string['privacy:item:doneby'] = 'Teacher who posted, sent or threw it away';
$string['privacy:item:label'] = 'Topic in the forum or name of the quiz';
$string['privacy:item:timecreated'] = 'When it was found';
$string['privacy:item:userid'] = 'Learner it is about';
$string['privacy:rule'] = 'Recipes that were switched on in a course';
$string['privacy:rule:timeactive'] = 'When it was switched on';
$string['privacy:rule:userid'] = 'Who switched it on';
$string['privateai_workflows:manage'] = 'Use workflow recipes';
$string['recipe:copy'] = 'Check copied courses';
$string['recipe:reply'] = 'Reply to unanswered questions';
$string['recipe:sheet'] = 'Study sheet after a weak quiz';
$string['recipes'] = 'Workflow recipes';
$string['release:reply'] = 'Post the reply';
$string['release:sheet'] = 'Send to the learner';
$string['released:reply'] = 'The reply was posted.';
$string['released:sheet'] = 'The study sheet was sent.';
$string['reply:subject'] = 'Re: {$a}';
$string['review:reply'] = 'Check a reply';
$string['review:sheet'] = 'Check a study sheet';
$string['sentence:copy'] = 'When a course is made from this one, the copy is checked. At most <strong>{$a->limit}</strong> a day.';
$string['sentence:reply'] = 'When a topic of a learner has no reply after <strong>{$a->hours} hours</strong>, a draft is prepared. At most <strong>{$a->limit}</strong> a day.';
$string['sentence:sheet'] = 'When the grade in <strong>{$a->quiz}</strong> is below <strong>{$a->percent} %</strong>, a study sheet is prepared. At most <strong>{$a->limit}</strong> a day.';
$string['setup'] = 'Set it up';
$string['setupname'] = 'Set up: {$a}';
$string['setuprecipe'] = 'Set up';
$string['sheet'] = 'Study sheet';
$string['sheet:intro'] = 'Your teacher sent you this to help you study. Only you and the teachers of this course can read it.';
$string['sheet:points'] = 'Key points';
$string['sheet:practice'] = 'Think about it';
$string['sheet:sources'] = 'Read more';
$string['sheet:terms'] = 'Terms';
$string['sheet:title'] = 'Study sheet: {$a}';
$string['somebody'] = 'Somebody who is no longer here';
$string['state:dismissed'] = 'Thrown away';
$string['state:done_copy'] = 'Checked';
$string['state:done_reply'] = 'Posted';
$string['state:done_sheet'] = 'Sent';
$string['state:dropped'] = 'No longer needed';
$string['state:failed'] = 'Failed';
$string['state:ready'] = 'Waits for you';
$string['switchedoff'] = 'The recipe is off. Drafts that are ready stay.';
$string['switchedon'] = 'The recipe is on. It looks only at what happens from now on.';
$string['switchedonby'] = 'Switched on by {$a}.';
$string['switchoff'] = 'Switch off';
$string['switchoffname'] = 'Switch off: {$a}';
$string['switchon'] = 'Save and switch on';
$string['task:prepare'] = 'Prepare the drafts of a workflow recipe';
$string['task:watch'] = 'Look for work for the workflow recipes';
$string['unsupported'] = 'These figures are not in the material: {$a}. Check them.';
$string['warning:reply'] = 'AI can be wrong, and learners take your reply as yours. It often copies a rule correctly and then says the wrong thing about what follows from it. Compare every draft with the material before you post it.';
$string['warning:sheet'] = 'A low grade can have many reasons, and AI knows none of them. Decide for each learner whether a sheet helps. AI can be wrong, so read the sheet first. Learners notice that you know their result, so wait until they may see it too.';
