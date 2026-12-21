<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Changes

All plugins of the suite share one version number and are released together.

## Unreleased

- Internal planning documents (the master specification and the roadmap) are no longer kept in this
  repository. The administrator guide is back as `docs/OPERATIONS.md`.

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
