<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Private AI for Moodle: Master Specification

**Status:** Living document. Single source of truth for architecture, data, interfaces, operations and
the plan of record for every plugin of the suite.
**Covers:** the 1.0.0 production release (2026121400) as built, and the 2.0+ evolution (Rounds 1 to 6).
**Audience:** maintainers, contributors, reviewers and anyone planning a new spoke.

How the documents fit together:

| Document | Holds | Rule |
|---|---|---|
| `docs/MASTER_SPEC.md` (this file) | Architecture, schemas, APIs, guards, runbook, spoke specs, Round specs | Wins over every other document when they disagree |
| `README.md` | What the suite is, for whom, how to install it | Mirrors this file; never adds facts that are not here |
| `ROADMAP.md` | Rounds, their goals and progress | Order and scope of work; technical detail lives here |
| `local/privateai/SDK.md` | How another plugin calls the hub | Must match section 5 |
| `local/privateai/UPGRADING.md` | Changes to the public API, release by release | Updated in the same change as the API |
| `CHANGELOG.md` | User-visible changes per release | Updated with every release |
| `CONTRIBUTING.md`, `SECURITY.md`, `LICENSE` | Community and legal files | Unchanged in meaning |

A change that alters a table, an API, a capability, a setting or a page updates this file in the
same pull request.

---

## Contents

1. Mission and principles
2. Architecture
3. Plugin catalogue
4. The hub as built (1.0.0)
5. Developer interfaces
6. Security, privacy and guards
7. Hardware profiles
8. Operations runbook
9. UX and writing standards
10. Moodle coverage matrix
11. Spoke specifications
12. Round 1 technical specification (`local_privateai` 1.5.0)
13. Enterprise parity and horizon (Round 6 and later)
14. Engineering gates, versioning and release
15. Decisions, resolved conflicts and open questions

---

## 1. Mission and principles

Private AI gives schools, universities and training organisations course-grounded AI that runs on
their own hardware, costs nothing, and never sends student data to a commercial cloud. It started as
a late-night experiment on a 16 GB CPU-only server and grew into a suite. Four promises hold for
every feature:

1. **Free, forever.** No paid tiers, no subscriptions, no token fees. Every feature is in the open
   suite.
2. **Built for those who cannot afford commercial AI.** Under-funded schools, community colleges,
   non-profits and institutions in developing regions get the same capabilities, on modest hardware.
3. **Ethics and data sovereignty first.** Questions, essays, grades and course material stay on
   networks the institution controls. Access is checked at the moment each question is asked.
4. **No technical skill required.** Install, configure, monitor and extend through wizards,
   drag-and-drop builders, visual canvases, self-explaining switches and one-click fixes.

### 1.1 The five rules every change obeys

| Rule | What it means in practice |
|---|---|
| **Humane, sincere tone** | Every string is warm, plain and appreciative. Errors explain what happened and what to do next, never blame. See section 9. |
| **Zero tech-savvy required** | No admin or teacher task needs a CLI, a config file, JSON or a hand-written system prompt. Every switch shows *What it does*, *Why turn it on or off* and *Server impact*. A CLI may exist for sysadmins who prefer it, but it is never the only way. |
| **Full control and instant safety** | Admins can pause all AI, lock the campus for exams and force grounded-only answers instantly and reversibly. Every request can be traced visually. |
| **Hub-and-spoke purity** | Only `local_privateai` talks to models, vector stores, media workers and external knowledge sources. Spokes need zero AI configuration and call `\local_privateai\api`. They inherit hardware limits, quotas, PII scrubbing, circuit breakers and teacher guardrails automatically. |
| **Moodle standards, zero warnings** | Moodle 4.5 LTS to 5.3 (`public/` webroot on 5.1+), 6.0dev kept green where possible. Privacy, Task, Backup and Restore, Capabilities, Hooks, Report builder. `moodle-plugin-ci` with zero warnings, PHPUnit and Behat. |

---

## 2. Architecture

### 2.1 Topology

```text
[ Students, teachers and admins in Moodle ]
                    |
    +---------------+----------------+
    v               v                v
[ Spokes ]     [ Assistant ]    [ Moodle core ]
 editor, video,  course drawer,   AI subsystem,
 grading, blocks study coach,     global search,
 ally, reports   simulators       forum, book, quiz, BBB
    +---------------+----------------+
                    v
    +----------------------------------+
    |        local_privateai (hub)     |
    |  access gatekeeper               |
    |  circuit breakers and policy     |
    |  PII scrubber and guardrails     |
    |  retrieval index and job queue   |
    |  X-ray tracer and usage ledger   |
    +----------------+-----------------+
                     v
  [ Institution's own servers: Ollama, vLLM, LocalAI, llama.cpp,
    Whisper, TTS, OCR and media workers, optional pgvector ]
```

### 2.2 The request pipeline

Every AI call, from the drawer, a web service, a spoke or the Moodle AI subsystem, passes through one
pipeline inside the hub (`api::call()` and `assistant`). Round 1 makes each stage an explicit, traced
step:

| # | Stage | Does | Fails how |
|---|---|---|---|
| 1 | Access | `require_login`, capability, `is_enabled_for(context, feature)`, rate limit and quota | Friendly "not available here" message |
| 2 | Breakers | Pause All AI, Exam Lockdown, active quiz attempt, availability window, Grounded-Only | Explains why AI is resting and when it returns |
| 3 | Scrub | PII scrubber replaces names, ids, emails and phone numbers with placeholders | Never fails open: if the scrubber errors, the request stops |
| 4 | Retrieve | Hybrid search, then query-time access filter on every chunk | Grounded-Only with no sources returns "I could not find this in your course" |
| 5 | Build | Prompt builder applies teacher guardrails, persona, reading level, length | |
| 6 | Infer | Backend chosen per purpose and per category; local endpoint guard | Plain-language error from `diagnostics::explain()` |
| 7 | Restore | Placeholders put back for the asking user only | |
| 8 | Record | Usage ledger row, X-ray trace spans (ids and timings only), events | |

### 2.3 Hub responsibilities

The hub owns, and only the hub owns: connections (AI backends, media, OCR, knowledge sources), the
index, the job queue, policies (site, category, course, activity, block), breakers, quotas, the
scrubber, tracing, usage records, and the developer API. Spokes own their own UI, tables for their
own domain data, and their privacy metadata.

### 2.4 Repository layout

The repository mirrors the Moodle code tree. Each plugin folder can be copied or symlinked into a
Moodle checkout (under `public/` on 5.1+). New spokes go into their Moodle paths in the same
repository (`local/aivideo`, `mod/assign/feedback/privateai`, `question/bank/privateai`, and so on)
and are released together with one shared version number.

---

## 3. Plugin catalogue

