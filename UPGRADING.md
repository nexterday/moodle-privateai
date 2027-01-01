<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Upgrading

For administrators. Changes to the programming interface are in
[local/privateai/UPGRADING.md](local/privateai/UPGRADING.md), everything new is in [CHANGELOG.md](CHANGELOG.md).

## Every update

1. Back up the database.
2. Replace the folders of **all** installed Private AI plugins. They share one version number, and Moodle stops the
   update if one of them needs a newer hub. The [install script](docs/start/install.md#install-all-plugins-at-once) of the new release does steps 2 and 3.
3. Open **Site administration > Notifications**, or run `admin/cli/upgrade.php`.
4. Open **Private AI > Mission Control** and look at the health checks and the next recommended action.

Previews (alpha and beta) are for test sites. Moodle cannot go back to an older version of a plugin, so only the backup
brings you back.

## 3.0.0-beta6 to 3.0.0-beta7

Nothing to do. Only the text of the licence was added to each plugin. No table changes, and the index of the courses stays valid.

## 3.0.0-beta5 to 3.0.0-beta6

`assignfeedback_privateai` gets one new column for the hints that learners choose. The index of the courses stays valid.

**Turning notes into feedback needs the Private AI Engine 0.2.0.** Update the engine, then choose **Check now** on the Connections page. Until
then the grading panel shows everything else as before.

## 3.0.0-beta4 to 3.0.0-beta5

No table changes, and the index of the courses stays valid. Update all plugins together: simulations and speaking exercises need the new version of `local_privateai`.

**Check multiple choice and true or false questions that were generated with an earlier version** before you use them for marks. When the model had left an option empty or
sent one twice, the wrong option could be marked as right. A preview of each question shows it. In generated short answers, a star in the answer accepts any text.

## 3.0.0-beta3 to 3.0.0-beta4

Nothing to do. No table changes, and the index of the courses stays valid.

## 3.0.0-beta2 to 3.0.0-beta3

Nothing to do. Only names of caches were added.

## 3.0.0-beta1 to 3.0.0-beta2

- Background work now waits while people ask. When your AI server answers many requests at the same time, switch off **People go before background work** in the
  Settings Studio, section **Operations**.
- Update the Private AI Engine to 0.1.1 for better questions and hints. Version 0.1.0 still works.

## 1.5.2 to 3.0.0-beta1

This is the next published release after 1.5.2. **Read the sections for 2.0.0 to 2.6.1-beta1 on this page too:** those versions were not published on their own, and their changes are included.

- **Learners see a new button "Ask your teacher", and teachers see their names and questions.** Switch off **Questions to the teacher** in the list of features
  if you do not want this. Both tables are new, and questions are deleted together with old conversations.
- Install the new plugin `tool_privateai_checkup` in `admin/tool/privateai_checkup` to let teachers check their courses for old dates, dead links and missing files. It is
  optional and works on Moodle 4.5 to 5.3, also without AI. **Your server then opens the public web pages teachers link to.** This can be switched off, see
  [Course check-up](docs/admin/teacher-tools/check-up.md).
- Install the new plugin `block_privateai` in `blocks/privateai` if teachers should prepare lessons from quiz results and open exit tickets. It is optional, works on
  Moodle 4.5 to 5.3, and shows nothing until somebody adds the block to a course. See [Classroom block](docs/admin/teacher-tools/classroom.md).
- Install the new plugin `tool_privateai_workflows` in `admin/tool/privateai_workflows` if teachers should have drafts prepared for them. It is optional, works on
  Moodle 4.5 to 5.3, and does nothing until a teacher switches a recipe on. **One recipe looks at the grades of learners.** You can take it away, see
  [Workflow recipes](docs/admin/teacher-tools/recipes.md).
- **Learners can report wrong answers after the update.** Teachers then read the question without a name, under the same rules as in the insights. To switch
  this off, switch off the insights or the setting that shows questions in them. See [Report a wrong answer](docs/learners/assistant.md#report-a-wrong-answer).
- Install the new plugin `quiz_privateai` in `mod/quiz/report/privateai` if teachers should mark the same written answers of a quiz together. It is optional, works on
  Moodle 4.5 to 5.3 and needs neither AI nor another plugin. See [Mark the same answers once](docs/teachers/same-answers.md).
- Install the new plugin `local_paperexams` in `local/paperexams` if teachers should mark exams written on paper. It is optional and works on Moodle 4.5 to 5.3.
- Install the new plugin `local_aitranslate` in `local/aitranslate` if teachers should offer texts in other languages. It is optional and works on Moodle 4.5 to
  5.3. Learners see a translation only after a teacher approved it. See [Course translation](docs/admin/teacher-tools/translations.md).
- **Do you use `qbank_privateai`, `assignfeedback_privateai` or `mod_aisimulator`? Then connect a [Private AI Engine](https://github.com/nexterday/privateai-engine).** Writing and checking
  questions, new feedback drafts and simulations no longer work without it. See [Private AI Engine](docs/admin/engine.md). Lists of questions, drafts and attempts from before
  stay. Connect the engine before you update a site where learners are in the middle of a simulation. Everything else works without an engine, except what the next two points name.
- **Do you use `local_aivideo` for videos, chapters or speaking practice? They need the engine too.** Transcripts, captions, texts read aloud and
  finished videos do not. Connect the engine before cron goes on with jobs that are being planned, or they fail and have to be started again.
- **The course builder and new concept maps need the engine too.** Course plans that are ready and maps in texts work without it.
- If you started a video worker from the folder `worker`, replace it by the
  [Private AI Engine](https://github.com/nexterday/privateai-engine). Its settings begin with `ENGINE_` instead of
  `VIDEOWORKER_`, and it needs a key. Enter the same key at the media worker under **Connections**.
- Four more plugins are optional and work on Moodle 4.5 to 5.3: `tool_privateai_gateway` in `admin/tool/privateai_gateway`, `tool_privateai_tune` in `admin/tool/privateai_tune`,
  `local_privateai_mobile` in `local/privateai_mobile` and `block_privateai_welcome` in `blocks/privateai_welcome`. The gateway answers nobody until you switch it on. **The app
  add-on shows the assistant in the Moodle App at once** to everybody who may use it in the browser. The tuning studio does nothing without an engine that can train.

## 2.6.0 to 2.6.1-beta1

- If the search model runs on a server outside your network, the next index run sends passages with personal details once more, this
  time filtered. This can cost tokens at a paid provider. Ask the provider to delete older data if it kept any.
- Finding people by name works less well with such a server. With a search model in your own network nothing changes.
- Pictures from other websites no longer appear in answers. Their description is shown instead.

## 2.5.0 to 2.6.0

- Install the new activity `mod_aisimulator` in `mod/aisimulator` for simulated conversations and practice logbooks. It is
  optional and works on Moodle 4.5 to 5.3.
- `mod/aisimulator:grade` lets teachers read the attempts of learners and release results. See [Simulations and logbooks](docs/admin/teacher-tools/simulations.md).

## 2.4.0 to 2.5.0

- Install the new plugin `qbank_privateai` in `question/bank/privateai` to have questions written and quizzes checked. It is
  optional and works on Moodle 4.5 to 5.3.
- `qbank/privateai:generate` decides who may use it, by default editing teachers and managers. See [Write and check questions](docs/admin/teacher-tools/questions.md).

## 2.3.1 to 2.4.0

- Install the new plugin `assignfeedback_privateai` in `mod/assign/feedback/privateai` to give teachers drafted feedback. It is
  optional and works on Moodle 4.5 to 5.3.
- Nothing changes in existing assignments. Teachers switch it on under **Feedback types** of an assignment. To have it on in new
  assignments, use **Enabled by default** in the settings of the plugin.
- `assignfeedback/privateai:draft` decides who gets drafts, by default everybody who grades. See [Feedback drafts](docs/admin/teacher-tools/grading.md).

## 2.3.0 to 2.3.1

- Nothing has to be changed. Passages of REST and SQL sources that are missing now come back with the next sync of the source.

## 2.2.0 to 2.3.0

- Nothing has to be changed. The hub gets one new table.
- Editing teachers now see **Course builder** in the course menu. To keep them from it, take away
  `local/privateai:buildcourse`, or switch the teacher tools off for a course. See [Course builder](docs/admin/teacher-tools/course-builder.md).
- Concept maps in texts and in the editor need the filter **Private AI checkpoints**.
- Caption files in courses are found by the assistant after the next background run.

## 2.1.0 to 2.2.0

- Nothing has to be changed. `local_aivideo` gets three new tables.
- Teachers now see **Speaking practice** in the course menu, and learners do as soon as a teacher has added an exercise. To keep
  them from it, take away `local/aivideo:voicelab`. For spoken conversations connect a worker for transcripts and a voice;
  without them learners type and read. See [Speaking practice](docs/admin/teacher-tools/speaking.md).
- To use film clips, connect ComfyUI. The health check says so when the video worker is too old for them. See *Film clips* in the same section.

## 2.1.0-alpha2 to 2.1.0

- Nothing has to be changed. To have videos made from storyboards, connect a video worker and a voice, see *Making videos* in
  [Audio and video](docs/admin/media/README.md). Until then teachers can plan videos, and the page says what is missing.
- Install the new plugin `tiny_aivideo` to give teachers the button for finished videos in the editor. It is optional and
  needs Moodle 5.0 or later.

## 2.1.0-alpha1 to 2.1.0-alpha2

- Nothing has to be changed. `local_aivideo` gets one new column.
- Everybody who may create audio versions (`local/aivideo:generate`) now also sees **Make a video** in the course menu.
- When a teacher names a web page as material, your Moodle server opens it. If your server has no way to the internet, that
  page is skipped and everything else works. See [Plan a video](docs/admin/teacher-tools/videos.md).

## 2.0.0 to 2.1.0-alpha1

- Nothing has to be changed. The hub gets two new tables and one new column. No library is connected until you add one.
- An import is a remote connection, so each library needs your permission. Read [Connect a research library](docs/admin/operate/research-library.md) first, and the terms of use of the library.

## 1.5.0 to 2.0.0

- Nothing has to be changed, and everything works as before. The tables of the installed plugins stay as they are.
- `local_aivideo` is a new, optional plugin for Moodle 5.0 and later. It needs a media worker, see [Audio and video](docs/admin/media/README.md). Without one, teachers see what is missing and nothing else happens.
- Nothing is transcribed or read aloud by itself. Tell teachers that a long recording keeps the media worker busy for a
  while.
- Try your own media worker and voices on a test site first.

## 2.0.0-alpha6 to 2.0.0

- Nothing has to be changed. Course backups made with a preview contain no transcripts and no audio versions. Make new
  backups if you want to keep them.

## 2.0.0-alpha5 to 2.0.0-alpha6

- Nothing has to be changed. `local_aivideo` gets one new column. Media workers go on writing transcripts.
- To let teachers have texts read aloud, add a model for reading aloud and a voice to a media worker, see [Audio and video](docs/admin/media/README.md). Until then nothing is offered on Pages and Books.

## 2.0.0-alpha4 to 2.0.0-alpha5

- Nothing has to be changed. `local_aivideo` gets two new tables and two new columns. Existing transcripts stay as they
  are and get chapters when a teacher asks for them.
- For transcripts of online classes, Moodle must be able to fetch files from the BigBlueButton server, see [Audio and video](docs/admin/media/README.md).

## 2.0.0-alpha3 to 2.0.0-alpha4

- Nothing has to be changed. The assistant starts to answer from existing transcripts after the next index run. To
  prevent that, switch `local_aivideo` off on the page *Connected plugins* before cron runs. This also stops new
  transcripts.

## 2.0.0-alpha2 to 2.0.0-alpha3

- Nothing has to be changed. Teachers find *Recordings and captions* in the course menu. Transcripts need a media worker,
  see [Audio and video](docs/admin/media/README.md).
- Nothing is transcribed by itself. Tell teachers that a long recording keeps the media worker busy for a while.

## 2.0.0-alpha1 to 2.0.0-alpha2

- Nothing has to be changed. `local_aivideo` is a new, optional plugin for Moodle 5.0 and later. It creates three tables
  of its own.

## 1.5.0 to 2.0.0-alpha1

- Nothing has to be changed. The database tables stay as they are.
- A media worker is optional. Without one, everything works as before. See [Audio and video](docs/admin/media/README.md) to add one.

## 1.0.0 to 1.5.0

- The update creates the new tables. Nothing has to be changed by hand.
- The **privacy filter** is on after the update. Add examples of your id formats under **Settings Studio > Privacy
  and safety** so that they are replaced as well.
- The long settings page is now the **Settings Studio**, and the old dashboard is **Mission Control**. The old
  addresses lead there.
- Try your own models, text recognition and pgvector on a test site first.
