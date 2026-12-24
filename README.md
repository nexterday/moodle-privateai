<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Private AI for Moodle

**Course-grounded, ethical AI running entirely on your institution's own hardware—built for schools, universities, and training centers that believe modern educational tools should be private, accessible, and forever free.**

- **Moodle Support:** Moodle 4.5 LTS to 5.3
- **License:** GNU General Public License v3.0 (GPLv3)
- **Cost:** Free and open source (GPL v3 or later). No token fees from us.
- **Privacy:** Stays in your network as long as you connect only servers in your network, which is the default
- **Current release:** 1.5.2 (2026122203). Items marked *(Round N)* below are planned, not yet released.

---

## Why Private AI Exists

Private AI began with a simple question: whether a standard Moodle server on modest hardware (even a 16 GB CPU-only machine) could run helpful, course-grounded AI without sending a single byte of student data to a commercial cloud or paying per-token fees.

As teachers, sysadmins, and tinkerers began testing and shaping it, the mission became unmistakable: **schools, universities, and training organizations should never have to choose between student privacy, their budget, and great learning tools.**

The suite is built on four promises:

1. **Free and Open Source:** The suite is released under the GNU GPL v3 or later. You can use, study, change and share it. Running your own models costs no token fees, only hardware and electricity.
2. **Built for Those Who Can't Afford Commercial AI:** Under-funded public schools, community colleges, non-profits, and institutions in developing regions deserve the exact same capabilities as wealthy organizations—even without expensive GPUs.
3. **Ethics & Data Sovereignty First:** Your students' questions, essays, grades, and course materials belong to your institution alone. Everything stays on networks you control, protected by strict enrolment and role checks at the exact moment every question is asked.
4. **Fool-Proof by Design ("Zero Tech-Savvy Required"):** You shouldn't need a DevOps team or an AI engineering degree to run AI in Moodle. Every plugin in this suite is designed to be installed, customized, monitored, and expanded using plain-English wizards, drag-and-drop builders, visual node canvases, self-explaining toggles, and 1-click fixes.

> [!NOTE]
> **About this project**
>
> Private AI is a hobby project that I started more than two years ago. It is still evolving, as far as my free time allows.
>
> Many features began as ideas that came up along the way and seemed worth trying. I am not an AI expert or scientist, so expect some of them to be a bit far-fetched, or not all that useful in Moodle.
>
> Some features came out of informal conversations with my work colleagues about AI in academia, so credit goes to them too.
>
> Ideas, feature requests and suggestions for improvement are always welcome.

---

## Architecture & Ecosystem

Private AI uses a **Hub-and-Spoke architecture** delivering 100% coverage across Moodle's activities, blocks, and subsystems. Only the core hub (`local_privateai`) is required; every specialized sub-plugin connects automatically to the hub through one versioned API (`\local_privateai\api`), inheriting your hardware limits, privacy rules, and teacher guardrails with zero duplicate setup.

```text
[ Students, Teachers & Admins in Moodle ]
                   │
   ┌───────────────┼───────────────┐
   ▼               ▼               ▼
[ Spokes ]   [ Assistant ]   [ Moodle Core ]
(TinyMCE,    (Course Drawer,  (AI Subsystem,
 Video,       Study Coach,     Global Search,
 Grading,     Simulators,      Forums, Books,
 Ally, Blocks) Workflows)      Quizzes, BBB)
   └───────────────┼───────────────┘
                   ▼
   ┌───────────────────────────────┐
   │    local_privateai (HUB)      │
   │ • Enrolment & Role Gatekeeper │
   │ • PII Scrubber & Guardrails   │
   │ • RAG Vector Index & Queue    │
   │ • Mission Control & X-Ray     │
   └───────────────┬───────────────┘
                   ▼
   [ Your Local AI Server (Ollama / vLLM / LocalAI / Whisper) ]
        (In your own network, unless an administrator allows another server)
```

### Core Plugins

| Plugin | Folder | Role | Moodle |
| :--- | :--- | :--- | :--- |
| **`local_privateai`** | `local/privateai` | **The Hub:** AI connections, RAG content index, student assistant drawer, teacher guardrails, admin Mission Control, native activity hooks, and developer SDK. | 4.5 to 5.3 |
| **`aiprovider_privateai`** | `ai/provider/privateai` | **Moodle AI Provider:** Connects Moodle 5.0+ native AI tools (generate, summarise, explain) directly to your local hub. | 5.0 to 5.3 |
| **`filter_privateai`** | `filter/privateai` | **Inline Checkpoints:** Turns simple shortcodes in any Moodle text into interactive self-check questions, flashcards, and concept maps. | 4.5 to 5.3 |
| **`tiny_privateai`** | `lib/editor/tiny/plugins/privateai` | **Editor Co-Pilot:** Improve, simplify, shorten, translate, draft rubrics, generate alt-text, and apply neurodiversity adaptations inside TinyMCE. | 4.5 to 5.3 |