| Component | Folder | Role | Requires | Round | Status |
|---|---|---|---|---|---|
| `local_privateai` | `local/privateai` | Hub: connections, index, drawer, guardrails, Mission Control, X-ray, Model Manager, native activity hooks, SDK | 4.5 | Core | 1.0.0 released |
| `aiprovider_privateai` | `ai/provider/privateai` | Moodle AI subsystem provider (generate, summarise, explain) | 5.0 | Core | 1.0.0 released |
| `filter_privateai` | `filter/privateai` | Inline checkpoints, flashcards, concept maps from shortcodes | 4.5 | Core, R2 | 1.0.0 released |
| `tiny_privateai` | `lib/editor/tiny/plugins/privateai` | Editor co-pilot: improve, simplify, shorten, translate, rubric, alt text; IEP adaptations in R2 | 4.5 | Core, R2 | 1.0.0 released |
| `local_aivideo` | `local/aivideo` | Video, audio and virtual classroom: transcription, captions, timestamped citations, BBB ingestion, narration, voice lab, teacher video creation | 5.0 | R2 | Specified (11.1) |
| `tiny_aivideo` | `lib/editor/tiny/plugins/aivideo` | Editor button to create or insert a generated video | 5.0 | R2 | Specified (11.1) |
| `assignfeedback_privateai` | `mod/assign/feedback/privateai` | Rubric-aware draft feedback, human approval | 4.5 | R3 | Specified (11.2) |
| `qbank_privateai` | `question/bank/privateai` | Question generation into the bank, Bloom tagging, fairness audit | 4.5 | R3 | Specified (11.3) |
| `mod_aisimulator` | `mod/aisimulator` | Graded roleplay, oral defence, simulated patient, practicum logbook | 4.5 | R3 | Specified (11.4) |
| `block_privateai_study` | `blocks/privateai_study` | Daily warmup, calendar and completion coach | 4.5 | R4 | Specified (11.5) |
| `block_privateai_pulse` | `blocks/privateai_pulse` | Muddiest point, exit tickets, forum summaries | 4.5 | R4 | Specified (11.6) |
| `block_privateai_welcome` | `blocks/privateai_welcome` | Role-adaptive concierge | 4.5 | R4 | Specified (11.7) |
| `tool_privateai_ally` | `admin/tool/privateai_ally` | WCAG 2.2 bulk fixer, accreditation evidence mapper, family summaries | 4.5 | R4 | Specified (11.8) |
| `tool_privateai_workflows` | `admin/tool/privateai_workflows` | Visual no-code automation canvas | 4.5 | R5 | Specified (11.9) |
| `tool_privateai_pack` | `admin/tool/privateai_pack` | Offline HTML and EPUB course packs | 4.5 | R5 | Specified (11.10) |
| `report_privateai_insights` | `report/privateai_insights` | Retention radar, feedback themes, curriculum tree, leadership reports | 4.5 | R5 | Specified (11.11) |
| `search_privateai` | `search/engine/privateai` | Semantic hybrid backend for global search | 4.5 | R5 | Specified (11.12) |
| `tool_privateai_gateway` | `admin/tool/privateai_gateway` | OpenAI-compatible campus API with per-department keys | 4.5 | R6 | Horizon (13) |
| `aiplacement_privateai` | `ai/placement/privateai` | Hub features in Moodle's own AI placements | 5.0 | R6 | Horizon (13) |
| `tool_privateai_tune` | `admin/tool/privateai_tune` | Adapter fine-tuning studio on local hardware | 4.5 | R6 | Horizon (13) |
| `local_privateai_mobile` | `local/privateai_mobile` | Moodle App add-on for the drawer and study tools | 4.5 | R6 | Horizon (13) |

Component names are checked against core and the Moodle plugins directory before a spoke is started.
Table names start with the full component and stay under 53 characters.

---

## 4. The hub as built (1.0.0)

This section is the verified inventory of the code released as 1.0.0 (`2026121400`). It replaces the
earlier runbook draft, which described an older class layout.

### 4.1 Directory map (`local/privateai`)

```text
admin_stats.php        Diagnostics, latency test, index breakdown, manual sync
clients.php            Connected plugin policies (which plugin may use what)
connections.php        AI backends and knowledge connections, field mapping
course_settings.php    Course, activity and block AI settings (teachers)
index.php              Full-page chat
insights.php           Course insights (privacy-safe)
jobs.php               Background jobs (report builder system report)
quizgen.php            Quiz question generator (Moodle XML)
setup.php              Six-step setup assistant
stream.php             Server-sent events endpoint, session released
settings.php, lib.php, styles.css, version.php
cli/check.php, cli/index.php
classes/
  api.php                  Public facade (section 5.1)
  assistant.php            Retrieval, prompt and answer orchestration
  prompt_builder.php       Guardrails, modes, persona into prompts
  context_collector.php    Query-time access filter and source links
  indexer.php              Chunking, hashing, extraction, embedding
  agent_tools.php          Tool calling loop
  study_tools.php, quiz_tools.php
  config.php, helper.php, db_manager.php, node_guard.php, observer.php
  ollama_client.php        Ollama backend (extends backend\base), model pull
  hook_callbacks.php       Drawer injection and built-in extensions
  admin/setting_endpoint.php
  backend/   backend_interface, base (endpoint guard, transport), factory, openai_compatible
  store/     store_interface, moodle_store, pgvector_store, rrf
  source/    provider_interface, document, registry, course, page, book, assign, forum, file,
             intro, grades providers, connection_source
  tool/      tool_interface, upcoming_deadlines, my_grades, missing_submissions
  job/       handler_interface, registry, builtin_handler
  local/     clients, connections, context_settings, diagnostics, extractor, insights,
             mapper, mock_backend, schema_sync, transport
  external/  ask, clear_conversation, study_tool, explain_attempt, generate_quiz_xml,
             get_job, admin_check
  event/     18 events (4.7)
  form/      setup_form, connection_form, context_settings_form, quizgen_form
  hook/register_extensions.php
  privacy/provider.php
  reportbuilder/local/entities/job.php, systemreports/jobs.php
  task/      index_content, index_all, reindex_item, batch_worker, sync_sources, cleanup
backup/moodle2/   backup and restore of course and activity settings and conversations
db/               install.xml, upgrade.php, uninstall.php, access.php, caches.php, events.php,
                  hooks.php, messages.php, services.php, tasks.php
templates/        chat, drawer, dashboard, insights, quizgen_preview, study_result
amd/src/          chat, drawer, setup, connections
tests/            PHPUnit for api, web services, privacy, backup, events, indexer, mapper,
                  insights, diagnostics, context settings, schema
```

### 4.2 Database schema

All tables are created by `db/install.xml`. Text fields that are `NOT NULL` carry no default and are
filled on insert.

**`local_privateai_chunks`**: searchable text chunks with embeddings (portable store; pgvector keeps
its own copy).

| Field | Type | Notes |
|---|---|---|
| `id` | int(10) | PK |
| `courseid`, `cmid`, `userid`, `groupid` | int(10) | Scope for the access filter; 0 when not applicable |
| `sourcetype` | char(40) | Provider key (`page`, `book`, `forum`, `file`, `assign`, `course`, `intro`, `grades`, `connection`) |
| `sourceid` | int(10) | Id inside the source |
| `chunkindex` | int(6) | Position in the document |
| `isprivate` | int(1) | Needs `local/privateai:readprivate` |
| `contenthash` | char(40) | SHA-1 of the chunk text; unchanged chunks are not re-embedded |
| `sourcelabel` | char(255) | Human label for citations |
| `sourceurl` | text | Link back to the source |
| `chunktext` | text | Chunk text (about 600 characters with overlap) |
| `embedding` | text | JSON vector (portable store) |
| `timemodified` | int(10) | |

Indexes: `source (sourcetype, sourceid, chunkindex)`, `cmid`, `userid`, `contenthash`,
`coursetime (courseid, timemodified)`.

**`local_privateai_messages`**: conversation history for multi-turn memory: `id`, `userid`,
`courseid`, `role` char(20), `mode` char(20), `content` text, `sources` text (JSON),
`timecreated`. Indexes `usercoursetime`, `timecreated`. Stored only when history is on; purged after
`historyretention`.

**`local_privateai_jobs`**: background AI jobs submitted through the API: `id`, `component`
char(100), `jobtype` char(40), `userid`, `contextid`, `status` int(2) (queued, running, done,
failed), `payload` text, `result` text, `error` text, `attempts` int(4), `timecreated`,
`timemodified`. Indexes `statustime`, `component (component, jobtype)`.

**`local_privateai_conns`**: extra AI backends and knowledge sources: `id`, `name`, `kind` char(20)
(`ai`, `knowledge`; Round 1 adds `ocr`, Round 2 adds `media`), `driver` char(20), `enabled`,
`allowremote`, `config` text (secrets encrypted with `\core\encryption`), `mapping` text (field
mapping for knowledge sources), `laststatus` text, `lastsync`, `usermodified`, `timecreated`,
`timemodified`. Index `kindenabled`.

