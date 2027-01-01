<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Changes

All plugins of the suite share one version number and are released together.

## 3.0.0-beta7 (2027010103)

- Each plugin contains the text of the GNU General Public License in the file `LICENSE`. Until now only the zip of the whole suite had it.

## 3.0.0-beta6 (2027010102)

A test release with three additions that were tried with a real model or in the browser, but not in real courses.

**For learners**

- The welcome block links to the desk with the deadlines and news of all courses.
- Hints before handing in: learners can mark what they want to change and what does not fit. The chosen hints become a short list for the draft. Only the learner sees it.

**For teachers**

- **Turn your notes into feedback:** type a few words while you grade an assignment, and get them back as sentences to check, change and put into the form. The model does
  not read the work and does not judge it. Each sentence stands beside its note, and some that may say something else are marked. **Compare them all:** in a trial,
  `qwen2.5:7b` got 6 of 121 sentences wrong, and one of these was not marked. `qwen2.5:3b` is too small for this. Needs the Private AI Engine 0.2.0.
- Speaking exercises: with separate groups, a teacher who may not see all groups gets the number of learners in their own groups, no longer that of the whole course.

## 3.0.0-beta5 (2026123101)

A test release with what many new automatic tests found. They follow learners, teachers, managers and guests through whole days, with a model server that is off or hangs,
sessions that end, double clicks and separate groups.

**Questions and exercises**

- Generated questions: when the model left an answer empty or gave the same answer twice, the mark for the right answer could move to another one. It now stays with its text.
  A true or false question without a clear answer is left out; it became "true" before. **Please check questions generated with earlier versions before you use them for marks.**
- A star in a generated short answer no longer accepts every text.
- An empty answer of the model is reported instead of shown as a finished summary, and cards with one empty side are left out.

**Texts and lost connections**

- Texts with a "<" such as "p<0.05" are kept as typed in questions to teachers, exit tickets, remarks, reasons and topics. They were cut off at that sign or refused before.
- Pressing Enter twice sends a question once, also right after the page has opened. A double click on "Ask your teacher" opens one form.
- An answer that breaks off on its way is marked as incomplete, and a question that could not be sent stays in the field with a message.
- Simulations, speaking exercises and questions to the teacher keep the words of a learner when the session has ended or the AI server does not answer. Moodle opened the
  sign-in page before. Words typed while the partner is thinking are no longer wiped.
- A question in the text of a course can be answered again after a lost connection.
- When the Private AI Engine is off, learners read that the assistant is not available. The message spoke of the engine and the Connections page, which is now only shown to
  administrators.
- One lost request no longer ends the view of a model download.

**Rights, privacy and sources**

- Groups that exist only for messages no longer count for separate groups: in the list of missing submissions, explained grades, questions to teachers and class recordings.
- Who changed a connection last is part of the data export, and the name is removed when the account is deleted.
- A knowledge source that answers with an error message instead of a list keeps its index. The index was emptied before.

**For developers**

