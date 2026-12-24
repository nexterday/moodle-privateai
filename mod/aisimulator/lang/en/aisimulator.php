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
 * English strings for mod_aisimulator.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['aisimulator:addinstance'] = 'Add a new simulation';
$string['aisimulator:attempt'] = 'Take part in a simulation';
$string['aisimulator:grade'] = 'Read and grade attempts in a simulation';
$string['aisimulator:view'] = 'View a simulation';
$string['attempt'] = 'Attempt';
$string['attempt:again'] = 'Start another attempt';
$string['attempt:aloud'] = 'Read answers aloud';
$string['attempt:back'] = 'Back to the start page';
$string['attempt:continue'] = 'Continue';
$string['attempt:conversation'] = 'Conversation';
$string['attempt:discard'] = 'Discard';
$string['attempt:entriesleft'] = 'Entries left: {$a}.';
$string['attempt:entry'] = 'New entry';
$string['attempt:logbook'] = 'Your logbook';
$string['attempt:microphonerefused'] = 'The microphone is not available. Allow it in your browser, or type instead.';
$string['attempt:nojs'] = 'Please switch on JavaScript in your browser to take part.';
$string['attempt:nomicrophone'] = 'Your browser cannot record here, so please type.';
$string['attempt:number'] = 'Attempt {$a}';
$string['attempt:over'] = 'That was all. Hand your attempt in to get feedback.';
$string['attempt:preview'] = 'You are trying the simulation out. This does not count for grades or completion, and only you can see it.';
$string['attempt:record'] = 'Speak';
$string['attempt:record_about'] = 'At most {$a} seconds. Your recording is deleted as soon as it is written down.';
$string['attempt:recording'] = 'We are listening. Choose Send when you have finished.';
$string['attempt:save'] = 'Save entry';
$string['attempt:send'] = 'Send';
$string['attempt:start'] = 'Start';
$string['attempt:stop'] = 'Send';
$string['attempt:submit'] = 'Hand in';
$string['attempt:submit_confirm'] = 'Hand this attempt in? You cannot add anything afterwards.';
$string['attempt:submitted'] = 'Your attempt is handed in.';
$string['attempt:thinking'] = 'One moment ...';
$string['attempt:try'] = 'Try it out';
$string['attempt:type'] = 'Type what you want to say';
$string['attempt:waiting'] = 'We are preparing your feedback. You can leave this page. We send you a notification when it is there.';
$string['attempt:waiting_teacher'] = 'Your attempt is handed in. We send you a notification as soon as your teacher has released the result.';
$string['attempt:yourturn'] = 'It is your turn. Turns left: {$a}.';
$string['attempts'] = 'Attempts';
$string['calendar:closes'] = '{$a} closes';
$string['calendar:opens'] = '{$a} opens';
$string['client:about'] = 'Simulated conversations and practice logbooks, with feedback by criteria. Learners use it in the activity Simulation.';
$string['completion:entries'] = 'Times learners must speak, or entries they must write';
$string['completion:entries_detail'] = 'Speak or write an entry {$a} times';
$string['completion:entries_none'] = 'No minimum';
$string['completion:finish'] = 'Learners must hand in an attempt';
$string['completion:finish_detail'] = 'Hand in an attempt';
$string['error:busy'] = 'Your last message is still being answered. Please wait a moment.';
$string['error:cannotstart'] = 'You cannot start now. {$a}';
$string['error:dates'] = 'The end must be after the start.';
$string['error:entries'] = 'The logbook does not have that many entries.';
$string['error:full'] = 'You have used all your turns. Hand your attempt in to get feedback.';
$string['error:given'] = 'Enter a number from 0 to {$a}.';
$string['error:manycriteria'] = 'At most {$a} criteria are possible.';
$string['error:noassessment'] = 'The AI gave no usable assessment.';
$string['error:noattempt'] = 'This attempt does not exist, or it is not yours.';
$string['error:nocriteria'] = 'Enter at least one criterion.';
$string['error:noreply'] = 'There was no usable answer. Please send your message again.';
$string['error:notheard'] = 'We could not hear any words. Please try again, or type.';
$string['error:nothingsaid'] = 'Say or write something first.';
$string['error:notyourlearner'] = 'You cannot open the attempts of this person.';
$string['error:over'] = 'This attempt is handed in, or it does not exist any more.';
$string['error:points'] = 'Enter a number from 1 to {$a}.';
$string['error:recording'] = 'This recording cannot be used. Please try again, or type.';
$string['error:resting'] = 'The AI cannot answer now. {$a}';
$string['event:attempt_assessed'] = 'Attempt assessed';
$string['event:attempt_deleted'] = 'Attempt deleted';
$string['event:attempt_released'] = 'Result released';
$string['event:attempt_started'] = 'Attempt started';
$string['event:attempt_submitted'] = 'Attempt handed in';
$string['fact:ai'] = 'A computer (AI) plays the other side and prepares the feedback. It can be wrong.';
$string['fact:attempts'] = 'You have {$a} attempts.';
$string['fact:auto'] = 'The grade is prepared by AI. Ask your teacher when you think it is wrong. They can change it.';
$string['fact:entries'] = 'You can write up to {$a} entries, for example one after each working day.';
$string['fact:names'] = 'Do not write the names of patients, customers or colleagues.';
$string['fact:readers'] = 'Your teachers can read what you say and write here.';
$string['fact:teacher'] = 'Your teacher checks the feedback and decides about your grade.';
$string['fact:turns'] = 'You can speak {$a} times.';
$string['fact:voice'] = 'You can talk or type. Recordings are deleted as soon as they are written down.';
$string['form:allowvoice'] = 'Learners can speak';
$string['form:allowvoice_help'] = 'Learners can talk into their microphone and hear the answers. This needs a speech server on your site. Without one, learners type. Recordings are deleted as soon as they are written down.';
$string['form:autorelease'] = 'Results';
$string['form:autorelease_auto'] = 'Learners get them right away';
$string['form:autorelease_help'] = 'The AI suggests points and feedback for each criterion. We recommend that you check them before learners see them. When learners get results right away, you can still change them afterwards. An attempt that the AI cannot judge always waits for you.';
$string['form:autorelease_teacher'] = 'I check them first';
$string['form:briefing'] = 'What only the AI knows';
$string['form:briefing_help'] = 'Facts that learners have to find out, for example symptoms or the real reason for a complaint. Learners do not see this text, but they can learn all of it in the conversation, so do not write anything confidential.';
$string['form:critabout'] = 'What good work looks like';
$string['form:critadd'] = 'Add {no} more criteria';
$string['form:criteria'] = 'Criteria';
$string['form:criteria_about'] = 'The AI gives points and feedback for each criterion. Learners see the names of the criteria before they start. Clear a name to remove a criterion.';
$string['form:critname'] = 'Criterion';
$string['form:critpoints'] = 'Most points';
$string['form:goals'] = 'Goals';
$string['form:goals_help'] = 'What learners should achieve. They see this text before and during the attempt.';
$string['form:grademethod'] = 'Attempt that counts';
$string['form:grademethod_highest'] = 'The best one';
$string['form:grademethod_latest'] = 'The last one';
$string['form:language'] = 'Language';
$string['form:language_any'] = 'The language of the learner';
$string['form:language_help'] = 'The language the AI speaks. Choose one when learners practise a foreign language.';
$string['form:level'] = 'Language level';
$string['form:level_any'] = 'Natural speech';
$string['form:level_help'] = 'Levels of the Common European Framework of Reference for Languages. The AI chooses its words to fit the level.';
$string['form:maxattempts'] = 'Attempts allowed';
$string['form:maxturns'] = 'Length';
$string['form:maxturns_help'] = 'How often learners can speak in a conversation, or how many entries a logbook can have.';
$string['form:role'] = 'Role of the AI';
$string['form:role_help'] = 'Who the AI is and how it behaves. Learners do not see this text.';
$string['form:scene'] = 'The simulation';
$string['form:situation'] = 'Situation';
$string['form:situation_help'] = 'What learners read before they start: where they are, whom they meet and what has happened.';
$string['form:template'] = 'Template';
$string['form:template_help'] = 'A template fills in the fields below. Change them as you like. When you choose another template, your own texts stay as they are.';
$string['form:timeclose'] = 'Close';
$string['form:timeclose_help'] = 'After this time learners cannot go on. Attempts that are still open are handed in automatically.';
$string['form:timeopen'] = 'Open';
$string['form:usecourse'] = 'Use the course material';
$string['form:usecourse_help'] = 'The AI looks up fitting passages in this course and stays with their facts. In a logbook it shows learners where it found them. The course has to be indexed for this.';
$string['message:released'] = 'Your result for {$a}';
$string['message:released_body'] = 'Your result for "{$a}" is ready. Open it to read your feedback.';
$string['messageprovider:released'] = 'Result of a simulation';
$string['modulename'] = 'Simulation';
$string['modulename_help'] = 'Learners practise a conversation with a partner played by AI, for example a patient, a customer or an examiner. They type or speak, and get feedback by your criteria afterwards. You decide whether you check the results first.

