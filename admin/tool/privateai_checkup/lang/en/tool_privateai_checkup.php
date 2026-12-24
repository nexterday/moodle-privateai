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
 * Language strings of the course check-up.
 *
 * @package    tool_privateai_checkup
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['about:afterend'] = 'This can be right, for example for a resit.';
$string['about:beforestart'] = 'These dates are often left over from an earlier course.';
$string['about:closesfirst'] = 'Learners can never take part in these activities.';
$string['about:contradiction'] = 'Learners may not know which one is true.';
$string['about:courseends'] = 'One of the two dates in the course settings is wrong.';
$string['about:deadlink'] = 'Learners get an error here, or somebody else may own the address now.';
$string['about:emptysection'] = 'Learners see the title and nothing else. Hide these sections until there is something in them.';
$string['about:headingjump'] = 'People who listen to a page jump from heading to heading. When a level is missing, they think that they missed something.';
$string['about:lostlink'] = 'These links lead to something on this site that does not exist any more.';
$string['about:missingfile'] = 'The text shows or links a file that is not there. Learners see a gap or an error.';
$string['about:noalt'] = 'Learners who cannot see these pictures hear nothing, or the name of a file. Write a description, or have AI suggest one.';
$string['about:nofile'] = 'Learners see an error when they open them.';
$string['about:noheader'] = 'In a table with header cells, a screen reader names the column of each value. Set them in the properties of the table in the editor.';
$string['about:othercourse'] = 'After a course was copied, links often still lead to the old one. Learners may not be able to open it.';
$string['about:vaguelink'] = 'Somebody who listens to a list of links hears only these words. Say in the link where it leads.';
$string['alt'] = 'Describe a picture';
$string['alt:about'] = 'A screen reader reads the description to learners who do not see the picture. It is also shown when the picture does not load.';
$string['alt:around'] = 'The text around it:';
$string['alt:back'] = 'Back to the check-up';
$string['alt:changed'] = 'Somebody changed this text in the meantime. Check the course again.';
$string['alt:decoration'] = 'This picture is only decoration, and nobody misses anything without it';
$string['alt:done'] = 'Saved in the text of the course.';
$string['alt:empty'] = 'Write a description, or tick that the picture is only decoration.';
$string['alt:gone'] = 'This picture has a description by now, or it is no longer there. Check the course again.';
$string['alt:isdecoration'] = 'Marked as decoration.';
$string['alt:noanswer'] = 'The model did not describe the picture. Try again, or write the description yourself.';
$string['alt:nopreview'] = 'This picture is on another website or too large to be shown here.';
$string['alt:off'] = 'Suggestions by AI are off here. You can write the description yourself.';
$string['alt:picture'] = 'The picture {$a}, which you are about to describe';
$string['alt:save'] = 'Save';
$string['alt:saved'] = 'Now described as: {$a}';
$string['alt:suggest'] = 'Suggest with AI';
$string['alt:text'] = 'Description';
$string['alt:tip'] = 'One or two sentences that say what the picture is there for. For a chart, name its message and the most important values.';
$string['alt:undo'] = 'Undo';
$string['alt:undone'] = 'The description was taken back.';
$string['alt:unreadable'] = 'AI cannot read this kind of picture.';
$string['alt:wait'] = 'This can take a minute. The picture goes to the AI server of this site.';
$string['alt:warning'] = 'AI can misread numbers and labels and miss what matters. Compare this text with the picture before you save it.';
$string['cachedef_links'] = 'Results of link checks';
$string['checklinks'] = 'Check links to other websites';
$string['checklinks_desc'] = 'This site opens the public web pages that teachers link to and sees whether they still exist. The other websites see the address of this server and nothing about teachers or courses. Each check-up asks at most 30 times on one website and 300 times in all, and a result counts for a day. Addresses inside your own network are never opened.';
$string['checkup'] = 'Course check-up';
$string['client:about'] = 'Finds old dates, dead links and missing files in a course without AI. With AI it hints at rules that contradict each other, and suggests descriptions of pictures.';
$string['dismiss'] = 'Dismiss';
$string['dismissed'] = 'Dismissed. It comes back only when something about it changes.';
$string['dismissedlist'] = 'Dismissed: {$a}';
$string['dismissname'] = 'Dismiss: {$a}';
$string['error:running'] = 'A check-up of this course is still running.';
$string['event:checkup_run'] = 'Course checked';
$string['event:finding_dismissed'] = 'Finding dismissed';
$string['event:finding_restored'] = 'Dismissed finding shown again';
$string['fix'] = 'Fix';
$string['fixname'] = 'Fix: {$a}';
$string['found:afterend'] = 'Planned for {$a->date}, but the course ends on {$a->end}.';
$string['found:beforestart'] = 'Ends on {$a->date}, but the course starts on {$a->start}.';
$string['found:closesfirst'] = 'Opens on {$a->opens}, closes on {$a->closes}.';
$string['found:courseends'] = 'Starts on {$a->start}, ends on {$a->end}.';
$string['found:deadlinkgone'] = '{$a->url}: the website says that this page does not exist.';
$string['found:deadlinknohost'] = '{$a->url}: this server finds no website with this name. Try the link yourself, because a filter in your network can be the reason.';
$string['found:emptysection'] = 'No text, and no activity that learners can see.';
$string['found:headingjump'] = '“{$a->heading}” is a heading of level {$a->to}, but the one before has level {$a->from}.';
$string['found:lostlink'] = '{$a->url}';
$string['found:missingfile'] = 'Missing file: {$a->file}';
$string['found:noalt'] = 'Picture: {$a->file}';
$string['found:nofile'] = 'No file was uploaded.';
$string['found:noheader'] = 'The table begins with “{$a->begin}”';
$string['found:othercourse'] = '{$a->url}';
$string['found:vaguelink'] = '“{$a->link}” leads to {$a->url}';
$string['hints:about'] = 'For example two dates for one deadline. The texts and documents of the course go to the AI servers of this site. This takes a few minutes.';
$string['hints:ask'] = 'Also let AI look for rules that contradict each other';
$string['hints:cut'] = 'Contradictions: AI compared a part of the texts and settings. This course has more.';
$string['hints:done'] = 'Contradictions: AI compared the texts and settings.';
$string['hints:failed'] = 'Contradictions: the search failed. Try again later, or ask your administrator.';
$string['hints:none'] = 'Contradictions: not looked for this time.';
$string['hints:off'] = 'The search for contradictions with AI is off here. All other checks work.';
$string['hints:setup'] = 'Set it up';
$string['hints:waiting'] = 'Contradictions: AI is still comparing. This usually takes a few minutes.';
$string['hints:warning'] = 'AI hints are often wrong, and some contradictions are not found. Read both places before you change anything.';
$string['intro'] = 'Looks for old dates, dead links, missing files, empty sections, and texts that are hard to use with a screen reader. Nothing in your course is changed. You decide what to fix.';
$string['links:done'] = 'Links to other websites: {$a->checked} checked, {$a->unknown} without a clear answer. Open those yourself.';
$string['links:failed'] = 'Links to other websites: the check did not finish. Try again later, or ask your administrator.';
$string['links:off'] = 'Links to other websites: not checked. The administrator switched this off.';
$string['links:waiting'] = 'Links to other websites: still being checked. This usually takes a few minutes.';
$string['nothing'] = 'Nothing found. That does not mean that everything is right.';
$string['place:course'] = 'Course settings';
$string['pluginname'] = 'Private AI course check-up';
$string['privacy:finding'] = 'What was found in courses';
$string['privacy:finding:dismissedby'] = 'Who dismissed the finding';
$string['privacy:finding:timedismissed'] = 'When it was dismissed';
$string['privacy:run'] = 'The last check-up of each course';
$string['privacy:run:timestarted'] = 'When it was started';
$string['privacy:run:userid'] = 'Who started it';
$string['privateai_checkup:check'] = 'Check a course for mistakes';
$string['reload'] = 'Reload';
$string['restore'] = 'Show again';
$string['restored'] = 'The finding is back in the list.';
$string['restorename'] = 'Show again: {$a}';
$string['results'] = 'Last check: {$a}';
$string['setting:attempts'] = 'Setting: attempts allowed: {$a}';
$string['setting:deadline'] = 'Setting: closes or is due on {$a}';
$string['setting:points'] = 'Setting: highest points: {$a}';
$string['setting:timelimit'] = 'Setting: time limit: {$a}';
$string['start'] = 'Check now';
$string['task:contradictions'] = 'Look for contradictions in a course';
$string['task:links'] = 'Check links to other websites';
$string['type:afterend'] = 'After the end of the course';
$string['type:beforestart'] = 'Ends before the course starts';
$string['type:closesfirst'] = 'Closes before it opens';
$string['type:contradiction'] = 'Rules that may contradict each other';
$string['type:courseends'] = 'The course ends before it starts';
$string['type:deadlink'] = 'Dead links';
$string['type:emptysection'] = 'Empty sections';
$string['type:headingjump'] = 'Headings that skip a level';
$string['type:lostlink'] = 'Links to deleted activities or courses';
$string['type:missingfile'] = 'Missing pictures and files';
$string['type:noalt'] = 'Pictures without a description';
$string['type:nofile'] = 'File activities without a file';
$string['type:noheader'] = 'Tables without header cells';
$string['type:othercourse'] = 'Links into another course';
$string['type:vaguelink'] = 'Links that do not say where they lead';