**`local_privateai_ctxcfg`**: teacher overrides per course, activity or block context: `id`,
`contextid`, `settings` text (JSON), `usermodified`, `timemodified`.

**`local_privateai_usage`**: usage ledger for quotas and reports: `id`, `component`, `purpose`
char(40), `userid`, `contextid`, `backend` char(40), `model` char(100), `prompttokens`,
`completiontokens`, `durationms`, `success`, `timecreated`. Indexes `componenttime`, `usertime`,
`timecreated`. Never stores prompt or answer text.

**pgvector store** (optional, external database, created on first use by `db_manager`): a copy of
the chunk rows with `vector_embedding vector(N)` and an HNSW index (`vector_cosine_ops`), plus a
generated `tsvector` column with a GIN index for keyword ranking.

### 4.3 Retrieval

Hybrid search fuses semantic and keyword rankings with reciprocal rank fusion (`store\rrf`):

```text
rrf_score = 1 / (60 + semantic_rank) + 1 / (60 + keyword_rank)
```

On pgvector this is one SQL statement (`<=>` cosine distance and `ts_rank_cd` with
`websearch_to_tsquery`); on the Moodle database store it runs in PHP over a bounded candidate set
(`scanlimit`). `contextchunks` chunks go into the prompt. The portable store is comfortable up to
about 200,000 chunks.

### 4.4 Indexing pipeline

- **Sources:** public `courses`, `pages`, `assignments`, `forums`, `files`, `books`; private
  `hidden` and `grades` (opt-in). Optional `course_ids` allow-list. Knowledge connections (REST or
  external database with visual field mapping) via `connection_source`.
- **Extraction:** DOCX through `ZipArchive` and DOM; PDF through `pdftotext` when present, with a
  pure-PHP fallback; text, Markdown and CSV read directly. `maxfilesize` caps files.
- **Freshness:** event observers queue `reindex_item` for changed modules, forum posts and book
  chapters, and delete chunks for deleted courses, modules and users.
- **Scheduling:** `index_content` every 30 minutes, `sync_sources` hourly, `cleanup` nightly.
  `node_guard` keeps them on allowed worker hosts.
- **Model changes:** changing the embedding model invalidates vectors. 1.0.0 detects it and offers a
  rebuild; Round 1 makes the rebuild zero-downtime (12.5).

### 4.5 Setup assistant and health checks

`setup.php` steps: `profile`, `server`, `models`, `knowledge`, `people`, `finish`. The models step can
pull missing models through `ollama_client::pull()` (synchronous in 1.0.0). `diagnostics::checks()`
reports enabled state, each purpose's model, remote backends, cURL security blocks, storage,
index state and permissions, each with a plain-language fix. `diagnostics::allow_endpoint()` already
edits `curlsecurityblockedhosts` and `curlsecurityallowedport` to let one private address through;
Round 1 wraps it in a confirmed one-click fixer.

### 4.6 Settings (`local_privateai/*`)

`enabled`, `endpoint`, `backend` (`moodle` or `external`), `chatmodel`, `embedmodel`,
`visionmodel`, `embeddingdims`, `temperature`, `timeout`, `streaming`, `showdrawer`,
`drawerdashboard`, `sitefeatures`, `teacheroverride`, `coursepolicy`, `globalknowledge`,
`source_*`, `course_ids`, `maxfilesize`, `pathtopdftotext`, `scanlimit`, `contextchunks`,
`maxquestionlength`, `ratelimit`, `storehistory`, `historyturns`, `historyretention`,
`usageretention`, `insightsquestiontext`, `toolsenabled`, `tool_*`, `default_*` (course defaults),
`allowed_worker_nodes`, `maxruntime`, external store `ext_*` (password encrypted), `tsconfig`.

### 4.7 Events, tasks, caches, messages

- **Events fired** (ids only, never prompt text): `chat_viewed`, `question_asked`,
  `conversation_cleared`, `study_tool_used`, `mistakes_explained`, `quiz_xml_generated`,
  `insights_viewed`, `diagnostics_viewed`, `setup_completed`, `connection_updated`,
  `client_policy_updated`, `context_settings_updated`, `index_run_completed`,
  `index_sync_requested`, `item_reindexed`, `job_queued`, `job_completed`.
- **Events observed:** course module created, updated, deleted; course updated, deleted, content
  deleted, restored; section updated; user deleted; group member removed; forum discussion and post
  created, updated, deleted; book chapter created, updated, deleted.
- **Scheduled tasks:** `index_content` (`*/30`), `sync_sources` (hourly, random minute), `cleanup`
  (03:xx). **Ad hoc:** `index_all`, `reindex_item` (deduplicated), `batch_worker`.
- **Caches:** `queryembeddings` (application, 24 h, invalidated by `local_privateai_modelchanged`),
  `accesscourses` (request), `models` (application, 5 min).
- **Messages:** `jobfinished` (popup on by default, email permitted).

### 4.8 Spokes as built

- **`aiprovider_privateai`** (5.0+): processors `process_generate_text`, `process_summarise_text`,
  `process_explain_text` route through `api::complete()`. Per-action settings form. Privacy:
  null data, delegates to the hub.
- **`filter_privateai`**: replaces `[privateai prompt="..." mode="socratic" label="..."]` with an
  inline widget (`widget.mustache`, `widget.js`) that calls `local_privateai_ask` scoped to the page
  context.
- **`tiny_privateai`**: TinyMCE commands improve, simplify, shorten, translate, rubric draft and alt
  text through web service `tiny_privateai_transform`; capability `tiny/privateai:use`; event
  `text_transformed`.

---

## 5. Developer interfaces

The full how-to is `local/privateai/SDK.md`. This section is the contract.

### 5.1 PHP API (`\local_privateai\api`, `VERSION = '1.0.0'`)

| Method | Returns | Purpose |
|---|---|---|
| `is_available(): bool` | | Hub installed, enabled, a backend configured |
| `get_capabilities(): array` | | Version and available purposes (chat, embed, vision) |
| `is_enabled_for(context, feature = ''): bool` | | Teacher and admin policy for a feature in a context |
| `get_settings(context): array` | | Effective settings after inheritance |
| `query(question, options): array` | answer, sources | Grounded answer with retrieval |
| `stream(question, onevent, options): array` | | Same, token by token |
| `search(query, options): array` | chunks | Hybrid search, access filtered |
| `embed(texts, options): array` | vectors | Embeddings |
| `chat(messages, options): array` | | Raw chat, no retrieval |
| `complete(prompt, options): string` | | Single completion |
| `complete_structured(prompt, schema, options): array` | | JSON validated against a schema |
| `vision_analyze(image, prompt, options): string` | | Image description or analysis |
| `enqueue_job(component, jobtype, payload, ...)` | job id | Background job |
| `get_job(jobid): ?stdClass` | | Job state and result |

Every call passes `component` in `options`. Semantic versioning: minor versions only add methods or
optional options; removals are announced one minor release ahead in `UPGRADING.md` and marked with
`\core\attribute\deprecated`. Round 1 adds (minor, 1.5.0): `get_policy_state()` (breakers, for
spokes that hide their UI), `scrub(text, context)` and the `trace` option for callers that want an
X-ray id back.

### 5.2 Extension hook

`\local_privateai\hook\register_extensions` with `add_client()`, `add_source_provider()`,
`add_tool()`, `add_job_handler()`. Interfaces: `source\provider_interface`, `tool\tool_interface`,
`job\handler_interface`; value class `source\document`. The hub registers its own book extractor
through the same hook.

### 5.3 Web services

