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
 * English strings of the course translation.
 *
 * @package    local_aitranslate
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['aitranslate:manage'] = 'Translate course material and show translations to learners';
$string['approved'] = 'Learners can read this translation now.';
$string['client:about'] = 'Translates pages, books and descriptions of assignments. A teacher checks every translation before learners see it.';
$string['deleted'] = 'The translation is deleted.';
$string['edit'] = 'Check the translation';
$string['edit:approve'] = 'Show to learners';
$string['edit:back'] = 'All texts';
$string['edit:compared'] = 'I have compared the translation with the original.';
$string['edit:delete'] = 'Delete this translation';
$string['edit:doubtful'] = 'Passages to look at first: {$a}.';
$string['edit:marks'] = 'Marks such as &lt;1&gt;words&lt;/1&gt; stand for links or bold words, and &lt;2/&gt; for a formula, a picture or code. Keep each of them once and move them to where they belong.';
$string['edit:new'] = 'New or changed. Learners see the original.';
$string['edit:notshown'] = 'Learners do not see this translation.';
$string['edit:open'] = 'Passages without a translation: {$a}. Learners see them in the original.';
$string['edit:passage'] = 'Translation of passage {$a}';
$string['edit:preview'] = 'Preview';
$string['edit:save'] = 'Save the draft';
$string['edit:shown'] = 'Learners can read this translation.';
$string['edit:translate'] = 'Save and translate what is missing';
$string['edit:unseen'] = 'Learners still see the earlier version until you choose "Show to learners".';
$string['edit:warning'] = 'AI translations can sound right and still say something else. Look closely at instructions, dates, negations and technical terms. If you do not speak the language, ask somebody who does before you show it to learners.';
$string['edit:withdraw'] = 'Hide from learners';
$string['error:compare'] = 'Your changes are saved. To show the translation to learners, confirm that you have compared it with the original.';
$string['error:gone'] = 'This translation is not available.';
$string['event:shown'] = 'Translation shown to learners';
$string['event:withdrawn'] = 'Translation hidden from learners';
$string['index:about'] = 'AI translates, you check. Learners see a translation only after you have approved it, and can always go back to the original. Quiz questions are left out, because a small error can change the right answer.';
$string['index:ask'] = 'Translate the chosen texts';
$string['index:check'] = 'Check';
$string['index:none'] = 'There is no page, book or assignment in this course.';
$string['index:original'] = 'Original';
$string['index:show'] = 'List the texts';
$string['index:solve'] = 'Solve this';
$string['index:unchecked'] = 'Nobody who speaks {$a} has checked how well the models write it. Small models make more mistakes in languages other than English. Read everything before you show it to learners.';
$string['language'] = 'Translate into';
$string['message:finished'] = 'Translations into {$a->language} are ready';
$string['message:finished_body'] = 'The translations into {$a->language} for "{$a->course}" are ready. Please check them. Learners do not see them yet.';
$string['messageprovider:finished'] = 'Translations are ready to be checked';
$string['notes'] = 'Wishes for the translation';
$string['notes:help'] = 'For example how to address learners, or how to translate a term. Leave it empty if you have none.';
$string['nothingqueued'] = 'There was nothing to translate.';
$string['off'] = 'Private AI is not available for teachers here.';
$string['offer'] = 'This text is also available in other languages, translated with AI and checked by a teacher:';
$string['pluginname'] = 'Private AI course translation';
$string['privacy:item'] = 'Translations of course material';
$string['privacy:item:approvedby'] = 'Teacher who showed it to learners';
$string['privacy:item:timeapproved'] = 'When it was shown to learners';
$string['privacy:item:timecreated'] = 'When it was asked for';
$string['privacy:item:userid'] = 'Teacher who asked for it';
$string['problem:figures'] = 'A number is different or missing.';
$string['problem:length'] = 'Much shorter or longer than the original.';
$string['problem:marks'] = 'A mark is missing or there twice, so a link, formula or picture is not where it belongs.';
$string['problem:missing'] = 'The model gave no translation.';
$string['problem:mixed'] = 'Several alphabets are mixed.';
$string['problem:same'] = 'Not translated.';
$string['problem:terms'] = 'A term of the course glossary was translated, so Moodle does not link it.';
$string['problem:toolong'] = 'Too long for one request. Divide the paragraph in the original, or translate it yourself.';
$string['queued'] = 'Texts to be translated: {$a}. This happens in the background. You get a message.';
$string['saved'] = 'The draft is saved. Learners do not see your changes yet.';
$string['status:draft'] = 'Ready for you to check.';
$string['status:empty'] = 'Nothing to translate.';
$string['status:failed'] = 'It did not work: {$a}';
$string['status:multilang'] = 'Already holds several languages for the multi-language filter. Add the translation there.';
$string['status:none'] = 'Not translated.';
$string['status:open'] = 'Passages without a translation: {$a}.';
$string['status:queued'] = 'Waiting for its translation.';
$string['status:shown'] = 'Learners can read it.';
$string['task:translate'] = 'Translate course material';
$string['translations'] = 'Translations';
$string['view:draft'] = 'This is a draft. Learners do not see it like this.';
$string['view:mixed'] = 'Passages with a line at the side are shown in the original, because their translation has not been checked yet.';
$string['view:next'] = 'Next chapter';
$string['view:note'] = 'Translated with AI and checked by a teacher. If anything is unclear, the original counts.';
$string['view:original'] = 'Show the original';
$string['view:previous'] = 'Previous chapter';
$string['withdrawn'] = 'Learners no longer see this translation. The draft is still here.';