*(Note: On Moodle 5.1 and later, plugin folders reside under `public/`.)*

### Expanding Modular Spokes (Full Moodle Ecosystem Coverage)

To give institutions complete Moodle coverage without bloating the core, additional capabilities are built as optional zero-config spokes, released in rounds:

* **`local_aivideo`:** Local Whisper transcription, `.vtt` auto-captions, timestamped video RAG citations, `mod_bigbluebuttonbn` session ingestion, `mod_book`/`mod_page` audio narration, and voice-to-voice language labs, plus teacher video creation (narrated slides, STEM animations) on a local media worker, with a `tiny_aivideo` editor button.
* **`assignfeedback_privateai`:** Rubric-aware draft feedback inside Moodle's assignment grading panel (strict human-in-the-loop teacher approval).
* **`qbank_privateai`:** Direct Question Bank generator with Bloom's Taxonomy levels and exam fairness auditing.
* **`mod_aisimulator`:** Graded or ungraded roleplay activities (oral defense, language partners, simulated patients, customer scenarios) with gradebook integration.
* **`block_privateai_study`, `block_privateai_pulse` & `block_privateai_welcome`:** Student spaced-repetition daily warmups + calendar deadline coach, live teacher "Muddiest Point" exit tickets + `mod_forum` summarizer, and a role-adaptive campus concierge block.
* **`tool_privateai_ally`:** 1-click WCAG 2.2 accessibility auto-fixer (bulk alt-text, heading repair) and accreditation/curriculum standards evidence mapper.
* **`tool_privateai_workflows`:** Drag-and-drop visual node builder (*Trigger -> AI Brain -> Moodle Action*) for no-code automation.
* **`report_privateai_insights` & `tool_privateai_pack`:** Early-warning retention radar, `mod_feedback` sentiment analysis, leadership compliance PDFs, and offline USB course packs for low-bandwidth schools.
* **`search_privateai`:** Semantic hybrid vector backend for Moodle Global Search.

---

## Complete Native Moodle Activity & Subsystem Coverage

Private AI integrates directly into the tools educators and learners already use every day:

* **Assignments & Rubrics (`mod_assign`, `gradingform_rubric`):** Rubric-assisted feedback drafts, 1-click rubric generation inside Advanced Grading, and optional student AI transparency logs.
* **Quizzes & Question Bank (`mod_quiz`, `qbank`):** Direct Question Bank generation, Bloom's Taxonomy balancing, post-quiz review coach, and automatic assistant lockout during active quiz attempts.
* **Forums & Workshops (`mod_forum`, `mod_workshop`):** 1-click thread summaries highlighting unanswered questions, syllabus-grounded logistics replies, and private pre-submission peer-review coaching.
* **Books, Pages & Lessons (`mod_book`, `mod_page`, `mod_lesson`, H5P):** Top-of-page "Listen to Chapter" audio narration, reading-level simplification, flashcard generation, and drag-and-drop syllabus-to-course/H5P builders.
* **Virtual Classrooms & External Packages (`mod_bigbluebuttonbn`, `mod_scorm`, `mod_lti`):** Automatic transcript/chapter indexing for recorded sessions and companion context files for iframe-embedded SCORM/LTI packages.
* **Course Evaluations, Glossaries & Badges (`mod_feedback`, `mod_glossary`, `mod_data`, `core_badges`):** Anonymous end-of-semester feedback theme analysis, auto-populated glossaries, and Open Badge portfolio evidence verification.

---

## Key Features & Fool-Proof Control

### For Students
* **Course-Grounded Assistant Drawer:** Answers strictly from materials the student is enrolled in, complete with numbered source citations (timestamped video links arrive with `local_aivideo` in Round 2).
* **Guided Learning (Socratic Mode):** Gives hints, explanations, and step-by-step scaffolding rather than handing over homework answers.
* **Study & Retention Toolkit:** 1-click summaries, flashcards, post-quiz review coaching, and live answers about personal deadlines and grades. Concept maps *(Round 2)* and daily 5-minute spaced-repetition warmups *(Round 4)*.
* **Moodle App & Offline Ready:** Moodle App add-on *(Round 6)* and self-contained offline HTML/EPUB USB bundles for low-bandwidth regions *(Round 5)*.

