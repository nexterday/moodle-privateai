<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Features

## Where it works in Moodle

Private AI connects to tools educators and learners already use. Items marked *(planned)* do not exist yet, see [Planned features](../reference/planned.md):

* **Assignments & Rubrics (`mod_assign`, `gradingform_rubric`):** Feedback drafts for each criterion, drafted rubrics and marking guides inside Advanced Grading, short notes of a teacher turned into feedback to check, hints for learners before they hand in, with a list of those they want to follow, and an optional list where learners say how they used AI.
* **Quizzes & Question Bank (`mod_quiz`, `qbank`):** Questions written into the question bank, a check of quizzes for level, wording, fairness and answers given away, post-quiz review coach, and automatic lockout of the assistant, simulations, speaking practice and draft hints during active quiz attempts.
* **Forums & Workshops (`mod_forum`, `mod_workshop`):** The assistant can use forum discussions as a source. Long discussions are summarised for teachers with links to the posts, and replies to open questions are drafted. A coach for peer reviews is *(planned)*.
* **Books, Pages & Lessons (`mod_book`, `mod_page`, `mod_lesson`, H5P):** Top-of-page "Listen to Chapter" audio narration, reading-level simplification, flashcard generation, and drag-and-drop syllabus-to-course/H5P builders.
* **Virtual Classrooms & External Packages (`mod_bigbluebuttonbn`, `mod_scorm`, `mod_lti`):** Automatic transcript/chapter indexing for recorded sessions and companion context files for iframe-embedded SCORM/LTI packages.
* **Course Evaluations, Glossaries & Badges (`mod_feedback`, `mod_glossary`, `mod_data`, `core_badges`)** *(planned)***:** Themes in feedback, vocabulary for glossaries, and checks of evidence for badges.

## For Students
* **Your Desk:** What is due next and this week, what an activity asks for, what is new in all courses, and how a course total comes about. All of it comes from Moodle and works without the AI server.
* **Course-Grounded Assistant Drawer:** Built to answer from materials the student has access to, with numbered source citations (with `local_aivideo` also the moment in a recording).
* **Guided Learning (Socratic Mode):** Asks the model to give hints and explanations instead of finished homework answers. A model does not always follow this.
* **Study & Retention Toolkit:** 1-click summaries, flashcards, post-quiz review coaching, and live answers about personal deadlines and grades. Points lost for late work, the grade that is still needed, days until a date and sums are calculated by Moodle, not by the model. A number in an answer opens the passage it relies on. Concept maps that learners explore idea by idea.
* **Study Buttons:** Summary, explanation, flashcards and practice questions above pages, books, files and folders, through Moodle's own AI placements (Moodle 5.0 and later).
* **Moodle App:** The assistant and the study tools in the official Moodle App. It needs a connection; course packs to use without internet are *(planned)*.
* **Welcome Block:** The next deadline, a link to the desk, the assistants of the own courses and three first steps on the dashboard.

* **Warm-Up:** Questions you got wrong in a quiz come back after 1, 3, 7, 14 and 30 days, a few each day. Works without AI, and changes no grade.
* **Ask Your Teacher:** Sends a question to the teacher when the assistant could not help.

## For Teachers
* **Visual Guardrails & Dial Controls:** Set AI personality, reading level, response length, allowed topics, daily student quotas, and exam availability windows per course, activity, or block.
* **Instructional Co-Pilot:** Moodle XML quiz generation, rubric drafts and alt text in the editor, and privacy-safe course insights showing unanswered student questions. Feedback drafts for assignments that teachers check before learners see them. Versions of a text for learners with different needs, and a course builder that turns a syllabus into a draft of sections and activities. Questions written for the question bank, and a check of the questions of a quiz.
* **Workflow Recipes:** Drafts a reply when nobody has answered a question in a forum, drafts a study sheet after a weak quiz, and checks copied courses. Teachers see a preview first and check every draft before learners get it.
* **Next Lesson:** The questions of a quiz most learners got wrong, exit tickets with up to three questions, and with a model and the engine summaries of discussions, themes in course feedback and ideas for the lesson, which can be wrong.
* **Same Answers Together:** Written answers of a quiz that are the same are shown together, and the points are given once. No AI takes part, and no points are suggested.
* **Examples for a Model:** Teachers choose which of their checked answers a model of the institution may learn. It cannot forget them, so this is for texts everybody may read.
* **Exams on Paper:** Learners write by hand on numbered sheets, teachers mark the scans next to the rubric, and learners can ask for a second look. A model can read codes and handwriting, with mistakes. It can also suggest points for a text a teacher has checked. This is off at first and was tried only with answers made on a computer.
* **Course Translation:** Pages, book chapters, descriptions of assignments and captions in other languages. Teachers compare each passage with the original before learners see it, and a changed passage falls back to the original.
* **Accessible Texts:** The check-up finds pictures without a description, headings that skip a level, vague links and tables without header cells. AI can suggest a description, and a teacher checks and saves it.
* **Course Check-up:** Finds old dates, dead links, missing files and empty sections, also without AI, and shows where to fix them. With a model and the engine it hints at rules that contradict each other.
* **Answer Once:** Similar questions of learners are shown together (with the engine). A shared answer is used by the assistant for the next learner and named as yours.
* **Improve Answers:** Lists questions with weak answers, tries a change and shows both answers side by side. Teachers decide, and can undo it. With the engine it also guesses why the answer was weak.
* **Backup & Restore Native:** Course AI settings, transcripts with captions and chapters, and audio versions travel with Moodle course backups and copies.

