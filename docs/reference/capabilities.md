<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Capabilities

| Capability | Default roles | Purpose |
| :--- | :--- | :--- |
| `local/privateai:use` | Student, teacher, editing teacher, manager | Use the assistant and study tools |
| `aiplacement/privateai:use` | Student, teacher, editing teacher, manager | Use the study buttons on an activity. Also needs `local/privateai:use` |
| `local/privateai:readprivate` | Teacher, editing teacher, manager | See private and other groups' content in answers. Grades also need `moodle/grade:viewall`, and with separate groups a group in common |
| `local/privateai:generatequiz` | Editing teacher, manager | Generate quiz questions |
| `local/privateai:buildcourse` | Editing teacher, manager | Draft sections and activities from a syllabus and add them to the course |
| `local/privateai:useteachertools` | Teacher, editing teacher, manager | Teacher tools such as missing submissions |
| `local/privateai:configure` | Editing teacher, manager | Change AI settings of a course, activity or block, and improve weak answers |
| `local/privateai:viewinsights` | Teacher, editing teacher, manager | See course insights |
| `local/privateai:answerquestions` | Teacher, editing teacher, manager | Read questions learners sent to their teachers, with names, answer them and share answers |
| `local/privateai:manage` | Manager | Manage connections, clients and the index |
| `local/privateai:breakers` | Manager | Pause AI, lock it for exams or allow grounded answers only |
| `local/privateai:missioncontrol` | Manager | Open Mission Control and X-ray: who made an AI request, its stages and timings |
| `local/aivideo:transcribe` | Editing teacher, manager | Have recordings transcribed and captioned |
| `local/aivideo:generate` | Editing teacher, manager | Create audio versions of texts, plan and make videos, write speaking exercises |
| `local/aivideo:voicelab` | Student, teacher, editing teacher, manager | Practise speaking a language |
| `local/aivideo:manage` | Manager | See, cancel and restart all audio and video jobs |
| `assignfeedback/privateai:draft` | Teacher, editing teacher, manager | Have assignment feedback, rubrics and marking guides drafted |
| `qbank/privateai:generate` | Editing teacher, manager | Have questions written for the question bank and quizzes checked |
| `block/privateai:addinstance` | Editing teacher, manager | Add the classroom block to a course |
| `block/privateai:teach` | Teacher, editing teacher, manager | See difficult questions, open exit tickets, have discussions summarised |
| `block/privateai:practise` | Student | Use the warm-up and answer exit tickets |
| `tool/privateai_workflows:manage` | Editing teacher, manager | Switch workflow recipes on, and check, post or send the drafts they prepare |
| `tool/privateai_checkup:check` | Editing teacher, manager | Check a course for mistakes, see what was found and dismiss it |
| `tool/privateai_gateway:manage` | Nobody (administrators only) | Switch the campus gateway on and manage keys of other programs |
| `tool/privateai_tune:manage` | Nobody (administrators only) | Train models with released examples, delete trainings |
| `tool/privateai_tune:approve` | Editing teacher, manager | Release examples of a course for training a model |
| `block/privateai_welcome:addinstance` | Manager | Add the welcome block to the front page or to the dashboard of everybody |
| `block/privateai_welcome:myaddinstance` | Every signed-in person | Add the welcome block to the own dashboard |
| `local/aitranslate:manage` | Editing teacher, manager | Have course texts translated, change translations and show them to learners |
| `local/paperexams:manage` | Editing teacher, manager | Prepare exams on paper, upload and sort scans |
| `local/paperexams:askreview` | Student | Ask for a second look at the own exam |
| `mod/aisimulator:addinstance` | Editing teacher, manager | Add a simulation to a course |
| `mod/aisimulator:view` | Student, teacher, editing teacher, manager | See a simulation |
| `mod/aisimulator:attempt` | Student, teacher, editing teacher, manager | Take part. Attempts of people who can grade do not count |
| `mod/aisimulator:grade` | Teacher, editing teacher, manager | Read the attempts of learners, release results and delete attempts |
| `tiny/privateai:use` | Teacher, editing teacher, manager | Use the editor tools |
| `tiny/aivideo:use` | Teacher, editing teacher, manager | Insert finished videos into texts |