### For Teachers
* **Visual Guardrails & Dial Controls:** Set AI personality, reading level, response length, allowed topics, daily student quotas, and exam availability windows per course, activity, or block.
* **Instructional Co-Pilot:** Moodle XML quiz generation, rubric drafts and alt text in the editor, and privacy-safe course insights showing unanswered student questions. Neurodiversity adaptations and drag-and-drop course scaffolding *(Round 2)*, direct Question Bank generation *(Round 3)*.
* **Backup & Restore Native:** All course AI settings travel cleanly with Moodle course backups.

### For Administrators ("Mission Control")
* **60-Second Guided Setup Wizard:** Auto-detects server hardware and local Ollama ports, applies institutional presets (*K-12*, *University*, *Corporate/Vocational*, *Exam Mode*), and configures cURL security in 1 click. Every change is shown before it is made and can be undone.
* **In-Moodle Ollama Model Manager:** Browse, download, remove, and switch curated open-source models from the Moodle UI without SSH.
* **Full Control & Instant Circuit Breakers:** Pause all AI site-wide, trigger a campus-wide Exam Lockdown, or lock every course to strict grounded-only mode with a single click, with an optional end time and one-click undo.
* **Self-Explaining Toggles:** Every setting explains *what it does*, *why you might turn it on or off*, and its *server hardware impact* in plain language.
* **Mission Control:** One home for every admin page, with the next recommended action, a live topology with response times and error rates, the breaker deck and a gap radar whose findings each come with a one-click fix.
* **Settings Studio:** Every setting in six sections, serious ones apart, with a review of all changes before anything is saved.
* **Demo Course & Model Tests:** Create a hidden sample course with one click, and compare models on your own test questions for grounded answers, right citations and speed before learners use them.
* **X-Ray Tracing & Health Checks:** Visual step-by-step request timelines, replay sandbox, health checks with fixes, and 1-click privacy-safe diagnostic bundles—no server log hunting required.
* **Privacy Filter:** Names, e-mail addresses, phone numbers and institutional ids are replaced with placeholders before a prompt reaches any model, and put back in the answer for the asker only.
* **Cluster Worker Pinning & Night-Shift Scheduling:** Pin heavy indexing, OCR, and video transcription to dedicated worker nodes, and let them wait for an off-peak window so student chat stays instant.
* **Text Recognition for Scans:** Scanned PDFs and photographed worksheets are read by a small Tesseract worker or the vision model and indexed like any other file.

---

## Hardware Profiles

A standard CPU-only server with **8 cores and 16 GB of RAM** comfortably runs the **Small** profile. The Setup Assistant automatically recommends the best profile for your hardware:

| Profile | Typical Server | Chat Model | Embeddings | Vision |
| :--- | :--- | :--- | :--- | :--- |
| **Tiny** | 4 cores, 8 GB RAM (shared with Moodle) | `qwen2.5:1.5b` | `nomic-embed-text` | None |
| **Small** | 4 to 8 cores, 16 GB RAM | `qwen2.5:3b` | `nomic-embed-text` | `moondream` |
| **Standard** | 8 cores, 32 GB RAM | `qwen2.5:7b` | `nomic-embed-text` | `qwen2.5vl:7b` |
| **GPU** | Server with an 8 GB+ GPU | `qwen2.5:14b` | `bge-m3` | `qwen2.5vl:7b` |

*(Changing the embedding model needs a new index. It is prepared in the background, and answers use the current one until it is complete.)*

---

## Quick Start Installation

1. **Start Your Local AI Engine:**
   Install Ollama (or a compatible local OpenAI-style server), bind it to `127.0.0.1:11434` (or a private LAN IP), and set `OLLAMA_NUM_THREADS` to your available physical CPU cores.
2. **Allow Local Connection in Moodle HTTP Security:**
   Nothing to do by hand: the setup assistant shows the exact change to Moodle's HTTP security settings and makes it after you confirm. To do it yourself, see [`docs/OPERATIONS.md`](docs/OPERATIONS.md).
3. **Install the Plugins:**
   Copy the plugin folders into your Moodle directory (or upload the release `.zip` files via the Moodle Plugin Installer) and run **Site administration > Notifications** (or `php admin/cli/upgrade.php`).