## For Administrators ("Mission Control")
* **Guided Setup Wizard:** Auto-detects server hardware and local Ollama ports, applies institutional presets (*K-12*, *University*, *Corporate/Vocational*, *Exam Mode*), and configures cURL security in 1 click. Every change is shown before it is made and can be undone.
* **Safe Model Change:** Compare a new model with the one in use on your own questions, let a few courses try it, switch, and go back with one click.
* **Campus Gateway:** Other programs of the institution use the same AI server, with a key each, daily limits, the privacy filter and the exam lockdown.
* **Tuning Studio:** Train a small model with examples teachers have released, on your own hardware, and compare it before anybody uses it. The training has not been run with a real model yet.
* **In-Moodle Ollama Model Manager:** Browse, download, remove, and switch curated open-source models from the Moodle UI without SSH.
* **Full Control & Instant Circuit Breakers:** Pause all AI site-wide, trigger a campus-wide Exam Lockdown, or lock every course to strict grounded-only mode with a single click, with an optional end time and one-click undo.
* **English, German and French:** All plugins come with texts in the three languages. Moodle shows them when its language pack is installed.
* **Self-Explaining Toggles:** Every setting explains *what it does*, *why you might turn it on or off*, and its *server hardware impact* in plain language.
* **Mission Control:** One home for every admin page, with the next recommended action, a live topology with response times and error rates, the breaker deck and a gap radar whose findings each come with a one-click fix.
* **Settings Studio:** Every setting in six sections, serious ones apart, with a review of all changes before anything is saved.
* **Demo Course & Model Tests:** Create a hidden sample course with one click, and compare models on your own test questions for grounded answers, right citations and speed before learners use them.
* **X-Ray Tracing & Health Checks:** Visual step-by-step request timelines, replay sandbox, health checks with fixes, and 1-click privacy-safe diagnostic bundles.
* **Privacy Filter:** Names of people in the course, e-mail addresses, phone numbers and ids in the formats you set are replaced with placeholders before a prompt reaches a chat or image model, and put back in the answer for the asker only. It misses some details, see [Security and privacy](../privacy/security.md).
* **Cluster Worker Pinning & Night-Shift Scheduling:** Pin heavy indexing, OCR, and video transcription to dedicated worker nodes, and let them wait for an off-peak window so that they slow down the chat less.
* **Text Recognition for Scans:** Scanned PDFs and photographed worksheets are read by a small Tesseract worker or the vision model and indexed like any other file.
* **Media Worker Connection:** Connect a local Whisper server for transcripts and a Kokoro or Piper server for reading aloud, the video part of the Private AI Engine for finished videos, and ComfyUI for short film clips, with a health check that says what to fix.
* **Private AI Engine (optional):** Connect a separate program for your own server that prepares requests for the model and checks its answers. **Exam questions (`qbank_privateai`), feedback drafts (`assignfeedback_privateai`), simulations (`mod_aisimulator`), the videos, chapters and speaking practice of `local_aivideo`, course translation (`local_aitranslate`), plans of the course builder and new concept maps need it**. Everything else works without it, also transcripts, captions and texts read aloud. An engine outside your network is refused until an administrator confirms the risk.
* **Research Libraries:** Import descriptions of open papers from EPFL, ETH Zurich or any library with OAI-PMH, by collection, topic, year, language and licence. Teachers approve the papers that may answer in their course.
