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
 * English texts.
 *
 * @package    tool_privateai_tune
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['answer'] = 'Answer the model should give';
$string['answer_help'] = 'Write it as you would answer a learner: complete, correct and in the tone you want. The model copies the style as much as the content.';
$string['base'] = 'Model to start from';
$string['base_help'] = 'Models in the folder of the Private AI Engine. A small one, up to about 4 billion parameters, needs less memory and learns a style as well.';
$string['change:open'] = 'Change the model of the site';
$string['checked'] = 'I have read both texts. They hold no name and no other detail of a person, and everybody on this site may read them.';
$string['compare'] = 'Compare before you use it';
$string['compare:about'] = 'Nobody uses the new model yet. Ask both models your test questions and read the answers side by side. A trained model can become worse at things that were not in the examples.';
$string['compare:open'] = 'Compare models';
$string['confirm:delete'] = 'Delete the training "{$a}"? The model is also deleted on the engine. A copy on your AI server stays until you delete it there, for example with "ollama rm". This cannot be undone.';
$string['confirm:licence'] = 'The licence of the model to start from allows changed versions, and I keep to its terms.';
$string['confirm:remembers'] = 'I understand that the model can repeat the examples to everybody who uses it, and that it cannot forget single examples.';
$string['courseof'] = '{$a->name} ({$a->count})';
$string['courses'] = 'Examples of these courses';
$string['deleted'] = 'The training "{$a}" was deleted.';
$string['deletedcourse'] = 'Deleted course';
$string['error:gone'] = 'This answer is no longer shared with the whole course, or it is an example already.';
$string['error:locked'] = 'Somebody else is changing this training right now. Try again in a minute.';
$string['error:name'] = 'Use 2 to 60 small letters, digits, dots, hyphens and underscores, and begin with a letter or digit.';
$string['error:nameused'] = 'There is a training with this name already.';
$string['error:noright'] = 'The person who ordered this training is no longer allowed to train models. Order it again.';
$string['error:personal'] = 'This text holds the name of a person of this course, an email address, or a phone or ID number. Take it out, because a trained model cannot forget it.';
$string['error:toofew'] = 'At least {$a->least} examples are needed. There are {$a->found} that can be used.';
$string['error:toolong'] = 'At most {$a} characters.';
$string['error:toomany'] = 'A course can have at most {$a} examples.';
$string['error:toomuch'] = 'A training takes at most {$a->most} examples, and these courses have {$a->found}. Choose fewer courses.';
$string['event:pair_changed'] = 'Training example changed';
$string['event:run_changed'] = 'Training of a model ordered or deleted';
$string['examples'] = 'Examples';
$string['examples:few'] = 'There are {$a->count} examples. A training needs at least {$a->least} different questions.';
$string['examples:none'] = 'No teacher has released examples yet. Teachers find the page "Examples for a model" in the menu of their course.';
$string['find'] = 'I have added it: look for the model';
$string['found'] = 'The model "{$a}" is on your AI server. Compare it before you use it.';
$string['install'] = 'Put it on your AI server';
$string['install:about'] = 'The model is a folder on the server of the engine. Run one of these commands there. If your AI server is another machine, copy the folder first and change the path. These steps are up to you, because the files are several gigabytes.';
$string['instruction'] = 'Instruction (optional)';
$string['instruction_help'] = 'A sentence the model reads before each example, such as "You are a friendly tutor". Leave it empty when you are not sure.';
$string['intro'] = 'Train a small model with questions and answers that teachers have checked. It learns the tone and the usual answers of your institution. For facts, course material works better: the assistant reads it, names its sources, and a change counts at once.';
$string['madefrom'] = 'From {$a->base}, with {$a->courses}. {$a->time}';
$string['name'] = 'Name of the new model';
$string['name_help'] = 'As it will appear on your AI server, for example campus-tutor.';
$string['night'] = 'Heavy work waits for the time window {$a}.';
$string['nobases'] = 'The engine can train models, but there is none in its folder. Put one there and check the connection again.';
$string['noengine'] = 'Training needs a Private AI Engine with a graphics card, some extra libraries and a folder with models. The guide for administrators explains it.';
$string['noengine:open'] = 'Open connections';
$string['notfound'] = 'There is no model "{$a}" on your AI server yet. Run the command first.';
$string['order'] = 'Train a model';
$string['ordered'] = 'The training was ordered. It starts within a few minutes, or in the time window for heavy work.';
$string['pair:add'] = 'Add an example';
$string['pairs'] = 'Examples for a model';
$string['pairs:count'] = 'This course has {$a->count} examples. A training needs at least {$a->least}, and they can come from several courses.';
$string['pairs:none'] = 'Nothing released yet.';
$string['pairs:released'] = 'Released examples';
$string['pluginname'] = 'Tuning studio';
$string['privacy:engine'] = 'Released examples are sent to the Private AI Engine for a training. It deletes them when the training ends. The model that learned them stays.';
$string['privacy:pair'] = 'Questions and answers a teacher has released for training a model. They belong to the course.';
$string['privacy:pair:answer'] = 'The answer.';
$string['privacy:pair:question'] = 'The question.';
$string['privacy:pair:timemodified'] = 'When it was released or changed.';
$string['privacy:pair:usermodified'] = 'Who released it.';
$string['privacy:run'] = 'Trainings of models.';
$string['privacy:run:instruction'] = 'What the model is told before each question.';
$string['privacy:run:name'] = 'Name of the model.';
$string['privacy:run:timecreated'] = 'When it was ordered.';
$string['privacy:run:usermodified'] = 'Who ordered it.';
$string['privateai_tune:approve'] = 'Release examples of a course for training a model';
$string['privateai_tune:manage'] = 'Train models with released examples';
$string['question'] = 'Question';
$string['released'] = 'The example was released.';
$string['report'] = 'Learned from {$a->learned} examples. {$a->held} others were held back to test it.';
$string['report:better'] = 'It fits the examples held back better than before. That is a first sign, not a proof.';
$string['report:same'] = 'It fits the examples held back no better than before. Do not use it: add more and more varied examples instead.';
$string['skipped'] = 'Examples left out because they hold a personal detail: {$a}';
$string['status:done'] = 'Finished, not on the AI server yet';
$string['status:failed'] = 'Failed';
$string['status:queued'] = 'Waiting for the engine';
$string['status:ready'] = 'On the AI server';
$string['status:waiting'] = 'Ordered';
$string['status:working'] = 'Training';
$string['suggestions'] = 'Answers you could release';
$string['suggestions:about'] = 'Teachers have shared these answers with the whole course. Read each one again before you release it.';
$string['take'] = 'Release';
$string['takeback'] = 'Take back';
$string['takenback'] = 'The example was taken back. Models that were trained with it before still know it.';
$string['task:follow'] = 'Start trainings and follow their progress';
$string['warning:order'] = 'A training needs the graphics card for minutes to hours. If the assistant runs on the same card, it is slow or does not answer in that time.';
$string['warning:pairs'] = 'What you release here can be learned by a model and repeated to everybody on this site, also outside of this course. Taking it back later does not make a trained model forget it. So release no names, no grades, no exam questions and nothing that only this course may know.';
$string['warning:studio'] = 'A trained model remembers its examples for good, and it can still be wrong. You are responsible for checking it before learners use it, and for the legal basis of the examples. In the EU, whoever changes a model may get duties of a provider under the AI Act.';