| Function | Type | Purpose |
|---|---|---|
| `local_privateai_ask` | write | Ask the assistant (drawer, filter, app) |
| `local_privateai_clear_conversation` | write | Clear history in a course |
| `local_privateai_study_tool` | write | Summary, flashcards, practice questions |
| `local_privateai_explain_attempt` | write | Explain mistakes in a finished quiz attempt |
| `local_privateai_generate_quiz_xml` | write | Teacher quiz generation (Moodle XML) |
| `local_privateai_get_job` | read | Poll a job |
| `local_privateai_admin_check` | write | Setup assistant checks and model pull |
| `tiny_privateai_transform` | write | Editor transformations |

All are AJAX-enabled, validate context once, and never use `VALUE_OPTIONAL` parameters.

### 5.4 Capabilities

| Capability | Default roles | Purpose |
|---|---|---|
| `local/privateai:use` | student, teacher, editingteacher | Assistant and study tools |
| `local/privateai:readprivate` | teacher, editingteacher, manager | Private and other groups' content in answers |
| `local/privateai:generatequiz` | editingteacher, manager | Quiz generation |
| `local/privateai:useteachertools` | teacher, editingteacher, manager | Teacher tools |
| `local/privateai:configure` | editingteacher, manager | Course, activity and block AI settings |
| `local/privateai:viewinsights` | teacher, editingteacher, manager | Course insights |
| `local/privateai:manage` | manager | Connections, clients, index |
| `tiny/privateai:use` | teacher, editingteacher, manager | Editor tools |

1.5.0 adds `local/privateai:missioncontrol` (manager; view Mission Control and X-ray,
`RISK_PERSONAL`) and `local/privateai:breakers` (manager; flip circuit breakers, `RISK_CONFIG`).

---

## 6. Security, privacy and guards

- **Endpoint guard:** `backend\base::validate_local_endpoint()` allows `localhost`, `127.0.0.0/8`,
  `::1`, `host.docker.internal` and RFC 1918 ranges. Any other host needs **Allow a server outside
  this network** on that connection, and remote connections are labelled everywhere. Moodle's cURL
  blocked hosts and allowed ports apply on top.
- **Query-time access:** every retrieved chunk is checked against the asking user's enrolment
  (`enrol_get_users_courses`), `get_fast_modinfo()->uservisible`, separate groups and
  `readprivate`, at question time and not only at indexing time.
- **Secrets:** connection keys and passwords are encrypted with `\core\encryption` and never sent to
  the browser.
- **Exam protection:** the assistant locks during active quiz attempts and outside teacher
  availability windows. Round 1 adds campus-wide Exam Lockdown.
- **Logging:** events and the usage ledger hold ids, counts and timings only, never prompts or
  answers. Round 1 X-ray traces follow the same rule (12.3).
- **Privacy API:** `local_privateai` exports and deletes conversations, usage rows and jobs per user
  and context; spokes declare their own metadata. Aggregates hide cohorts under three students;
  question text in insights needs an explicit admin opt-in.
- **Cluster isolation:** `node_guard::is_allowed_worker()` stops heavy scheduled tasks on non-worker
  hosts in under a millisecond; `enforce_or_requeue()` pushes ad hoc tasks back 15 seconds for a
  worker to pick up.
- **SSE endpoint:** `stream.php` releases the session lock, checks sesskey and capability, and
  streams with padding so buffering can be detected.
- **Reporting vulnerabilities:** see `SECURITY.md`.

---

## 7. Hardware profiles

| Profile | Typical server | Chat | Embeddings | Vision |
|---|---|---|---|---|
| Tiny | 4 cores, 8 GB RAM, shared with Moodle | `qwen2.5:1.5b` | `nomic-embed-text` | none |
| Small | 4 to 8 cores, 16 GB RAM | `qwen2.5:3b` | `nomic-embed-text` | `moondream` |
| Standard | 8 cores, 32 GB RAM | `qwen2.5:7b` | `nomic-embed-text` | `qwen2.5vl:7b` |
| GPU | 8 GB+ GPU | `qwen2.5:14b` | `bge-m3` | `qwen2.5vl:7b` |

On CPU-only servers answers start within a few seconds and then stream. Heavy work runs in background
tasks. The Round 1 Model Manager keeps a curated catalogue that can move these defaults forward as
better small models appear; the profile names and their hardware boundaries stay stable.

Media workers (Round 2) have their own sizing: Whisper `small` runs on CPU; video generation needs a
GPU node (8 GB VRAM for short clips with Wan 2.1 1.3B, 16 GB for Wan 2.2 14B FP8 or LTX at FP8,
24 to 32 GB for full-precision multi-scene work).

---

## 8. Operations runbook

This is the reference for sysadmins. Teachers and course managers never need it. Every step below
that changes Moodle has, or gets in Round 1, a button in the setup assistant or Mission Control.

### 8.1 Install the AI server (Ollama)

```bash
sudo apt-get update && sudo apt-get install -y poppler-utils curl
curl -fsSL https://ollama.com/install.sh | sh

sudo mkdir -p /etc/systemd/system/ollama.service.d
sudo tee /etc/systemd/system/ollama.service.d/override.conf > /dev/null <<'EOF'
[Service]
Environment="OLLAMA_HOST=127.0.0.1:11434"
Environment="OLLAMA_NUM_THREADS=6"
Environment="OLLAMA_MAX_LOADED_MODELS=2"
Environment="OLLAMA_KEEP_ALIVE=30m"
Environment="OLLAMA_NUM_PARALLEL=2"
EOF

sudo systemctl daemon-reload && sudo systemctl enable --now ollama
```

Set `OLLAMA_NUM_THREADS` to the physical cores you can spare, leaving two for the web server and
database. Models are downloaded from the setup assistant (Round 1: Model Manager). If Ollama runs on
another machine, bind it to its private address (`OLLAMA_HOST=10.0.0.20:11434`) and firewall the port
to the Moodle servers.

### 8.2 Let Moodle reach the AI server

On **Site administration > General > Security > HTTP security**, remove the entry that covers the AI
server from **cURL blocked hosts list** (for example `127.0.0.0/8` and `localhost`, or `10.0.0.0/8`)
and add its port (`11434`) to **cURL allowed ports list**. The health check flags this; the setup
assistant can do it with one confirmed click, removing only the single address it needs.

### 8.3 Install the plugins

Upload the release zips with the plugin installer, or copy the folders (under `public/` on 5.1+),
then visit **Site administration > Notifications**. Open **Site administration > Plugins > Local
plugins > Private AI > Setup assistant**. Optionally enable the provider (**General > AI > AI
providers**), the filter (**Manage filters**) and the editor tools (**Manage TinyMCE editor
plugins**). Uninstall spokes before the hub; the hub removes all its tables, settings, files and the
index, and leaves an external pgvector database untouched.

### 8.4 Streaming through the web server

Nginx:

```nginx
location = /local/privateai/stream.php {
    include snippets/fastcgi-php.conf;
    fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    fastcgi_buffering off;
    fastcgi_request_buffering off;
    proxy_buffering off;
    gzip off;
    fastcgi_read_timeout 300s;
    fastcgi_send_timeout 300s;
    fastcgi_param HTTP_X_ACCEL_BUFFERING no;
}
```

Apache:

```apache
<Location "/local/privateai/stream.php">
    SetEnv no-gzip 1
    SetEnv proxy-sendcl 1
    ProxyTimeout 300
</Location>
```

Without these, answers arrive at once instead of word by word. Round 1 detects buffering and falls
back to short polling automatically.

### 8.5 Index storage

| Store | When |
|---|---|
| Moodle database (default) | Any supported database, up to about 200,000 chunks. Nothing to install. |
| PostgreSQL with pgvector | Large sites. Separate database, HNSW index, single-statement hybrid search. |

```bash
sudo apt-get install -y postgresql-17-pgvector
sudo -u postgres psql <<'SQL'
CREATE USER moodle_vec WITH PASSWORD 'choose-a-strong-password';
CREATE DATABASE moodle_vectors OWNER moodle_vec ENCODING 'UTF8';
\c moodle_vectors
CREATE EXTENSION IF NOT EXISTS vector;
SQL
```