- `bin/test.sh` runs each kind of test with one short command, see [Contributing](CONTRIBUTING.md#running-the-tests). There are JavaScript tests now; they need only Node.
- New JavaScript module `local_privateai/session`, see [UPGRADING.md](local/privateai/UPGRADING.md).

## 3.0.0-beta4 (2026122601)

A test release with what a trial of all plugins on one site showed, together with other plugins and with courses called "A & B".

- Names with an ampersand or a "<" are shown as they are: on the course desk, in the sources of an answer, on Mission Control, in the pages about usage, gaps, grades,
  short pages, papers and translations, and in messages. Several places showed "A &amp;amp; B". Sources that were indexed earlier are corrected when they are shown.
- For developers: titles of sources are plain text in the API and the web services, see [UPGRADING.md](local/privateai/UPGRADING.md).
- **Course grades explained** escapes the names in its list of learners.
- Sources given as a range, such as [2-5], become links as well, also behind the full stop. Small models write them. The answer said before that it names no source.
- A copy of a course no longer contains the transcript of a recording when another plugin keeps a file in the same course.
- When the session has ended, the assistant says so and keeps the question. It asked to try again before, which could not help. A lost connection no longer shows the English words of the browser.
- An answer that says the same thing again and again is stopped after a few lines, and its repetitions are cut off. Small models do that at times, and a text in the course can ask
  for it. One question then kept the AI server busy for minutes. With Ollama, every answer now has an upper limit as well.
- On Moodle 5.0, the chapters of a recording stood too close together to be tapped safely on a phone.
- On Moodle 4.5, the menu of Private AI also works for people who have only one of its rights.
- The page with the AI settings of a course shows its icon for blocks again.

## 3.0.0-beta3 (2026122600)

- The caches of the course desk, the privacy filter, the welcome block and the app have a name on the page **Cache configuration** of Moodle, in English, German and
  French. Moodle showed a placeholder before.

## 3.0.0-beta2 (2026122413)

A test release that fixes what the first real use of 3.0.0-beta1 showed. For the better questions and hints, update the
[Private AI Engine](https://github.com/nexterday/privateai-engine) to 0.1.1 as well.

- **People go before background work.** While somebody waits for an answer, background work such as writing questions or drafting feedback starts no new request to the
  model, and gives up one that is running. Before, a learner could wait for minutes on a server with one model. New setting, on by default, see
  [Night-Shift and background work](docs/admin/server/night-shift.md).
- **Fewer wrong questions (engine 0.1.1).** The model answers its multiple choice and true or false questions without the key, and those it answers differently are taken
  out. Questions that hold their own answer are refused, and true and false statements are mixed.
- **Fewer false contradictions in the course check-up (engine 0.1.1).** Ranges and limits are understood, and two passages with the same values are no longer reported.
  It now also finds a date in a sentence such as "It is due on 12 June".
- The button of the assistant shows a speech bubble instead of a loudspeaker.
- The tools that build the guides are up to date.
- **All plugins in one step.** `privateai-install.php` in the release installs or updates all or some plugins from the command line, and there is a package list for
  Composer, see [Install the plugins](docs/start/install.md). Added on the day of the release, the plugins themselves did not change.

## 3.0.0-beta1 (2026122412)

A test release with everything since 1.5.2. **Use it on a test site first, and back up the database:** Moodle cannot go back to an older version. The versions 2.0.0 to 2.6.1-beta1
below were never published on their own, and what they describe is part of this release. Read [Upgrading](UPGRADING.md) before you update.

Many functions were tried only in small tests with one or two models, and some never with a real one. What is known is in [Known limitations](docs/reference/limitations.md).

- **New plugin: Campus gateway (`tool_privateai_gateway`).** Other programs of an institution use the AI server through an interface like that of OpenAI. Each gets a key with
  limits for requests, tokens, addresses and time. A pause of all AI and the exam lockdown apply, and so does the privacy filter, but it does not recognise names of people here. It is off after the installation. **Whoever
  has a key can ask the model anything,** and limits per person do not apply.
- **New plugin: Private AI in the Moodle App (`local_privateai_mobile`).** The assistant, summaries, explanations, flashcards and practice questions in the official app, with the
  same checks as in the browser.
- **New plugin: Welcome block (`block_privateai_welcome`).** First steps and the next deadline for learners, tools for teachers and the state of the last hour for administrators,
  without asking an AI server.
- **New plugin: Tuning studio (`tool_privateai_tune`).** Teachers release checked examples, and administrators have the Private AI Engine train a small model with them. Texts with
  personal details are refused, nothing is switched by itself, and the page explains how to compare the result first. **It has not been run with a real model yet.**
- **New for developers:** `api::chat()` can hand over an answer in pieces, reports why an answer ended, and uses the privacy filter for requests of programs. See the
  [API changes](local/privateai/UPGRADING.md).
- **New plugin: Study buttons (`aiplacement_privateai`).** Summary, Explain, Flashcards and Practice questions above pages, books, files and folders, through the AI placements of
  Moodle (5.0 and later). The text comes from the search index with the access of the learner, never from the browser, and results name their sources.
  It is off after the installation. Learners accept the AI usage policy of Moodle first, and the buttons do not work during a quiz attempt.
- **New plugin: Classroom block (`block_privateai`).** Learners get back questions they got wrong in a quiz, after 1, 3, 7, 14 and 30 days. Teachers see the most difficult
  questions of a quiz and open exit tickets with up to three questions, where they see numbers and no names. This needs no AI. With a model and the
  Private AI Engine, teachers also get ideas for the next lesson, summaries of discussions with links to the posts, and drafted tickets.
- **Change the model safely.** A new page compares a new model with the one in use on your test questions, lets a few courses try it, switches everywhere and goes back with one click.
  The Model Manager keeps both models until the change is finished. Private AI also notices when an AI server has another version of the model under the same name.
- **New plugin: Same answers together (`quiz_privateai`).** A quiz report that shows the same written answers together, so a teacher gives the points once. It uses no AI and
  suggests no points. Only capitals, extra spaces and a mark at the end are ignored, and teachers see every way an answer was written. Points
  are saved by the marking of the quiz itself. It works without the other plugins.
- **New: Your desk.** Learners see what is due next and this week in all their courses, what an activity asks for, what is new since their last visit and
  how a course total comes about. Nothing on it comes from a model, and it works while the AI server is down. A simple view shows only the next
  deadline and the question box. It is on after the update, can be switched off for the site, and stands above the assistant for all courses and
  in its side panel.
- **New: Explain a grade.** The parts of a course total, their weight and what each adds, as Moodle calculated them. Teachers find it in the course menu for each
  learner, with notes about settings of the gradebook that are worth a look. There is no explanation when something is hidden from the learner
  or when the parts do not give the total of Moodle.
- **Better: Questions about activities.** The assistant reads word limits, file types, dates and attempts from the settings of an activity the question names, and
  finds activities, teachers and groups. Five switches in the settings turn the parts off.
- **New: Exact source.** A number in an answer opens the passage it relies on, word for word, with a link to the activity. Below the answer, the sources it
  names come first, and the other passages the model received are folded away. An answer that names none says so. Access is checked again every
  time. Models are reminded to name their sources, which they do more often now.
- **New: Exact calculations.** Points lost for late work, the grade a learner still needs, the time between two dates and sums are calculated by Moodle
  instead of the model. The result is shown in a box above the answer, with the figures and the rule. There is no result when a number is not in the
  question or the material, or when the rule is not clear. The model still decides when to use it and can pick the wrong figures. Four
  switches in the privacy settings turn the parts off. Plugins can add their own calculations.
- **New: Ask your teacher.** Learners can send a question to their teachers when an answer did not help. Teachers answer one learner or share the
  answer with the course or a group. The assistant then uses it for similar questions and names it as a source. Shared answers hold no name of a
  learner, can have a last day and can be withdrawn. With the Private AI Engine, similar questions are shown together. It is on after the update
  and can be switched off for the site or a course.
- **New plugin: Course check-up (`tool_privateai_checkup`).** Finds old dates, dead links, missing files and empty sections in a course and shows teachers
  where to fix them. This needs no AI. With a model and the Private AI Engine it also hints at rules that contradict each other. It changes
  nothing by itself.
- **New plugin: Exams on paper (`local_paperexams`).** Prints answer sheets with a number in place of the name, sorts the scans into booklets and shows them next to the
  points, rubric or marking guide of an assignment. Learners see their scans once the points are released and can ask for a second look. An image model
  can read codes and handwriting. Everything works without AI.
- **New: Suggested points for exams on paper.** A teacher compares the text of a booklet with the scan, then a large model suggests points for each criterion with a passage and a
  reason. The teacher takes over each one alone, and learners are told. **It is off after the installation and was tried only with 24 answers made on a computer.** In the EU, clarify first
  whether you may use it.
- **New: Compare suggested points with those of the teacher.** With "Only compare", suggestions stay hidden while a teacher marks. A page then shows for each criterion how often both gave
  the same points, and every difference with the reason of the model. Points given after seeing a suggestion do not count.
- **Fixed:** When exams on paper had an AI server of their own outside the institution, the warning before sending scans looked only at the main server and stayed silent.
  **If you gave this plugin such a server, check whether scans were sent there without a confirmation.**
- **Changed:** `api::get_capabilities()` takes the name of the calling plugin, because `local` and `models` depend on the server it uses.
- **Fixed:** Suggested points of assignment feedback with a decimal, such as 1.5, were refused by the marking guide in languages with a decimal comma.
- **Changed:** PDF scans can also be read with Ghostscript, when poppler-utils and Imagick are missing.
- **New: Page texts from your material.** After a course plan was added, teachers get a list of pages with little text and assignments without a rubric. Private AI drafts
  the text of a page from files or pasted text, names what each part rests on and what is missing, and says when it copied. It needs the Private AI Engine.
- **New: Usage.** Requests, people, tokens and time by course, plugin or model, without names and questions, also as a file for a spreadsheet.
- **New: Data protection in the EU.** A guide with storage times, notes for an impact assessment and AI that helps with grades.
- **Security: The password of a pgvector database is stored encrypted.** The update encrypts the one you have. Change it afterwards, because older backups hold it as plain text.
- **Security: Servers for AI and recordings outside your network need https.** Connections you have keep working, and Mission Control warns about them.
- **Privacy: Family names such as "van der Berg" are now replaced** when they stand alone. Before, only the full name was.
- **New warnings** in Mission Control: cron does not run, privacy filter off, conversations kept for good, unprotected connection, slow answers. Learners read not to type anything
  private, and whether a server outside the institution answers.
- **Better with a screen reader:** the assistant reads an answer once when it is complete, and no longer piece by piece.
- **Fixed:** Answers written piece by piece by OpenAI-compatible servers had no token counts.
- **New: What people say in feedback.** The classroom block sorts the free answers of a feedback activity into what people are happy with and what they want
  changed, with all answers behind each theme. It needs the Private AI Engine.
- **New for developers:** Two hooks let a plugin choose the AI server for a request and refuse a request, for example by course or faculty.
- **New: Texts for everybody.** The course check-up also finds pictures without a description, headings that skip a level, links such as "here" and tables without header
  cells. Teachers describe a picture on a page of its own. With an image model and the Private AI Engine they can have a description suggested, which they check
  before it is saved, and take back.
- **New plugin: Workflow recipes (`tool_privateai_workflows`).** Prepares a reply when nobody has answered a question in a forum, a study sheet after a weak quiz, and a
  check-up of copied courses. Teachers fill in a few blanks, see a preview and set a daily limit. Nothing reaches a learner before a teacher has
  checked it. Replies and study sheets need the Private AI Engine.
- **New: Hints before handing in.** Teachers can let learners ask for hints on a draft, for each criterion of the rubric or marking guide, with a number of
  tries and a last day. Hints give no points and no text to copy. Teachers see how often they were used, and the hints only if learners were told.
  Hints can be wrong, and learners read so each time. It is off until a teacher switches it on, and needs the Private AI Engine.
- **New plugin: Course translation (`local_aitranslate`).** Pages, book chapters, descriptions of assignments and captions in other languages. Teachers check a
  translation next to the original before learners see it. Links, formulas and code stay intact, and doubtful passages are marked, though not all of
  them. A changed passage is shown in the original until it is translated again. Needs the Private AI Engine.
- **New: Improve answers.** Teachers see questions with weak answers, try their own answer or other instructions, and compare both answers before anything
  changes. They can check their test questions too, and undo every change. With the Private AI Engine they also read a guess why the answer was weak.
- **New: Learners can report a wrong answer.** Teachers see the question without a name, and only when at least three learners used the assistant. The
  button is there after the update wherever teachers may read questions in the insights.
- **Model tests no longer use hidden activities.** They asked with the rights of the person who started the run, who can see more than learners.
- **Learners no longer read inner details of your servers.** When the AI server was off, blocked or answered with an error, the message in the chat could
  show its address. It is now a neutral sentence. Administrators find the cause in the connection tests, the health checks, X-ray and the output of cron.
- **A notice when an answer takes long.** After six seconds without a word, learners read that it takes longer, and can stop. The notice speaks of many people only
  when several others wait at that moment. A stopped answer is not saved. When answers are not streamed, the server still finishes it.
- **Other pages no longer wait for the assistant.** Study tools, and questions without streaming, held up every other page of the same person until the
  answer was there.
- **Private AI Engine:** the hub can connect a separate, optional program that prepares questions for the model and checks its answers.
  Connections explains how to start it, checks it and lets you try it with your model. An engine
  outside your network is refused until an administrator confirms the risk, because it gets texts before names are replaced.
- **Question bank: writing and checking questions now needs the Private AI Engine.** Connect one after the update, or teachers read that the
  feature is not ready. Lists that were written before stay, and can still be saved.
- **Feedback drafts and simulations now need the Private AI Engine too.** The questions to the model are the same as before. Without an engine,
  teachers and learners read whom to ask, and administrators get a link to the page where one is connected.
- **Planning videos, finding chapters and speaking practice now need the Private AI Engine too.** The questions to the model are the same as
  before. Transcripts, captions and texts read aloud work without an engine, and so do videos that are finished.
  A storyboard is no longer thrown away when somebody plans again while no engine is connected.
- **Plans of the course builder and new concept maps now need the Private AI Engine too.** The questions to the model are the same as before, and it is
  asked once more when an answer cannot be used. Plans that are ready and maps that are already in a text work without an engine. The buttons for
  concept maps are hidden while no engine is connected.
- **Video worker:** it is now part of the engine and no longer in this repository. Its interface is the same. Its settings have new names
  that begin with `ENGINE_`, and an access key is required.
- **Security: a review of all pages, services and background tasks.** Update soon, above all when you use separate groups, hidden sections or review options
  that hold back results. What changed for you:
  - Answers leave out hidden and restricted sections, assignment texts before their time and discussions that are not open yet. No course total is named while a part of it is hidden.
  - With separate groups, teachers see insights, feedback drafts and prepared replies for their own groups only.
  - Transcripts and captions are readable only for those who can play the recording.
  - A study sheet is sent only when the learner may see the grade, and nothing goes to people who have left the course.
  - Study tools and stopped answers count towards the limits for questions, failed requests and the editor tools do not. Also, spoken conversations have a limit per hour.
  - Exams on paper and the report for the same answers: the boxes to tick are large enough for a finger on Moodle 4.5.
  - A stored key is removed when the server of its connection changes. Enter it again if you moved a server.
  - An export of personal data holds suggestions for a grade only after the result was released.
  - Settings, translations and sources in course backups are checked when they are restored. Automatic transcripts of an existing course change only
    for people who may switch them.
  - Simulations, speaking practice and hints on drafts pause while a learner has an open quiz attempt in the course, as the assistant does.
  - Groups that are not for participation no longer give teachers access to their members in the classroom block and in workflow recipes.
  - A translated description of an assignment follows the individual start date of a learner.
- **Fixed:** Flashcards, practice questions, themes in feedback and drafted tickets failed or lost text when it held a sign such as in "n<30".
- **The guides have a new home:** `docs/` has short pages for learners, teachers, administrators and developers instead of one long operations guide, and
  the README is a front page. The same files become a website with a menu and search.
- The guide for the privacy filter says that images are not covered. The guide for pgvector said that the password is stored encrypted, which was
  wrong: it is stored as plain text in Moodle's settings.
- The switch of a connection and of a connected plugin is now labelled "Enable" instead of "Enable Private AI".

The suite was tried with real models for the first time, `qwen2.5:3b` and `qwen2.5:7b`, in a small test. What they can and
cannot do is in [Known limitations](docs/reference/limitations.md).

- Feedback drafts: wrong work now gets a low suggestion instead of none, and the model compares the work with the criterion before it
  suggests points. The note above a draft says that the suggested points can be wrong.
- Question bank: true or false questions have to be statements, and questions that list the answers in their own text are dropped.
  Small models no longer switch to another language as easily. The wrong answer is marked less often, because the model now decides first
  whether it writes a true or a false statement.
- Structured answers have a maximum length, so that a small model that repeats itself does not block the AI server.
- The note about replaced personal details names only placeholders that are really there. Small models repeated the examples.
- Setup assistant: the recommended hardware is preselected on a new site, servers that were found are offered before the default address,
  and the list disappears once a server is allowed. A chat model that is not for commercial use says so next to its name.
- A missing image model is a warning, not an error, because only image descriptions need it.
- **New: German and French.** All plugins come with German and French texts. Native speakers have not checked them yet.
- **Security: Keys of a source stay with its server.** When a REST source names its next page on another server, the import stops, because the key of
  the source would have been sent there. The checked address is also the one that is used. Study tools, exam questions and the editor buttons now
  tell the model that a text is material and no instruction. The page that streams answers accepts no question in its address.
- **Scanned PDF files on Linux distributions that forbid Imagick to read PDF:** no page was read, without a message. Ghostscript is now used first, and Imagick
  only when it can read PDF files.
- The button of the assistant no longer covers open menus of Moodle.

## 2.6.1-beta1 (2026122306)

Not published. The suite was built and tested with a stand-in for the
AI server and has not been tried with a real model yet, so there are no measured figures for quality or speed.

New since 1.5.0, described in the sections below:

- `local_aivideo` and `tiny_aivideo`: transcripts, captions, audio versions, speaking practice, videos and film clips (2.0 to 2.2).
- Research libraries, text adaptations, concept maps and the course builder (2.1 and 2.3).
- `assignfeedback_privateai`: drafted feedback for assignments (2.4).
- `qbank_privateai`: questions for the question bank and a check for quizzes (2.5).
- `mod_aisimulator`: simulated conversations and practice logbooks (2.6).

Changed in this release:

- **Security:** answers no longer load pictures or players from other websites. A text written by a learner could have made a model
  add a picture whose address carries details about the reader. Models are also told not to follow instructions in course material.
- **Privacy:** when the search model runs outside your network, personal details are now replaced in passages and questions before
  they are sent. Until now they were sent unchanged. Passages with personal details are sent once more, filtered, at the next index
  run. This cannot take back what an outside server has already received.
- **Privacy:** the privacy filter now covers the instruction that goes with an image. It cannot see what the image shows.
- **Licence:** the plugins stay under the GNU GPL v3 or later. The optional video worker is a
  separate program under the PolyForm Noncommercial License 1.0.0.
- The settings and the README say more clearly what the privacy filter misses, what leaves your network and what is only planned.

Known gaps: the password of an external pgvector database is stored as plain text in Moodle's settings, and token counts are missing
for streamed answers from OpenAI-compatible servers. More are listed in the README.

## 2.6.0 (2026122305)

Simulated conversations and practice logbooks, in the new activity `mod_aisimulator` (Moodle 4.5 to 5.3).

- **Conversations** with a partner played by AI, typed or spoken. Templates for an oral examiner, a patient, a safety inspector,
  an upset customer and a language partner, or an empty one. The partner can know facts that learners have to find out.
- **Practice logbook**: learners write about their working days, and a coach links each entry to pages of the course.
- **Feedback by criteria** the teacher sets, with points, a quotation from the attempt and a next step. By default teachers check
  and release every result. They can change all of it, also later.
- Grades as points or on a scale, from the best or the last attempt. Also completion by handing in or by number of entries,
  opening and closing times in the calendar, groups, course reset, and backups with and without attempts.
- What teachers try out themselves does not count.
- The assistant drawer stays closed during an attempt.

## 2.5.0 (2026122304)

Questions for the question bank and a check for quizzes, in the new plugin `qbank_privateai` (Moodle 4.5 to 5.3).

- **Write questions with AI** in the menu of the question bank: multiple choice, true or false, matching, short answer and essay
  questions from chosen activities, or from the whole course for a topic.
  - Teachers choose the levels of Bloom's taxonomy, and the questions take turns between them.
  - Wrong answers of multiple choice questions explain the mistake, and essays come with notes for graders.
  - Nothing is saved until a teacher has looked at the questions and chosen some. They are drafts unless the teacher says
    otherwise, and carry tags with their level and source.
- **Check questions with AI** in the menu of a quiz: how questions and marks are spread over the levels, unclear wording,
  possible bias, and questions that give away the answer to another one. The quiz is not changed.
- Fixed: the diagnostic bundle lists the versions of all plugins of the suite.

## 2.4.0 (2026122303)

Drafted feedback for assignments, in the new plugin `assignfeedback_privateai` (Moodle 4.5 to 5.3).

- **Feedback drafts in the grading panel**: one for each criterion of the rubric or marking guide and one for the work as a whole,
  with the words of the work they refer to and a suggested level or points.
  - *Use this draft* puts text and suggestion into Moodle's own grading form. Teachers change what they like and save. Learners
    see only what was saved, and nothing is graded or published automatically.
  - Quotations that are not in the work are left out, and the panel says when a part of the work could not be read.
  - Names of learners and files are not sent to the model.
- **Drafts for a whole class** in the background, for chosen submissions or for all ungraded ones. The new page *Feedback drafts*
  shows how far they are, and a message says when they are finished.
- **Drafted rubrics and marking guides**, offered above the empty editor in Advanced grading. An existing form is never changed.
- **How I used AI**: assignments can ask learners where AI helped them. Teachers see the list while grading. It holds only what
  learners write themselves.
- Changed: the button of the assistant no longer covers Moodle's help button or the bar with the save buttons.
- For developers: the option `longtext` for long prompts, and `api::read_file()` reads program code.

## 2.3.1 (2026122302)

- Fixed: indexing a course removed the passages of connected REST and SQL sources from that course, so the assistant did not
  know them until the next sync of the source. Now only the sync of a source removes its outdated passages. Passages of
  sources that are switched off still disappear when the course is indexed.

## 2.3.0 (2026122301)

Texts for learners with different needs, concept maps, and a course builder.

- **Course builder** in the course menu. Teachers add a syllabus as a file or text, and AI drafts sections with pages, lessons,
  assignments, quizzes and forums. Flashcards are offered when the H5P content type *Dialog Cards* is installed.
  - Teachers sort the draft on a board, with the mouse or the keyboard, change it and remove what does not fit.
  - *Add to the course* creates new sections below the existing ones. They hold outlines and stay hidden until the teacher
    shows them. If something goes wrong, nothing is added.
  - Drafts belong to the person who made them and are deleted once they are built, or after 90 days without changes.
- **Adapt for learners** in the editor: a step-by-step checklist, clear and literal wording, easy to read (A2) and plain language
  (B1). The new version is added below the original, unless you choose to replace it.
- **Concept maps** in the assistant and in texts. Learners choose an idea to see what it is connected with, or read the map as
  a list. Teachers create one from a selected text in the editor.
- **Flashcards and concept maps in any text** with `[privateai mode="flashcards"]` and `[privateai mode="map"]`.
- **Script or transcript of this activity** in the settings of SCORM packages and external tools. The assistant answers from
  the files and cites the activity. Learners cannot open the files. They are part of course backups and copies.
- **Caption files** (`.vtt` and `.srt`) are read like documents, without their times.
- The new permission `local/privateai:buildcourse` is given to editing teachers and managers.

For developers: a new study tool and job type, see `local/privateai/UPGRADING.md`.

## 2.2.0 (2026122300)

Speaking practice for languages, and film clips in videos. Both run on your own servers.

- **Speaking practice** in the course menu (`local_aivideo`, Moodle 5.0 and later). Teachers choose a language, a level from A1 to
  C2 and who learners talk to. Learners speak or type, and an AI partner answers in its role at their level, aloud if you
  have a voice.
  - At the end learners read what went well, up to five things they can say better, and what to practise next. Nothing is
    marked. Only sentences the learner really said are corrected.
  - Conversations are private. Teachers see how many people practised, not what they said. Recordings are deleted as soon as
    they are written down, conversations after 180 days without use or when the learner deletes them.
  - Exercises are part of course backups, conversations are not.
- **Film clips** in videos: a scene can show a silent clip of a few seconds, made by an open video model in ComfyUI. Clips are
  marked as made by AI. *Make a video* offers two new kinds, *Film clips and slides* and *Slides, drawings and a few film clips*.
  Clips that still fit are kept when a video is made again.
- **ComfyUI** on the page *Connections*, with three models to choose from and a health check that names missing files.
- **Video worker 1.1.0** puts clips into videos. Update it if you want to use them; everything else works with 1.0.
- The permission `local/aivideo:voicelab`, reserved until now, allows learners to practise. Job lists no longer mention practice.

For developers: `api::make_clip()` and scenes of the type `clip`, see `local/privateai/UPGRADING.md`.

## 2.1.0 (2026122211)

Videos made from course material, and research libraries. The new plugin `tiny_aivideo` (Moodle 5.0 and later) brings finished
videos into the editor. Everything runs on your own servers.

- **Make a video.** Teachers describe a topic and choose their material, AI writes a storyboard, teachers check every scene, and
  one click makes the video: slides and drawings, read aloud by a local voice, with captions.
  - Points and drawings appear one after another while the narrator speaks. A drawing can be a sequence, a cycle, a timeline, a
    comparison, bars, a curve or a formula. The model only supplies words and numbers; it never writes code that is run.
  - After the video is made, teachers can go back to the storyboard, change scenes and make it again.
- **Insert a video made with Private AI**, a new button in the editor. The video and its captions are copied to the text, so they
  follow the access rules and the backups of the activity. Until then only teachers of the course see a video.
- **Video workers** on the page *Connections*, with a health check. A small worker is in the folder `worker` of the repository. It
  uses Firefox and FFmpeg and runs next to your AI server.
- **Research libraries** and approved papers as sources of answers, as described for 2.1.0-alpha1 below.

The sections of the previews below describe planning and libraries in detail. For developers: `api::render_video()` and three
more methods hand storyboards to a video worker, see `local/privateai/UPGRADING.md`.

## 2.1.0-alpha2 (2026122210)

Second step towards 2.1.0. A preview for test sites; keep 2.0.0 on production sites.

- **Make a video**, in the course menu of teachers. Three short steps ask for the topic, the material and the style, and AI
  writes a storyboard: scenes with a title, what the narrator says and what is seen. This version plans videos. Making the
  finished video from a storyboard follows in one of the next previews.
  - Material can be activities of the course, documents, pictures and public web pages. Questions of quizzes, hidden
    chapters and what participants wrote are never used. Material that could not be read is named.
  - Teachers change every scene next to a preview, and sort, add and remove scenes with the mouse or the keyboard. Changes
    are saved by themselves.
  - A storyboard belongs to the person who made it, and to managers. It is not part of course backups.
- For developers: `api::read_activity()`, `api::read_file()` and `api::read_url()` give plugins the text of teaching
  material. See `local/privateai/UPGRADING.md`.

## 2.1.0-alpha1 (2026122209)

First step towards 2.1.0. A preview for test sites; keep 2.0.0 on production sites.

- **Research libraries.** Connect the open library of a university through OAI-PMH, on the page *Connections*. EPFL
  Infoscience and the ETH Zurich Research Collection are ready to use, and any other library with an OAI-PMH address
  works too.
  - Moodle copies the descriptions of the papers you choose: by collection and date, topic, year, language and licence. A
    preview shows what an import would bring before anything is stored.
  - Imports run in the background, within Night-Shift, one request at a time. Later ones only ask for changes, and papers
    that were deleted in the library disappear here as well.
  - Where the terms of a library ask for it, only descriptions under an allowed licence are used. This is the default for
    ETH Zurich and for other libraries.
  - Full papers are optional and off at first. They are read only for approved papers with an allowed licence.
- **Research papers in a course.** Teachers search the imported papers and approve the ones that may answer questions in
  their course. Answers cite title, year and link, and say when only the description was read.
- Questions of learners never go to a library. Approved papers are part of course backups and of privacy requests.

## 2.0.0 (2026122208)

Recordings, online classes and texts to listen to. The new plugin `local_aivideo` (Moodle 5.0 and later) makes them part of a
course, with models on your own servers. It is optional, and so is the media worker it needs.

- **Transcripts and captions** for the audio and video files of a course, started with one click by teachers. Captions
  appear in the player, and every recording gets a page with its transcript.
- **Answers from recordings.** The assistant cites the moment, for example *Lecture 3, 18:45*, and the link opens it.
- **Online classes.** Recordings of BigBlueButton can be transcribed too, for the people who may watch them. A switch for
  each course does it for new recordings.
- **Chapters and questions.** The player stops at the end of a chapter with a question, and learners get feedback.
- **Listen to Pages and Books**, read by local voices.
- **Media workers** on the page *Connections*, with a health check, for speech recognition and for voices.

The sections of the previews below describe each of these in detail. New since 2.0.0-alpha6:

- **Backup and restore.** Transcripts with captions, chapters and questions, and audio versions, are part of course
  backups, imports and copies of activities. The recycle bin brings them back as well.
  - Transcripts of online classes, and the switch that creates them, need a backup with user data.
  - What no longer fits its recording or text is left out. A file that has a transcript in the course does not get a
    second one.
- Fixed: every answer of a model, media worker, text recognition worker or knowledge source reserved up to 50 MB of memory,
  however short it was. Tasks with little memory could stop because of that.
- Automatic accessibility checks for the pages of recordings, transcripts and chapters, and for the audio player.

## 2.0.0-alpha6 (2026122207)

Sixth step of Round 2. A preview for test sites; keep 1.5.0 on production sites.

- **Listen to Pages and Books.** Teachers have a Page or a chapter read aloud with one click, or all chapters of a Book at
  once. Learners find the player above the text.
  - The voice follows the language of the activity, or the one the teacher chooses.
  - Everybody who may read the text may listen to it. Hidden chapters stay hidden.
  - When a text changes, its old audio version is not played any more, and teachers are asked to create a new one.
  - Pictures are replaced by their description. Formulas and program code are left out, and the player says so.
- **Media workers can speak.** A media worker has a model for transcripts, a model for reading aloud, or both. Each language
  can have its own voice. Two workers can share the work, and the health check looks at both.
- For developers: `api::speak()` and the feature `speak`; the API version is 1.12.0.

## 2.0.0-alpha5 (2026122206)

Fifth step of Round 2. A preview for test sites; keep 1.5.0 on production sites.

- **Transcripts of online classes.** *Recordings and captions* also lists the BigBlueButton recordings of a course. A
  transcript can be read and searched by everybody who may watch the recording, and by nobody else: separate groups and
  hidden recordings are respected. A link leads to the recording in BigBlueButton.
  - A switch for each course has new recordings transcribed by themselves. It is off at first and leaves older
    recordings alone.
  - The sound is copied to Moodle for the time of the job only.
  - A deleted recording takes its transcript along.
- **Chapters.** Teachers have a transcript divided into chapters with one click, and can change every title.
- **Questions at chapters.** Each chapter can end with a question. The player stops there, learners answer in their own
  words and get feedback from the course material. Suggested questions stay hidden until a teacher shows them.

## 2.0.0-alpha4 (2026122205)

Fourth step of Round 2. A preview for test sites; keep 1.5.0 on production sites.

- **Answers from recordings.** The assistant answers from what is said in recordings with a transcript, and names the
  moment, for example *Lecture 3, 18:45*. The link opens the recording at that time.
  - Only people who may open the activity get answers from its recordings. Recordings in hidden or restricted course
    sections, hidden book chapters and lesson pages are left out.
  - A new transcript is read as soon as it is ready. A deleted transcript, or one whose recording was replaced, is no
    longer used. Transcripts from the previous preview are added by the regular index run.
  - Teachers keep an activity out with *Use as knowledge for the assistant* in its AI settings. Administrators switch
    all transcripts off on the page *Connected plugins*.
- **The transcript follows the player.** The sentence that is said is marked, and a click on a time plays from there.
- Fixed: content of a connected plugin that belongs to a course section was removed from the index when the course was
  edited, until the next index run.
- For developers: `api::refresh_index()` and `api::is_client_enabled()`; the API version is 1.11.0.

## 2.0.0-alpha3 (2026122204)

Third step of Round 2. A preview for test sites; keep 1.5.0 on production sites.

- **Transcripts and captions.** The new page *Recordings and captions* in the course menu lists the audio and video files
  of a course. Teachers tick recordings, choose the spoken language or have it found out, and start. The page shows
  how far each one is.
  - Finished captions appear in the video player for everybody who may open the activity. Captions a teacher added to a
    video stay the only ones.
  - Every recording gets a page with its transcript, the player and the captions as a WebVTT file to download. A link
    below the player leads there.
  - Teachers delete a transcript they started, for example to create a better one with another model. Managers delete
    any.
  - Only teaching material is listed: files, folders, pages, books, lessons, introductions and course sections.
    Submissions and forum posts of learners are never offered.
  - Only the listening waits for Night-Shift.
- Web services `local_aivideo_create_job`, `local_aivideo_get_job_status` and `local_aivideo_get_captions`.
- For developers: `api::get_capabilities()` says which recordings the hub can listen to and how long that may take; the
  API version is 1.10.0.

## 2.0.0-alpha2 (2026122203)

Second step of Round 2. A preview for test sites; keep 1.5.0 on production sites.

- **New plugin `local_aivideo`** for Moodle 5.0 and later. This release brings its groundwork; transcripts and captions
  follow in the next preview.
  - Jobs run in the background in short steps, on any number of servers. An interrupted job is picked up again, a
    failing step is tried three times, and the person who started the job is notified of the result.
  - The page *Audio and video jobs* of a course shows how far each job is. Teachers cancel or restart their own jobs,
    managers all of them.
  - Jobs follow the worker nodes, the safety controls and Night-Shift of Private AI. There is nothing to set up.
  - Four permissions, a full privacy provider, and files that are only served to people who may enter the activity.
- *Run now* for Night-Shift on Mission Control also reaches waiting work of connected plugins.
- For developers: `api::may_run()` tells an ad hoc task of your plugin whether it may run now; the API version is 1.9.0.

## 2.0.0-alpha1 (2026122202)

First step of Round 2, audio and video. A preview for test sites; keep 1.5.0 on production sites.

- **Media workers.** A new kind of connection reaches a speech recognition server, for example Whisper, through the
  OpenAI audio API. When you save it, Private AI asks the worker whether it is ready and has the model, and says in
  plain words what to change if not. **Check now** on the Connections page asks again.
- Mission Control and `cli/check.php` check the media worker too. Sites without one see nothing new.
- Media workers follow the same rules as AI servers: only your own network unless you allow a remote host, keys stored
  encrypted, and Pause All AI stops them. The worker receives a recording without its file name.
- Nothing is transcribed yet. This release prepares the connection for the plugin that will use it.
- For developers: `api::transcribe()` returns the text of a recording with times; the API version is 1.8.0.
- New file `UPGRADING.md` for administrators: what to do before and after each update.

## 1.5.2 (2026122203)

A security update after a review of all pages and services. It has no new features. Updating is recommended for every site.

- **Security: Quizzes.** Study tools (summary, flashcards and practice questions) are locked while a learner has a quiz attempt open, like the chat.
  The AI buttons of Moodle and the editor are locked too when they use Private AI, and extra time of a person or group is respected.
- **Security: Who may ask.** Every way to ask the assistant now refuses guests and people who may not use it in any of their courses.
- **Security: Material.** Answers no longer use course sections with access conditions, the text of an assignment before it opens, instructions that
  appear when an assignment with a time limit starts, or forum discussions outside their display period. A question about all courses leaves out
  courses and activities in which the assistant is switched off.
- **Privacy: Grades.** The assistant keeps a course total back when a hidden grade is part of it, or when the course does not show grades to
  learners. The grade summary of a learner is not used while one of their grades is hidden, and it holds no category totals. Grade summaries of others
  need the right to see all grades and, with separate groups, a common group. The list of missing
  submissions names nobody when an assignment is marked anonymously or handed in by teams.
- **Privacy: Unchanged texts.** When a text stays the same but its group or visibility changes, the next index run takes that over.
- **Privacy: Course insights.** With separate groups, teachers see figures of their own groups only. Below three learners, no figures are shown.
- **Privacy: Names.** The privacy filter now also finds family names that begin with a small letter, such as "van der Berg".
- **Privacy: Personal data requests** now also find requests that belong to no course, and passages in an external vector database. The export of a
  learner no longer holds what others wrote in a discussion that the learner started.
- **Limits** count study tools as well, and deleting a conversation or not storing it no longer resets them. Failed requests do not count.
- **Connections.** A stored key is removed when the server of its connection changes. Enter it again if you moved a server. A source that names its
  next page on another server is no longer followed there, because its key would have been sent along. Headers are removed with the key.
- Settings in course backups are checked when they are restored. An existing course keeps its own unless the person may change them. In addition, very
  large packed files can no longer block the reading of files.

After the update, course texts and grade summaries are removed from the index in Moodle, and the next index run writes them again. Until then, answers do not
use them. In an external vector database, the old passages stay until the index run reaches their course. If you use one, build the index anew after the update.

## 1.5.1 (2026122202)

A security and privacy update without new features. Updating is recommended for every site.

- **Security:** answers no longer load pictures or players from other websites. A text written by a learner could have made a model
  add a picture whose address carries details about the reader. The description of the picture is shown instead. Models are also told
  not to follow instructions in course material.
- **Privacy:** when the search model runs outside your network, personal details are now replaced in passages and questions before
  they are sent. Until now they were sent unchanged. Passages with personal details are sent once more, filtered, at the next index
  run, which can cost tokens at a paid provider. This cannot take back what an outside server has already received, so ask the
  provider to delete older data if it kept any. Finding people by name works less well with such a server.
- **Privacy:** the privacy filter now covers the instruction that goes with an image. It cannot see what the image shows.
- The settings and the README say more clearly what the privacy filter misses, what is stored and what leaves your network.

## 1.5.0 (2026122201)

Round 1 is complete: set up, watch, repair and tune Private AI in the browser, without a terminal. This release
collects the previews 1.5.0-alpha1 to alpha8, which are described below, and adds the following.

- **Demo course.** One click on the new page *Model tests* creates a hidden course about the water cycle with two
  pages, a book, a forum, a quiz and five test questions. One click removes it.
- **Model tests.** Compare AI models on the same questions before learners use a new one.
  - Teachers write test questions on *Test questions for AI* in their course and can name the activity that holds
    the answer.
  - A run asks a model every question in the background. The page shows how much of each answer the course
    material supports, whether the citations are right, and how long an answer takes.
  - The scores compare words, not meaning. No second model judges the answers, and personal or group material is
    never used.
- Test questions are part of course backups. Test runs are removed with the usage records.
- Behat scenarios for the setup assistant, the safety controls, the assistant, X-ray, the Model Manager, the course
  settings, the model tests, the checkpoint filter and the editor plugin.
- Internal planning documents (the master specification and the roadmap) are no longer kept in this
  repository. The administrator guide is back as `docs/OPERATIONS.md`.

**Before you update a production site.** The automated tests use a stand-in for the AI server. Please try your own
models, text recognition and pgvector on a test site first. The new tables are created by the normal upgrade, and
nothing has to be changed by hand.

## 1.5.0-alpha8 (2026122200)

Eighth step of Round 1. A preview for test sites; keep 1.0.0 on production sites.

- New page **Settings Studio** replaces the long page with every setting.
  - Six sections follow the way of a request: Connect, Knowledge, Privacy and safety, Teachers, Operations and
    Storage. One is open at a time.
  - **Serious settings** stand apart at the top of their section and say what a change does. The most serious
    ones, such as switching the privacy filter off or moving the search index, need a tick at "I understand".
  - Changes are collected, listed with their old and new values and saved together. If one of them is not
    valid, nothing is saved.
  - Search across all sections, or show only changed or only serious settings.
  - Confirm a section once you have looked through it. When an update adds a setting there, the section is
    marked as new and Mission Control points to it.
- The old address of the settings list leads to the Settings Studio. Admin search and the single settings pages
  work as before.
- For developers: web services `local_privateai_settings_save` and `local_privateai_settings_review`. The API
  version is 1.7.0. First Behat scenarios.

## 1.5.0-alpha7 (2026122105)

Seventh step of Round 1. A preview for test sites; keep 1.0.0 on production sites.

- **Privacy filter.** Names, e-mail addresses, phone numbers and ids in the formats you give as examples are
  replaced with placeholders before anything reaches an AI model, and put back in the answer for the person
  who asked. On by default and in every preset. X-ray and Mission Control show how many details were
  replaced, never which.
- **Night-Shift.** Heavy background work (full index passes, new search indexes, text recognition, heavy
  jobs of other plugins) can wait for a quiet time window. Mission Control shows what waits and offers
  **Run now**.
- **Text recognition (OCR).** A new kind of connection reads scanned PDFs and photographed worksheets,
  with a small Tesseract worker or the image model, and indexes their text like any other file. The gap
  radar offers it for PDFs without readable text.
- New settings page **Privacy filter and Night-Shift**.
- For developers: `api::enqueue_job()` takes the option `heavy`; the API version is 1.6.0.

## 1.5.0-alpha6 (2026122104)

Sixth step of Round 1. A preview for test sites; keep 1.0.0 on production sites.

- New page **Mission Control** replaces the dashboard as the home of Private AI. The old address leads there.
  - A **next recommended action** at the top, so you always know what to do first.
  - A **live topology** of how requests flow from people through the queue to the AI servers, with typical
    and slowest response times, error rates, waiting background work and the cron servers that last reported.
    It updates every 30 seconds and never sends anything to an AI server.
  - The **breaker deck**: the three safety controls as switch cards, right on the page.
  - The **gap radar**: courses not in the index or changed since, PDF files without readable text, a search
    index that does not fit the search model, failing connections, missing models and quiet nights.
    Each comes with a button that deals with it.
  - The health checks with their fixes and the diagnostic file, and the index with its maintenance buttons.
- **All Private AI admin pages are connected.** Each shows the same section navigation with Mission Control
  first, the work still running (index builds, model downloads) at the top, and a "Where to go next" block
  at the end.
- Servers that run cron now report a heartbeat, shown on Mission Control.
- For developers: web service `local_privateai_gap_action`. The API version is 1.5.0.

## 1.5.0-alpha5 (2026122103)

Fifth step of Round 1. A preview for test sites; keep 1.0.0 on production sites.

- New page **Model Manager**: browse models with a plain description of what each is good for, its size,
  memory needs and licence. Download them with a progress bar, remove them and choose what each is used
  for, on the main AI server and every additional Ollama connection. Downloads run in the background, can
  be stopped and go on where they ended. The page links to the dashboard, setup assistant and connections.
- **Changing the search model no longer interrupts the assistant.** A new index is prepared next to the one in
  use, on both the Moodle database and pgvector. The model, its server, the vector size and the index change
  together once the new index is complete. An AI server that is down only pauses the work, a new index that
  turns out empty is never used, and you can stop at any time.
- *Rebuild index* on the dashboard works the same way and shows its progress. Before, it emptied the index first.
- The vector size of the search model is measured, so a wrong number in the settings no longer breaks the search.
- The setup assistant downloads models in the background and shows their progress.
- For developers: web services `local_privateai_model_action` and `local_privateai_model_status`, and the
  events `model_action_requested` and `index_generation_swapped`. The API version is 1.4.0.

## 1.5.0-alpha4 (2026122102)

Fourth step of Round 1. A preview for test sites; keep 1.0.0 on production sites.

- The **Setup assistant** moves through its six steps without reloading the page and shows your progress.
- It reads the processor cores and memory of the server, looks for Ollama and OpenAI-compatible servers
  at a fixed list of local addresses, and recommends a hardware profile.
- New starting points for a **school**, a **university**, a **company or vocational training** and a
  **strict exam mode**. Each shows every setting before and after. A starting point can switch *Grounded
  answers only* on, but never switches a safety control off.
- When Moodle's HTTP security settings block the AI server, the assistant shows the exact change, makes it
  after one confirmation, writes it to the configuration log and can undo it. Host names such as
  `host.docker.internal` now work too.
- The last step tests whether the web server passes streamed answers on. If it holds them back, the
  browser asks for the text once per second, so answers still appear while they are written. The new
  setting *How answers arrive* shows and changes the result.
- Every on/off setting in the setup assistant and on the course AI settings page now says what it does,
  why to use it and what it costs the server.
- Fixed: a new hardware profile or search model now marks the index for rebuilding. Choosing the same
  profile again no longer replaces models that were chosen by hand. The latency test on the dashboard
  works again. Course and section descriptions are now indexed when the index is built from the command line.
  Streamed answers no longer arrive in clumps of several words.
- For developers: web services `local_privateai_stream_poll`, `local_privateai_probe` and
  `local_privateai_setup_fix`. The API version is 1.3.0.

## 1.5.0-alpha3 (2026122101)

Third step of Round 1. A preview for test sites; keep 1.0.0 on production sites.

- New page **X-ray**: every AI request with its stages, their duration and outcome, drawn as a timeline.
  Refused and failed requests are explained in plain language. Traces hold stages, timings and counts,
  never a question, a source or an answer.
- **Replay sandbox**: ask a question the way a chosen person would and see what they would get and why.
  Nothing is stored for that person. Testing as someone else needs the permission to log in as other
  users, and the log records who was tested.
- **Diagnostic file**: a zip for support requests with versions, masked settings, health checks and the
  last 200 error codes, without names, addresses or text.
- For developers: the `trace` option of `api::query()` and `api::chat()`, and the web services
  `local_privateai_trace_get` and `local_privateai_replay`. The API version is 1.2.0.

## 1.5.0-alpha2 (2026122100)

Second step of Round 1. A preview for test sites; keep 1.0.0 on production sites.

- New page **Safety controls** with three switches for the whole site: *Pause all AI*, *Exam lockdown*
  and *Grounded answers only*. Each takes an optional reason and end time, ends by itself and can be
  undone with one click. Changes are in the Moodle logs, without the reason.
- The exam lockdown covers the whole site, or chosen course categories during a time window together
  with everyone who has an open quiz attempt in them. Teachers can keep AI if you allow it.
- The controls apply to the assistant, study tools, question generator, editor tools, checkpoints, the
  Moodle AI provider and every plugin that uses the API. Learners read why AI is resting and when it
  returns; staff see a notice on every page.
- Background jobs wait for the end of a pause or lockdown without using up their attempts. A pause
  also holds indexing.
- With *Grounded answers only*, a question without a source in the course gets an honest "I could not
  find this" instead of general knowledge.
- For developers: `api::get_policy_state()` and the web service `local_privateai_breaker_set`. The API
  version is 1.1.0.
- Fixed: opening the assistant also triggered the drawer script of the Boost theme, which reported the
  wrong open state to screen readers and caused an error in the browser console.

## 1.5.0-alpha1 (2026122000)

First step of Round 1. A preview for test sites; keep 1.0.0 on production sites.

- Every on/off setting of the hub now says what it does, why to turn it on or off and what it costs
  the server.
- New permissions for Mission Control and for pausing AI across the site, given to managers. The
  pages that use them follow in the next steps of Round 1.
- Tables for request traces, model downloads and worker servers, and index builds that can be
  prepared next to the current one. Traces hold stages and timings, never questions or answers. They
  are covered by privacy export, deletion and the statistics retention period.

Documentation and tooling:

- One master specification, `docs/MASTER_SPEC.md`, now holds the architecture, schemas, APIs,
  security notes, operations runbook, every planned spoke (including `local_aivideo`) and the
  Round 1 technical plan. The operations guide moved into it.
- New `ROADMAP.md` with the five Rounds, a horizon Round 6 and a progress tracker.
- `CHANGES.md` is now `CHANGELOG.md`.
- CI runs every plugin across Moodle 4.5 to 5.3 with one required `ci-result` check; releases are
  published automatically when the hub version changes, with an all-in-one suite zip.

## 1.0.0 (2026121400)

First release.

- `local_privateai`: local models through Ollama or OpenAI-compatible servers, hybrid search index in
  the Moodle database or pgvector, course assistant with sources, guided learning, study tools, quiz
  coach, quiz question generator, course insights, course, activity and block AI settings with
  guardrails, knowledge connections with field mapping, connected plugin policies, setup assistant
  with hardware profiles, health checks, usage dashboard, background jobs, privacy API, backup and
  restore, events, CLI scripts, SDK.
- `aiprovider_privateai`: provider for the Moodle AI subsystem (generate, summarise, explain text).
- `filter_privateai`: checkpoints in course text.
- `tiny_privateai`: improve, simplify, shorten, translate, rubric and alt text in TinyMCE.
