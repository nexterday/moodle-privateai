<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Changes

All plugins of the suite share one version number and are released together.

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