Then pick **PostgreSQL with pgvector** on the storage settings page. The password is stored
encrypted and the plugin creates its table and indexes on first use. Suggested `postgresql.conf` for
a dedicated 32 GB host: `shared_buffers = 8GB`, `effective_cache_size = 20GB`, `work_mem = 64MB`,
`maintenance_work_mem = 1GB`, `random_page_cost = 1.1`, `effective_io_concurrency = 200`,
`max_wal_size = 4GB`, `checkpoint_completion_target = 0.9`.

Maintenance (names carry the Moodle table prefix):

```sql
VACUUM ANALYZE mdl_local_privateai_chunks;
REINDEX INDEX CONCURRENTLY mdl_privateai_vec_hnsw_idx;
```

### 8.6 Clusters

Enter dedicated worker host names (`gethostname()`) in **Worker servers**. Indexing and background
jobs that start elsewhere hand themselves back to the queue. Round 1 shows each node's heartbeat in
Mission Control and adds the Night-Shift window (12.7).

### 8.7 Backups

The index can always be rebuilt, so backing it up is optional. Course backups include course and
activity AI settings, and conversations when user data is included. For external pgvector:

```bash
0 3 * * * postgres pg_dump -Fc -d moodle_vectors -f /var/backups/postgres/moodle_vectors_$(date +\%F).dump && find /var/backups/postgres/ -name "moodle_vectors_*.dump" -mtime +7 -delete
```

### 8.8 Monitoring and CLI

Dashboard (requests, response times, errors, tokens per day, purpose and plugin), Background jobs,
and standard Moodle logs. Round 1 replaces the dashboard with Mission Control.

| Command | Does |
|---|---|
| `php local/privateai/cli/check.php` | Health check; exit 0 ok, 1 warnings, 2 errors |
| `php local/privateai/cli/check.php --json` | Machine-readable health for monitoring |
| `php local/privateai/cli/index.php --all` | Index every eligible course now |
| `php local/privateai/cli/index.php --course=42` | Index one course |
| `php local/privateai/cli/index.php --sync` | Pull knowledge connections now |

On Moodle 5.1+ the scripts live under `public/`. Each has a button equivalent in the admin UI.

---

## 9. UX and writing standards

### 9.1 Interaction patterns

- **Progressive disclosure:** three to five essential controls up front; advanced options in
  collapsible sections with safe defaults.
- **Guided wizards** for anything with more than one step, with one-click recommended presets and a
  readiness strip showing the next recommended action.
- **Visual workspaces** where rules, mappings or flows exist: drag-and-drop boards, node canvases,
  split-pane live previews. Every drag action has a keyboard "Move to" equivalent.
- **One-click fixes** next to every health warning. Fixes that change site configuration show
  exactly what will change and ask once.
- **Scope pills** (Site, Category, Course, Activity) so users always know where a setting applies.

### 9.2 The switch triad

Every on/off control, admin or teacher, renders through the shared `local_privateai/toggle`
template with three lines. Admin settings use `classes/admin/setting_toggle.php`, which takes the
setting name and finds the strings itself. The course settings form moves to the template with the
setup wizard (12.4):

```text
[on/off]  Guided learning
          What it does: Gives hints and questions instead of finished answers.
          Why turn it on: Students practise thinking; good for homework help.
          Server impact: None. Same model, same speed.
```

Language strings follow the pattern `<key>`, `<key>_what`, `<key>_why`, `<key>_impact`, and
optionally `<key>_help` for the help popup.

### 9.3 Voice

Warm, sincere and plain. Thank people for their work. Explain what happened, why, and what to do
next. Avoid jargon; when a technical word is needed, explain it once. Never blame the user. Strings
live in `lang/en`, sorted alphabetically.

### 9.4 Front end

Bootstrap 5.3 semantic tokens only (`bg-body`, `text-body-secondary`, `border-secondary-subtle`,
`ms-*`, `visually-hidden`, `data-bs-*`); no hard-coded light surfaces, so Moodle 5.3 dark mode works.
AMD modules ship `src`, `build` and source maps. WCAG 2.2 AA: focus rings, ARIA live regions for
streaming answers, `prefers-reduced-motion`. A unique prefix per plugin for CSS, DOM ids and data
attributes (`pai-` for the hub).

---

## 10. Moodle coverage matrix

| Moodle surface | Capability | Delivered by | Round |
|---|---|---|---|
| Course pages | Assistant drawer with sources, guided learning, study tools | `local_privateai` | Core |
| `mod_quiz`, question bank | Post-quiz coach, lockout during attempts | `local_privateai` | Core |
| `mod_quiz`, question bank | Generation into the bank, Bloom balance, fairness audit | `qbank_privateai` | R3 |
| `mod_assign`, `gradingform_rubric`, marking guide | Draft feedback, rubric generator, transparency log | `assignfeedback_privateai` | R3 |
| `mod_forum` | Thread summaries, unanswered questions, approved logistics replies | hub hook + `block_privateai_pulse` | R4 |
| `mod_book`, `mod_page` | Listen to chapter, simplify reading level, flashcards | hub action bar + `local_aivideo` (audio) | R2 |
| `mod_lesson`, H5P | Syllabus to lesson or H5P builder | `tiny_privateai` builder | R2 |
| `mod_workshop` | Pre-submission peer-review coach | `block_privateai_pulse` | R4 |
| `mod_feedback`, `mod_survey` | Anonymous theme and sentiment analysis | `report_privateai_insights` | R5 |
| `mod_bigbluebuttonbn` | Recording ingestion, transcripts, chapters, timestamped Q&A | `local_aivideo` | R2 |
| `mod_scorm`, `mod_lti` | Companion transcripts and PDFs as context | hub source provider | R2 |
| `mod_glossary`, `mod_data` | Vocabulary extraction, entry tagging and summaries | hub job handlers | R4 |
| `core_badges`, certificates | Evidence verification, skill summaries | `report_privateai_insights` | R5 |
| Calendar, completion | Deadline and next-best-activity coach | `block_privateai_study` | R4 |
| Global search | Semantic hybrid backend | `search_privateai` | R5 |
| Moodle AI subsystem | Generate, summarise, explain | `aiprovider_privateai` | Core |
| Moodle App | Drawer and study tools | `local_privateai_mobile` | R6 |

Native hooks for `mod_forum`, `mod_book`, `mod_page`, `mod_feedback`, `mod_scorm`, `mod_lti`,
`gradingform_rubric` and `core_badges` live in the hub as source providers, job handlers and
`before_footer`/`before_http_headers` hook callbacks, so no core file is patched.

---

## 11. Spoke specifications

Every spoke follows the same contract:

- `version.php` depends on `local_privateai` at the release it was built against; it degrades to a
  friendly notice when the hub is disabled or a breaker is on (`api::get_policy_state()`).
- No endpoint, model or key settings. Spoke settings are pedagogical (what, who, when), each a
  triad switch.
- Every AI call goes through `\local_privateai\api` with `component` set; long work goes through
  `api::enqueue_job()` or the spoke's own ad hoc task that calls the API.
- Own Privacy provider, Backup and Restore where it stores course data, events for every meaningful
  action, PHPUnit and Behat.

### 11.1 `local_aivideo` and `tiny_aivideo` (Round 2)

**Purpose.** Make video and audio first-class course knowledge and give teachers a private way to
create short educational videos. Two pipelines share one job engine:

- **Understand** (ROADMAP Round 2 core): transcribe uploaded audio and video and recorded
  `mod_bigbluebuttonbn` sessions with local Whisper; produce WebVTT captions; chapter and index the
  transcript so the assistant cites timestamps (`[Lecture 3, 18:45]`) that open the player at that
  moment; generate checkpoint questions at chapters; read Books and Pages aloud with local TTS; and
  run the Voice-to-Voice Language Lab (speak, transcribe, reply in character at CEFR A1 to C2, speak
  back).