The template Practice logbook is different: learners write about their working days, and a coach links each entry to the course.';
$string['modulenameplural'] = 'Simulations';
$string['none'] = 'There are no simulations in this course.';
$string['notice:closed'] = 'This simulation is closed.';
$string['notice:connections'] = 'Open the Connections page';
$string['notice:grounded'] = 'On this site, AI only answers from course material. A teacher can switch on "Use the course material" in the settings of this simulation.';
$string['notice:noattempts'] = 'You have used all your attempts.';
$string['notice:notopen'] = 'This simulation opens on {$a}.';
$string['notice:off'] = 'AI is switched off here.';
$string['notice:quiz'] = 'You have an open quiz attempt in this course. You can go on here once you have handed it in.';
$string['pluginadministration'] = 'Simulation administration';
$string['pluginname'] = 'Simulation';
$string['privacy:graded'] = 'Results released';
$string['privacy:metadata:attempts'] = 'Attempts of learners';
$string['privacy:metadata:attempts:assessment'] = 'The points and feedback suggested by AI';
$string['privacy:metadata:attempts:attempt'] = 'The number of the attempt';
$string['privacy:metadata:attempts:finalpercent'] = 'The result in percent';
$string['privacy:metadata:attempts:gradedby'] = 'The teacher who released the result';
$string['privacy:metadata:attempts:result'] = 'The points and feedback the learner got';
$string['privacy:metadata:attempts:state'] = 'How far the attempt is';
$string['privacy:metadata:attempts:timecreated'] = 'When the attempt was started';
$string['privacy:metadata:attempts:timereleased'] = 'When the result was released';
$string['privacy:metadata:attempts:timesubmitted'] = 'When the attempt was handed in';
$string['privacy:metadata:attempts:userid'] = 'The learner';
$string['privacy:metadata:grades'] = 'Results are passed on to the gradebook.';
$string['privacy:metadata:hub'] = 'What learners say and write goes to the Private AI Engine and the AI servers of the site through Private AI. Recordings are deleted after they are written down.';
$string['privacy:metadata:message'] = 'Learners get a notification when their result is ready.';
$string['privacy:metadata:turns'] = 'What was said or written in an attempt';
$string['privacy:metadata:turns:sources'] = 'The course pages an answer refers to';
$string['privacy:metadata:turns:speaker'] = 'Whether the learner or the AI said it';
$string['privacy:metadata:turns:spoken'] = 'Whether it was spoken and written down by speech recognition';
$string['privacy:metadata:turns:timecreated'] = 'When it was said';
$string['privacy:metadata:turns:turntext'] = 'The words';
$string['report:learner'] = 'Learner';
$string['report:none'] = 'There are no attempts yet.';
$string['report:open'] = 'Open attempt of {$a}:';
$string['report:submitted'] = 'Handed in';
$string['report:suggested'] = '{$a} suggested';
$string['reset:attempts'] = 'Delete all attempts';
$string['result'] = 'Result';
$string['result:bymachine'] = 'AI has prepared this result and no teacher has checked it yet. If you think it is wrong, ask your teacher.';
$string['result:next'] = 'Your next step';
$string['result:points'] = '{$a->given} of {$a->points} points';
$string['result:quote'] = 'You said';
$string['result:summary'] = 'Feedback on the whole attempt';
$string['review'] = 'Check attempt';
$string['review:about'] = 'What the simulation is about';
$string['review:again'] = 'Ask the AI again';
$string['review:assessing'] = 'The AI assesses the attempt again.';
$string['review:attempt'] = 'What was said';
$string['review:back'] = 'Back to all attempts';
$string['review:check'] = 'The form shows what the AI suggests. Learners see nothing of it until you release it.';
$string['review:delete'] = 'Delete attempt';
$string['review:delete_confirm'] = 'Delete this attempt with everything that was said and its result? This cannot be undone.';
$string['review:deleted'] = 'The attempt is deleted.';
$string['review:error'] = 'The AI could not assess this attempt.';
$string['review:incomplete'] = 'The attempt is very long. The AI has read only a part of each contribution.';
$string['review:isreleased'] = 'The learner has this result. When you save changes, they replace it.';
$string['review:open'] = 'The learner still works on this attempt.';
$string['review:points'] = 'Points (of {$a})';
$string['review:quote'] = 'The learner said';
$string['review:release'] = 'Release result';
$string['review:released'] = 'The learner can see the result now.';
$string['review:remark'] = 'Feedback';
$string['review:title'] = '{$a->learner}, attempt {$a->attempt}';
$string['review:wait'] = 'The AI is assessing this attempt. You can wait for it or grade it yourself now.';
$string['review:whole'] = 'The whole attempt';
$string['speaker:ai'] = 'AI';
$string['speaker:coach'] = 'Coach';
$string['speaker:partner'] = 'Your partner';
$string['speaker:you'] = 'You';
$string['started'] = 'Started';
$string['state'] = 'Status';
$string['state:assessed'] = 'Waits for you';
$string['state:open'] = 'In progress';
$string['state:open_learner'] = 'In progress';
$string['state:released'] = 'Released';
$string['state:released_learner'] = 'Finished';
$string['state:submitted'] = 'Being assessed';
$string['state:submitted_learner'] = 'Handed in';
$string['task:assess'] = 'Assess an attempt of a simulation';
$string['task:maintain'] = 'Hand in simulations after their end';
$string['template:customer'] = 'Upset customer';
$string['template:customer_about'] = 'A customer complains. Learners calm them down and find a solution.';
$string['template:customer_briefing'] = 'The order is a birthday present for a child. The birthday is the day after tomorrow. Say so only when the learner asks why it is urgent or shows real interest.
The order number is 48213.
The last order came with a wrong item, and nobody answered the e-mail about it.
You agree to express delivery when it is promised for tomorrow.';
$string['template:customer_criteria'] = 'Listening | Lets the customer finish, takes the annoyance seriously and does not make excuses. | 10
Finding the need | Asks questions and finds out why the delivery is urgent. | 10
Solution | Offers something concrete within the limits and does not promise what is not allowed. | 10
Closing | Sums up what was agreed and says what happens next. | 5';
$string['template:customer_goals'] = 'Calm the customer down, find out what they really need and agree on a solution you are allowed to offer.';
$string['template:customer_role'] = 'Alex Morgan, a customer who is annoyed because an order is late for the second time. At first you are short and reproachful, but never insulting. When the learner takes you seriously, apologises and becomes concrete, you calm down step by step. When they make excuses or repeat empty phrases, you get more impatient and ask for a manager.';
$string['template:customer_situation'] = 'You work in the customer service of an online shop. Alex Morgan calls because an order has not arrived. It is already the second problem with this customer. You may offer express delivery free of charge or a refund. Discounts need the consent of your manager.';
$string['template:examiner'] = 'Oral examiner';
$string['template:examiner_about'] = 'An examiner asks about the topic of your course and follows up on each answer. Enter the topic in the goals.';
$string['template:examiner_briefing'] = '';
$string['template:examiner_criteria'] = 'Knowledge | The facts are correct and the terms are used properly. | 10
Reasons | The learner explains why, not only what, and answers follow-up questions. | 10
Examples and links | The learner uses fitting examples and connects ideas. | 10';
$string['template:examiner_goals'] = 'Explain the main ideas of this course in your own words, give reasons and examples, and connect the ideas with each other.';
$string['template:examiner_role'] = 'A friendly and thorough oral examiner. You ask one question at a time. You begin with an easy one and go deeper with each answer: ask for reasons, examples, limits and counter-arguments. You never give the answer away. When an answer is wrong, ask a question that lets the learner notice it.';
$string['template:examiner_situation'] = 'You take an oral examination about this course. The examiner asks one question at a time. Explain your thinking, not only the result.';
$string['template:inspector'] = 'Safety inspector';
$string['template:inspector_about'] = 'An inspector visits a workshop and asks learners to explain how they work safely.';
$string['template:inspector_briefing'] = 'On the way in, you noticed three things: a cable lies across the walkway, a protective cover leans against the wall next to its machine, and the fire extinguisher is behind a pallet. Bring up one after the other during the talk and ask what the learner would do about it.';
$string['template:inspector_criteria'] = 'Risks | Names the real risks of the task and who could get hurt. | 10
Safety measures | Describes suitable measures in the right order and explains why they matter. | 10
Reaction to problems | Puts immediate safety first, then removes the cause and informs the right person. | 10
Clear explanation | Speaks precisely and uses the correct names of tools and equipment. | 5';
$string['template:inspector_goals'] = 'Describe how you work safely, name the risks and explain what protects you and others. React sensibly to problems the inspector points out.';
$string['template:inspector_role'] = 'An experienced safety inspector on a visit to a workshop. You are matter-of-fact and fair. You ask the learner to describe what they do step by step. You ask why each safety measure matters and what they would do if something went wrong. You do not accept vague answers such as "I am careful".';
$string['template:inspector_situation'] = 'You work in a workshop with machines. A safety inspector visits today and wants to know from you how you prepare, use and clean your workplace. Choose a machine or a task you know.';
$string['template:language'] = 'Language partner';
$string['template:language_about'] = 'Everyday conversation in a foreign language. Choose the language and the level under "Show more".';
$string['template:language_briefing'] = 'You live in the city, work in a bakery and like cycling. You can recommend a cheap restaurant near the station and a market on Saturday.';
$string['template:language_criteria'] = 'Being understood | The messages are clear, also with mistakes. | 10
Keeping the conversation going | Reacts to what is said and asks questions. | 10
Vocabulary | Uses words that fit the topic and the level. | 10
Grammar | Uses the structures of the level mostly correctly. | 10';
$string['template:language_goals'] = 'Introduce yourself, keep the conversation going with your own questions, and find out what you can do in the city.';
$string['template:language_role'] = 'A friendly person of the same age who sits next to the learner on a train. You are curious, tell a little about yourself and ask simple questions. When you do not understand something, you ask as people do.';
$string['template:language_situation'] = 'You are on a train to a city you do not know yet. The person next to you starts a conversation.';
$string['template:logbook'] = 'Practice logbook';
$string['template:logbook_about'] = 'Learners write about their working days for weeks. A coach answers each entry and links it to your course.';
$string['template:logbook_briefing'] = '';
$string['template:logbook_criteria'] = 'Description | Entries are regular and concrete enough to picture the work. | 10
Link to the theory | Uses ideas from the course to explain what happened. | 10
Reflection | Names what was difficult, why it was, and what to do differently. | 10
Development | Later entries take up earlier ones and show progress. | 10';
$string['template:logbook_goals'] = 'Connect your daily work with what you have learned in the course, and think about how you develop.';
$string['template:logbook_role'] = 'An encouraging coach for practical training who knows the theory of the course.';
$string['template:logbook_situation'] = 'You are on a placement. After each working day, write down what you did, what went well, what was difficult and what you would do differently. A coach answers and shows you where the course fits in.';
$string['template:own'] = 'Empty';
$string['template:own_about'] = 'Nothing is filled in. Describe your own simulation.';
$string['template:own_criteria'] = 'Goals reached | The learner achieves the goals of the simulation. | 10';
$string['template:patient'] = 'Simulated patient';
$string['template:patient_about'] = 'Learners take a medical history. The patient tells important facts only when they are asked.';
$string['template:patient_briefing'] = 'Pressure in the chest since 7 in the morning, when she carried boxes. It got better when she sat down and came back on the stairs.
It spreads into the left arm. She only mentions this when asked where it hurts or whether it spreads.
She takes tablets for high blood pressure but often forgets them.
Her father died of a heart attack at 60. This frightens her. She only says so when asked about her family or her worries.
She smokes ten cigarettes a day and is a bit ashamed of it.
No allergies.';
$string['template:patient_criteria'] = 'Asking questions | Starts with open questions and then asks precisely about the symptoms: since when, where, how strong, what makes it better or worse. | 10
Important facts | Finds out that the pain spreads, and about blood pressure, medicines, smoking and the family. | 10
Empathy | Listens, uses plain words and responds to her fear. | 10
Safety | Notices that this is urgent and says clearly what happens next. | 10';
$string['template:patient_goals'] = 'Find out what is wrong and how urgent it is. Ask about the symptoms, earlier illnesses, medicines and the family. Take her worries seriously. Tell her what happens next.';
$string['template:patient_role'] = 'Maria Weber, 58, a shop assistant. You are worried but polite. You use everyday words and do not know medical terms. You answer what you are asked and do not list everything at once. When the learner listens and shows understanding, you relax and tell more. When they use jargon, you ask what it means.';
$string['template:patient_situation'] = 'You work in a family practice. Maria Weber, 58, has come without an appointment because she has not felt well since this morning. You have a few minutes to find out what is wrong before the doctor comes.';
$string['turn:listen'] = 'Listen';
$string['turn:spoken'] = 'spoken';
$string['view:criteria'] = 'What counts';
$string['view:facts'] = 'Good to know';
$string['view:nonewaiting'] = 'No attempts wait for you.';
$string['view:points'] = 'up to {$a} points';
$string['view:report'] = 'Show all attempts';
$string['view:waiting'] = 'Attempts that wait for you: {$a}.';
$string['view:yours'] = 'Your attempts';