4. **Run the Setup Assistant:**
   Open **Site administration > Plugins > Local plugins > Private AI > Setup assistant** and follow the six guided steps.
5. **Build Your First Course Index:**
   The setup assistant's last step starts indexing in the background. Sysadmins who prefer a terminal can run `php local/privateai/cli/index.php --all`.

Optional: enable the provider on **Site administration > General > AI > AI providers**, the filter on **Manage filters**, and the editor tools on **Manage TinyMCE editor plugins**.

### Requirements

* Moodle 4.5 LTS to 5.3. The AI provider needs Moodle 5.0 or later.
* PHP and database as required by your Moodle version (PostgreSQL, MariaDB or MySQL).
* An AI server on your own machine or network: [Ollama](https://ollama.com), or any OpenAI-compatible server (vLLM, LocalAI, llama.cpp server, an institutional AI centre).
* Optional: `pdftotext` (poppler-utils) for better PDF extraction.

### Uninstalling

Uninstall the optional plugins first, then `local_privateai`, on **Site administration > Plugins > Plugins overview**. All tables, settings, files and the index are removed. An external pgvector database is left untouched.

### Web Server Streaming Note (SSE)

Answers stream smoothly via Server-Sent Events (`local/privateai/stream.php`). For best results:

* **Nginx:** Set `fastcgi_buffering off;` and `gzip off;` for `/local/privateai/stream.php`.
* **Apache:** Set `SetEnv no-gzip 1` for that path.

*(The setup assistant tests this. If buffering cannot be changed, the browser asks for the text once per second instead.)*

### Vector Index Storage Options

* **Moodle Database (Default):** Works out of the box on PostgreSQL, MariaDB, and MySQL up to ~200,000 content chunks with zero extra dependencies.
* **PostgreSQL + pgvector:** Recommended for large universities, offering HNSW indexing and single-query hybrid search.

---

## Security & Privacy Guarantees

* **Network Endpoint Guard:** Connections are strictly restricted to `localhost`, `127.x`, `::1`, `host.docker.internal`, and RFC 1918 private networks by default. Any external host requires an explicit, clearly labeled admin opt-in.
* **Query-Time Access Verification:** Every retrieved document chunk is verified against the asking user's current enrolment, group membership, activity visibility, and `readprivate` capabilities *at the exact moment of the query*.
* **Privacy Filter and Its Limits:** A built-in filter replaces names of people in the course, e-mail addresses, phone numbers, and ids in the formats you set before prompts reach the model. It lowers the risk but does not make a text anonymous: it misses first names on their own, people who are not in the course, unusual spellings, and anything shown in pictures. Text for the search index is filtered only when the search model runs outside your network.
* **Encrypted Secrets:** API tokens and database credentials are encrypted using Moodle's core encryption API and never exposed to the browser. Extra headers of a REST source are not encrypted, so keys belong in the key field.
* **Exam Protection:** The student assistant, the study tools and Moodle's AI buttons that use Private AI automatically lock during active Moodle quiz attempts and respect teacher-defined availability windows; the exam lockdown covers the whole site or chosen course categories.
* **Logs, Conversations & Privacy API:** System events log IDs only (never prompt text). The conversations of learners with the assistant are stored in Moodle, for 90 days unless you change it. Full GDPR/Privacy API data export and deletion are built in, and student cohorts smaller than three are hidden from aggregate insights.

---

## Developer SDK & Extending the Suite

Other Moodle plugins can leverage Private AI's models, vector index, and admin policies instead of building their own AI infrastructure:

* **Moodle AI Subsystem (Moodle 5.0+):** Works automatically via `aiprovider_privateai`.
* **Versioned PHP API (`\local_privateai\api`):** Call `query()`, `stream()`, `search()`, `embed()`, `chat()`, `complete_structured()`, `vision_analyze()`, or `enqueue_job()`.
* **Extension Hook (`register_extensions`):** Index custom activity modules, register new assistant tools, or add background job workers.
* **Web Services (`local_privateai_*`):** External functions ready for AJAX, external integrations, and the Moodle App.

See [`local/privateai/SDK.md`](local/privateai/SDK.md) for code examples and [`local/privateai/UPGRADING.md`](local/privateai/UPGRADING.md) for API changes.

### Capabilities

| Capability | Default roles | Purpose |
| :--- | :--- | :--- |
| `local/privateai:use` | Student, teacher, editing teacher, manager | Use the assistant and study tools |
| `local/privateai:readprivate` | Teacher, editing teacher, manager | See private and other groups' content in answers |
| `local/privateai:generatequiz` | Editing teacher, manager | Generate quiz questions |
| `local/privateai:useteachertools` | Teacher, editing teacher, manager | Teacher tools such as missing submissions |
| `local/privateai:configure` | Editing teacher, manager | Change AI settings of a course, activity or block |
| `local/privateai:viewinsights` | Teacher, editing teacher, manager | See course insights |
| `local/privateai:manage` | Manager | Manage connections, clients and the index |
| `local/privateai:breakers` | Manager | Pause AI, lock it for exams or allow grounded answers only |
| `local/privateai:missioncontrol` | Manager | Open Mission Control and X-ray: who made an AI request, its stages and timings |
| `tiny/privateai:use` | Teacher, editing teacher, manager | Use the editor tools |

---

## Screenshots

| Setup assistant | Course assistant |
| :---: | :---: |
| ![Setup assistant](docs/screenshots/setup.svg) | ![Course assistant](docs/screenshots/assistant.svg) |
| **Course AI settings** | **Knowledge field mapping** |
| ![Course AI settings](docs/screenshots/course-settings.svg) | ![Field mapping](docs/screenshots/mapping.svg) |
| **Mission Control** | **Safety controls** |
| ![Mission Control](docs/screenshots/mission-control.png) | ![Safety controls](docs/screenshots/safety-controls.png) |
| **Settings Studio** | **X-ray** |
| ![Settings Studio](docs/screenshots/settings-studio.png) | ![X-ray](docs/screenshots/x-ray.png) |
| **Model tests and demo course** | |
| ![Model tests](docs/screenshots/model-tests.png) | |

*(Drawings of the first four pages; the others were taken on a test site with a stand-in for the AI server, so times and counts are not typical.)*

---

## Known Limitations (1.5.2)

* **Not yet tried with a real AI model.** The automated tests use a stand-in for the AI server, so there are no measured figures for answer quality or speed.
* Answer quality depends on the model. Small CPU models are good at grounded answers and summaries, less so at long reasoning.
* Scanned PDFs without a text layer need a text recognition connection (a Tesseract worker or a vision model) before they are indexed.
* The automated tests (PHPUnit and Behat) use a stand-in for the AI server. Try real models, text recognition workers and pgvector on a test site before you rely on them.
* Model tests compare the words of an answer with the course material. They do not understand meaning, so read some answers yourself before you decide.
* Streaming over one connection needs the web server settings above; without them the browser asks for the text once per second.

---

## Documentation Map

| Document | What it holds |
| :--- | :--- |
| [`docs/OPERATIONS.md`](docs/OPERATIONS.md) | Running the AI server: hardware, HTTP security, streaming, pgvector, clusters, backups |
| [`CHANGELOG.md`](CHANGELOG.md) | Changes per release |
| [`local/privateai/SDK.md`](local/privateai/SDK.md) | Building on the hub |
| [`CONTRIBUTING.md`](CONTRIBUTING.md), [`SECURITY.md`](SECURITY.md) | How to help, how to report a vulnerability |

---

## CLI Reference & Operations

| Command | Description |
| :--- | :--- |
| `php local/privateai/cli/check.php` | Run system health check (`0` = OK, `1` = Warning, `2` = Error) |
| `php local/privateai/cli/check.php --json` | Output machine-readable health status for monitoring tools |
| `php local/privateai/cli/index.php --all` | Index all eligible courses immediately |
| `php local/privateai/cli/index.php --course=42` | Index a single course by ID |
| `php local/privateai/cli/index.php --sync` | Sync external REST/database knowledge connections |

Every command has a button in the admin interface. The full sysadmin guide (Ollama, HTTP security, streaming, pgvector, clusters, backups, monitoring) is [`docs/OPERATIONS.md`](docs/OPERATIONS.md).

---

## Contributing & License

Contributions, translations, prompt presets, and accessibility improvements are warmly welcomed! Please read [`CONTRIBUTING.md`](CONTRIBUTING.md) and [`SECURITY.md`](SECURITY.md) in the repository before submitting pull requests.

This project is licensed under the **GNU General Public License v3.0 or later** — see [`LICENSE`](LICENSE) for details.

Author and copyright: [Nexterday](https://github.com/Nexterday). Use at your own risk.