- **Create**: teachers turn guidance, selected course modules and uploads into narrated slide
  explainers, animated STEM diagrams (Manim or Matplotlib), short B-roll clips, or hybrid lessons,
  always with captions.

**Targets.** Moodle 5.0 to 6.0 (`requires = 2025041400`, `supported = [500, 600]`), PHP 8.2+.

**Hub integration.** Media and transcription workers are hub connections of kind `media`
(`local_privateai_conns`), managed in the hub's Connections page with the same endpoint guard. All
planning (storyboards, chapter titles, checkpoint questions) goes through
`api::complete_structured()`; vision through `api::vision_analyze()`; indexing of transcripts through
a `source\provider_interface` registered with `register_extensions`. When the hub is absent the
plugin may fall back to `core_ai` for planning only; media work needs a media connection.
`local_only` on the hub governs everything; external video services are disabled by default, shown
only when an admin explicitly turns off local-only, and labelled as leaving the network.

**Inputs.**

| Category | Formats | Handling |
|---|---|---|
| Teacher guidance | Text, audience, duration, style preset | Tier 1 of the prompt; never truncated |
| Course content | Pages, Books, Assignments, Lessons, Quizzes, Glossaries, files | `can_access_course_module()` before extraction |
| Text | txt, md, csv, json, html, xml | File API, sanitised |
| Documents | pdf, docx, pptx, odt, rtf, epub | Pure PHP (`ZipArchive`, `SimpleXML`, PDF parser); scanned PDFs through the hub OCR connection (Round 1) |
| Images | png, jpg, webp, gif | Hub vision; forwarded to the worker for slides or image-to-video |
| Audio and video | mp3, wav, m4a, ogg, mp4, webm, mov | Media worker (Whisper, frame sampling); skipped with a clear note if no worker |
| Web links | Public URLs | Moodle `\curl`, honouring blocked hosts |

Context budget: Tier 1 guidance, Tier 2 teacher uploads (summarised or ranked), Tier 3 course
content, within the chat model's window.

**Pipelines.**

| Type | Planning | Local rendering | External (opt-in) |
|---|---|---|---|
| Transcript and captions | none | Whisper on media worker | none |
| Narrated slides | hub | HTML slides, headless Chromium, Piper or Kokoro TTS, FFmpeg | none by default |
| Diagrams and maths | hub | Generated Manim or Matplotlib, TTS, FFmpeg | none by default |
| B-roll clips | hub | ComfyUI with Wan 2.x or LTX, TTS, FFmpeg | adapter interface only |
| Hybrid lesson | hub | Mixed scenes stitched by FFmpeg, unified VTT | adapter interface only |

The planner emits a JSON storyboard; each scene has `scene_type`, `narration`, `visual_prompt`,
`duration_sec`, `asset_refs`.

**Job lifecycle (cluster safe, no `exec()` on web nodes, no reliance on `/tmp` between requests).**
`queued` -> atomic claim (`UPDATE ... SET status='extracting', claimtoken=:t WHERE id=:id AND
status='queued'`) -> `extracting` -> `planning` -> `submitting` -> `polling` (short ad hoc task
rescheduled with backoff, never blocking a worker for more than a few seconds) -> `importing`
(stream to `make_request_directory()`, store in File API `local_aivideo/videos` and `captions`) ->
`ready` or `failed`. Stale claims are reclaimed after `claimexpires`. The teacher is notified
through a message provider.

**Tables.** `local_aivideo_jobs`: `id`, `courseid`, `contextid`, `userid`, `title`, `jobkind`
(`transcribe`, `create`, `narrate`, `voicelab`), `videotype` (`auto`, `slides`, `diagram`, `broll`,
`hybrid`), `rendererbackend` (`media_worker`, `external`), `status`, `claimtoken`, `claimexpires`,
`teacherprompt`, `sourcecmids` (JSON), `sourceurls` (JSON), `contextbundle`, `storyboardjson`,
`externaljobid`, `progress`, `attempts`, `errormessage`, `timecreated`, `timemodified`.
`local_aivideo_segments`: `id`, `jobid`, `contextid`, `itemid`, `starttime`, `endtime`,
`chapter`, `text` (transcript segments for timestamp citations). `local_aivideo_logs`: `id`,
`jobid`, `stage`, `level`, `message` (no user text), `timecreated`. The 1.0 draft's `llmbackend`
column is dropped: the hub chooses the model.

**Capabilities.** `local/aivideo:generate` (editingteacher, manager), `local/aivideo:transcribe`
(editingteacher, manager), `local/aivideo:voicelab` (student and up), `local/aivideo:manage`
(manager). **Files** are served only through `local_aivideo_pluginfile()` with course access checks.

**Classes.** `ai/prompt_planner` (storyboard schema and validation), `input/context_builder`,
`input/extractor_interface`, `input/php_doc_extractor`, `input/moodle_mod_extractor`,
`input/worker_media_extractor`, `renderer/renderer_interface`, `renderer/media_worker_driver`,
`renderer/external_api_driver`, `task/process_job`, `source/transcript_provider`,
`external/create_job`, `external/get_job_status`, `privacy/provider`.

**UX.** A three-step "Make a video" wizard (what, from which material, style preset) with a live
storyboard preview the teacher can reorder by drag-and-drop before rendering; a job tray with
progress; a "Captions ready" badge on every video in the course. `tiny_aivideo` adds one editor
button that opens the same wizard and inserts the finished video.

**Release slices.** 2.0: Understand (transcripts, captions, timestamp citations, BBB ingestion,
narration). 2.1: Create (slides and diagrams). 2.2: Voice lab and B-roll.

### 11.2 `assignfeedback_privateai` (Round 3)

Feedback subplugin in the grading panel. For each criterion of the rubric or marking guide, drafts
feedback and a suggested level through `api::complete_structured()` with the submission (text,
online text, PDF and code files through the hub extractor). Drafts are visible only to graders until
a grader edits and approves; nothing reaches the student or gradebook automatically. One-click rubric
generator inside the advanced grading editor. Optional student transparency workspace logging the
student's own AI use for the teacher. Table `assignfeedback_privateai_drafts` (`assignment`,
`submission`, `criterionid`, `draft`, `suggestedlevel`, `status`, `approvedby`, `timeapproved`).
Capability `assignfeedback/privateai:draft`. Jobs run at Night-Shift for whole classes.

### 11.3 `qbank_privateai` (Round 3)

Question bank plugin. Select resources, pick types (multichoice, truefalse, match, shortanswer,
essay) and counts, preview, then save straight into a bank category with tags for Bloom level and
source. Every distractor carries an explanation. The blueprint auditor visualises Bloom distribution
for a quiz and flags ambiguous wording, cultural bias, and items that leak answers to others.
Supersedes the Moodle XML export in the hub, which stays for 4.5 sites. Capability
`qbank/privateai:generate`.

### 11.4 `mod_aisimulator` (Round 3)

Activity module with gradebook and completion. Persona templates (Socratic oral examiner, simulated
patient, vocational safety inspector, customer escalation, language partner), scenario goals and a
rubric. Text or voice (through `local_aivideo` voice lab). Transcripts are kept as attempt data with
privacy export, graded by the rubric with teacher override. Practicum logbook mode links daily
workplace entries to course theory. Tables `aisimulator`, `aisimulator_attempts`,
`aisimulator_turns`. Backup and restore with and without user data.

### 11.5 `block_privateai_study` (Round 4)

Daily five-minute warmup built from concepts missed in quizzes and checkpoints (spaced repetition,
SM-2 style intervals per concept and student), calendar deadline coach and completion
next-best-activity advice. Table `block_privateai_study_cards` (`userid`, `courseid`, `concept`,
`interval`, `ease`, `due`).

### 11.6 `block_privateai_pulse` (Round 4)

For teachers: muddiest-point briefing an hour before class from pre-reading checkpoints; one-click
three-question exit ticket with live results; forum thread summaries with unanswered questions;
suggested syllabus-grounded replies that a teacher approves; workshop peer-review coach for students.

### 11.7 `block_privateai_welcome` (Round 4)

Role-aware greeting: onboarding help for new students, quick-create wizards for teachers, Mission
Control health summary for admins. No tables.

### 11.8 `tool_privateai_ally` (Round 4)

Bulk WCAG 2.2 scan per course or category: missing alt text (filled by hub vision for approval),
heading hierarchy, contrast and dense jargon, with one-click bulk approval and undo. Accreditation
mapper: upload a standards document and get an evidence matrix linking lessons and assessments to
criteria. Plain-language weekly family summaries in the home language (K-12 preset).

### 11.9 `tool_privateai_workflows` (Round 5)

Node canvas: trigger nodes (events and conditions such as quiz grade below 60 percent, forum post
unanswered for 24 hours), AI nodes (generate study sheet, draft hint), action nodes (send message,
unlock page, add to group, notify teacher). Live test run highlights each node. Graphs are stored as
versioned JSON, executed by an event observer and ad hoc tasks, and every run is traced in X-ray.
Teacher approval node for anything student-facing.

### 11.10 `tool_privateai_pack` (Round 5)

Exports a self-contained HTML or EPUB bundle per course (summaries, narrations, flashcards,
pre-computed Q&A with sources) for USB distribution in low-bandwidth settings. Built at Night-Shift,
respects visibility and licences of each resource.

### 11.11 `report_privateai_insights` (Round 5)

Early-warning retention radar for human advisors from engagement trends and struggle topics, never
chat transcripts; `mod_feedback` and `mod_survey` open-text themes; programme curriculum tree with
prerequisite gaps; `core_badges` evidence verification; monthly leadership PDF (zero data leakage
evidence, WCAG progress, adoption). Small-cohort suppression everywhere.

### 11.12 `search_privateai` (Round 5)

Global search engine plugin that stores search documents in the hub index and answers with hybrid
search, respecting the core search access checks. Admins switch to it from the search engine
setting; falling back to the database engine is one click.

---

## 12. Round 1 technical specification (`local_privateai` 1.5.0)

Goal: remove every remaining CLI or sysadmin step from 1.0, give admins full visual observability
and instant control, and add OCR and Behat coverage. Round 1 changes the hub and touches spokes only
to honour breakers. Stages and their order are in `ROADMAP.md`.

### 12.1 Schema additions (`db/upgrade.php`, savepoints per step)

| Table | Fields | Purpose |
|---|---|---|
| `local_privateai_traces` | `id`, `traceid` char(32), `component`, `purpose`, `userid`, `contextid`, `status` char(20), `errorcode` char(60), `totalms`, `spans` text (JSON: stage, ms, outcome, counts), `timecreated` | X-ray; ids, timings and counts only |
| `local_privateai_modelops` | `id`, `connectionid`, `model`, `action` char(20) (`pull`, `delete`), `status`, `progress`, `bytesdone`, `bytestotal`, `error`, `userid`, `timecreated`, `timemodified` | Model Manager jobs |
| `local_privateai_nodes` | `id`, `hostname`, `role` char(20), `lastseen`, `info` text | Worker heartbeats |

Savepoint `2026122000` creates these tables. Privacy export and deletion, user deletion and the
nightly clean-up cover `local_privateai_traces` from the start.

`local_privateai_chunks` gains `generation` int(10) default 0 with index `gensource`. The pgvector
store gets the same column together with the index swap (12.5). The active
generation lives in config `activegeneration`. Breakers live in config (`breaker_pause`,
`breaker_lockdown`, `breaker_grounded`, each with `_by`, `_since`, `_until`, `_reason`) so they
are read from the config cache on every request without a query.

### 12.2 Circuit breakers and policy

`classes/local/policy.php` evaluates, in order: Pause All AI, Exam Lockdown (all students, or only
during scheduled windows and active quiz attempts in selected categories), Grounded-Only Lock, then
the existing course and activity rules. It is called from `api::call()`, `assistant`, `stream.php`
and every web service, so spokes inherit it with no code. `api::get_policy_state()` lets spokes hide
controls. Flipping a breaker needs `local/privateai:breakers`, asks for an optional reason and an
optional automatic end time, fires `breaker_changed`, shows a site-wide notice to staff, and can be
undone with one click. Students see a kind message explaining that AI is resting and when it
returns.

### 12.3 X-ray request tracer

`classes/local/tracer.php` opens a trace per request and records spans for the pipeline stages in
2.2. Spans store stage name, milliseconds, outcome, and counts (chunks found, chunks allowed, tokens),
never text. The X-ray page lists recent traces (report builder system report with filters for
component, status and user) and draws a colour-coded timeline with a plain-language explanation for
failures (`diagnostics::explain()` codes). The **Replay sandbox** lets an admin type a question and
run it as a chosen test user in a chosen course, with the full trace visible and nothing stored in
that user's history. Retention follows `usageretention`. The **privacy-safe diagnostic zip** bundles
versions, masked settings, health checks, node list and the last 200 error codes, with no user data
or text.

### 12.4 60-second setup wizard and auto-fixer

The six-step mform wizard becomes an AMD stepper with the same steps and a progress strip.

- **Detect:** server cores and memory from `/proc` where readable, Ollama `/api/version`, `/api/tags`
  and `/api/ps` on `127.0.0.1:11434`, `host.docker.internal:11434`, and OpenAI-compatible
  `/v1/models` on common ports (8000 vLLM, 8080 LocalAI and llama.cpp); GPU presence from loaded
  model VRAM. Nothing runs `exec()`.
- **Preset:** K-12 School, University, Corporate or Vocational, Strict Exam Mode. Each preset sets a
  hardware profile, guided learning default, quotas, history retention, insights privacy and
  breaker defaults. Presets are data (`classes/local/presets.php`) and show a before and after
  preview.
- **Fix cURL security:** shows the exact change to blocked hosts and allowed ports, applies it after
  one confirmation through `diagnostics::allow_endpoint()`, logs a config change, and can be undone.
- **Fix streaming:** a probe on `stream.php` measures time to first byte of padded events; if the
  response is buffered, the wizard switches the drawer to short polling (`streaming = poll`) and
  explains the web server change in a collapsible note for whoever runs the server.

### 12.5 Model Manager and zero-downtime index swap

- **Catalogue** (`classes/local/model_catalogue.php`): curated models with purpose, size, RAM need,
  licence and plain badges ("Best for 16 GB RAM", "Best for maths and code", "Multilingual"). The
  Model Manager page marks installed, recommended and too-large models for the detected hardware.
- **Download:** queues a `modelops` row and ad hoc task `model_pull` that streams Ollama `/api/pull`
  progress into the row; the page polls `local_privateai_model_status`. Delete and "Use for chat,
  embeddings or vision" are one click each. Pinned to worker nodes when configured.
- **Blue and green index:** choosing a new embedding model starts `index_rebuild` for generation
  `N+1` alongside `N`; search keeps reading `N`; when done, `activegeneration` flips atomically and a
  cleanup task drops `N`. Mission Control shows progress and lets the admin cancel.

### 12.6 Mission Control

Replaces `admin_stats.php` as the landing page (the old URL redirects).

- **Topology strip:** Users -> Scrubber -> Queue -> AI servers, as an SVG drawn from live data with
  latency p50 and p95, error rate, queue depth, and node heartbeats.
- **Breaker deck:** the three breakers as large triad switches.
- **Gap radar:** unindexed or stale courses, files without a text layer (OCR candidates), embedding
  model mismatch, failing connections, models missing for a purpose, idle overnight capacity. Each
  item has a one-click action.
- **Health:** the existing checks with fixes, plus the diagnostic zip button.

### 12.7 PII scrubber, Night-Shift and OCR

- **Scrubber** (`classes/local/scrubber.php`): patterns for emails, phone numbers, institutional id
  formats (configurable by example, not regex), and names of users who share a context with the
  asker. Replacements are stable placeholders, restored in the answer for the asking user only. On
  by default for all presets; the triad explains the small CPU cost.
- **Night-Shift** (`classes/local/schedule_guard.php`): a time window in site time; heavy job types
  (full index, OCR, model pull, batch grading, video) wait for it unless an admin presses "Run now".
  Shares the requeue pattern with `node_guard`.
- **OCR:** connection kind `ocr` with drivers `tesseract_http` (a small worker over HTTP) and
  `vision` (the hub vision model page by page). Files without a text layer are queued for OCR at
  Night-Shift and indexed as normal chunks.

### 12.8 Demo course, evaluation harness and Behat

- **Demo course:** one click creates a hidden sandbox course with sample pages, a book, a quiz and a
  forum so admins can try everything safely; one click removes it.
- **Evaluation harness:** a golden set of questions per course (written by the teacher or generated
  from the demo course) scored for groundedness and citation accuracy; results compare models before
  switching.
- **Behat:** features for the wizard, auto-fixer (mocked endpoint), breakers, drawer answer with
  sources (`transport::set_mock()`), X-ray timeline, Model Manager progress and course settings.
  Wired into CI for every plugin.

### 12.9 New web services, events and strings

Web services: `local_privateai_breaker_set`, `local_privateai_model_action`,
`local_privateai_model_status`, `local_privateai_trace_get`, `local_privateai_replay`,
`local_privateai_gap_action`, `local_privateai_probe`. Events: `breaker_changed`,
`model_action_requested`, `index_generation_swapped`, `trace_replayed`,
`diagnostic_bundle_downloaded`. Every new switch ships `_what`, `_why`, `_impact` and `_help`
strings.

### 12.10 Done when

All six admin journeys (install to first answer, fix cURL, download a model, flip a breaker, trace a
failed answer, swap embeddings) work without a terminal; PHPUnit and Behat pass on Moodle 4.5, 5.0
and 5.3 with PostgreSQL and MariaDB; `moodle-plugin-ci` reports zero warnings; `UPGRADING.md`,
`CHANGELOG.md`, `README.md` and this file are updated; release 1.5.0 is tagged.

---

## 13. Enterprise parity and horizon (Round 6 and later)

Commercial AI platforms sell capability, convenience and governance. The suite matches each on the
institution's own hardware:

| Area | Commercial offer | Private AI answer | Where |
|---|---|---|---|
| Model choice and routing | Many hosted models | Any local or institutional model; per purpose and per category routing; Model Manager | Hub, R1, R5 |
| Grounding | File uploads, connectors | Course-aware hybrid index with query-time access checks, knowledge connections | Hub |
| Multimodal | Vision, voice, video | Vision model, Whisper, TTS, local video generation | Hub, R2 |
| Agents and tools | Tool calling, actions | Hub tools, visual workflows, Moodle actions with approval | Hub, R5 |
| Observability | Usage dashboards | Mission Control, X-ray, replay sandbox, usage ledger | R1 |
| Safety and governance | Admin consoles | Breakers, scrubber, guardrails, small-cohort suppression, leadership reports | R1, R5 |
| Quality assurance | Evaluations | Golden-set harness and model comparison | R1 |
| Developer platform | API keys and SDKs | PHP API, hook, web services; campus OpenAI-compatible gateway | Hub, R6 |
| Customisation | Fine-tuning | Local adapter tuning studio | R6 |
| Mobile | Apps | Moodle App add-on | R6 |

Horizon spokes (specified at this level until scheduled):

- **`tool_privateai_gateway`:** OpenAI-compatible `/v1/chat/completions`, `/v1/embeddings` and
  `/v1/models` endpoints served by Moodle for campus tools, with per-department keys, quotas,
  scrubber, breakers and X-ray applied. Keeps the campus off commercial APIs.
- **`aiplacement_privateai`:** brings drawer features into Moodle's own AI placements for sites
  that prefer core UI.
- **`tool_privateai_tune`:** collects teacher-approved question and answer pairs and trains small
  LoRA adapters on a GPU worker; adapters are served by Ollama and compared in the evaluation harness
  before use.
- **`local_privateai_mobile`:** Moodle App add-on (`db/mobile.php`) for the drawer, study tools and
  voice lab.
- **Tool bridge:** expose approved hub tools over the Model Context Protocol on the private network
  so institutional agents can use Moodle data under the same access checks.
- **Federation:** optional sharing of anonymised evaluation results and guardrail recipes between
  institutions through the community recipe exchange (signed bundles).

---

## 14. Engineering gates, versioning and release

- **Design first:** `install.xml`, `upgrade.php`, `access.php` and privacy metadata before UI.
- **CI** (`.github/workflows/ci.yml`): every plugin tested on its own with its hub dependency;
  Moodle 4.5, 5.0 and 5.3 on PostgreSQL 17 and MariaDB 11.4; 5.1 and 5.2 on PostgreSQL; `main`
  experimental. PHP lint, PHPMD, `phpcs --max-warnings 0`, PHPDoc, validate, savepoints, Mustache,
  Grunt, PHPUnit and Behat. One required gate, `ci-result`.
- **PR hygiene** (`.github/workflows/pr-hygiene.yml`) keeps pull request text clean.
- **Release** (`.github/workflows/release.yml`): when `local/privateai/version.php` changes on
  `main`, tag `v<release>`, build every plugin zip plus the all-in-one suite zip with
  `bin/build-release.sh`, publish a GitHub release with the `CHANGELOG.md` section; pre-release when
  maturity is alpha or beta.
- **Versioning:** all plugins share one release number and are released together. API versioning
  per 5.1.
- **Strings:** every user-facing text in `lang/en`, sorted, with `_help` for non-technical readers.
- **Licence and credits:** GPL v3 or later; author and copyright Nexterday; "Use at your own risk."

---

## 15. Decisions, resolved conflicts and open questions

Resolved during consolidation (December 2026):

1. **Old runbook layout.** The earlier runbook described `ollama_client`, `node_guard` and a single
   chunks table as the whole hub. Section 4 now records the 1.0.0 code as built (backend factory,
   stores, six tables, seven web services).
2. **Hub purity for `local_aivideo`.** The original video spec gave the spoke its own LLM router,
   worker URL and external backends. Media workers are now hub connections, planning goes through
   the hub API, and external services are off unless local-only is switched off. This keeps the
   spoke zero-config.
3. **Two descriptions of `local_aivideo`.** The roadmap described transcription and captions; the
   video spec described video creation. Both are kept as the Understand and Create pipelines, with
   Understand shipped first.
4. **Version range.** The hub stays 4.5 to 5.3 (6.0dev tested, not yet declared). Spokes that depend
   on `core_ai` or 5.0 APIs (`aiprovider_privateai`, `local_aivideo`, `aiplacement_privateai`)
   require 5.0.
5. **CLI.** CLI scripts remain for sysadmins, but every action they do has a UI equivalent by the end
   of Round 1, and no document tells a teacher or admin to use a terminal as the only route.
6. **Changelog name.** `CHANGES.md` is now `CHANGELOG.md`.

Open questions for the maintainer:

- Should Exam Lockdown also offer a "teachers keep AI" option during lockdown, or block every role?
- Which national id formats should the scrubber ship examples for in 1.5.0?
- Is a GPU media worker reference container (Whisper, Piper, FFmpeg, ComfyUI) part of this
  repository or a separate one?
