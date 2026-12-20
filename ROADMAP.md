<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Private AI for Moodle: Enterprise Roadmap & Next-Stage Blueprint (v2.0+)

> **For contributors:** This document defines the multi-phase evolution of the `local_privateai` suite from its `1.0.0` (2026121400) production release into a comprehensive, enterprise-grade Moodle AI ecosystem with 100% coverage of Moodle activities, blocks, and subsystems. Every feature, sub-plugin, and UI component must strictly obey our founding principles: **100% free forever, strict data sovereignty, accessible on modest hardware, and completely fool-proof for non-technical educators and administrators.**

> **Technical detail** for every item below (schemas, classes, web services, acceptance criteria) lives in [`docs/MASTER_SPEC.md`](docs/MASTER_SPEC.md). This file holds scope, order and progress.

## Progress Tracker

| Round | Release | Scope | Status |
| :--- | :--- | :--- | :--- |
| Core | 1.0.0 (2026121400) | Hub, AI provider, filter, editor co-pilot | Released |
| Round 1 | `local_privateai` 1.5.0 | Frictionless core, Mission Control, X-ray, breakers, scrubber, OCR, Behat | Planned, stages R1.0 to R1.7 below; awaiting go-ahead |
| Round 2 | 2.0.0 | `local_aivideo` + `tiny_aivideo`, inclusive authoring | Specified (MASTER_SPEC 11.1) |
| Round 3 | 2.x | `assignfeedback_privateai`, `qbank_privateai`, `mod_aisimulator` | Specified |
| Round 4 | 2.x | Study, pulse and welcome blocks, `tool_privateai_ally` | Specified |
| Round 5 | 2.x | Workflows, offline packs, insights report, semantic search, multi-tenant governance | Specified |
| Round 6 | 3.0 | Horizon: campus gateway, AI placement, tuning studio, Moodle App add-on | Outlined (MASTER_SPEC 13) |

Updated December 2026 during the documentation consolidation.

---

## 1. Non-Negotiable Engineering & UX Principles

Before implementing any feature in any round, verify that it satisfies these four architectural rules:

1. **Zero Tech-Savvy Required ("Fool-Proof UX"):**
   - Never force admins or teachers to edit JSON, run CLI commands, or write system prompts to use core features.
   - Replace dense configuration tables with **guided step-by-step wizards**, **drag-and-drop builders**, and **visual node canvases**.
   - Every toggle switch must display three plain-English micro-lines: *What it does*, *Why turn it on/off*, and *Server hardware impact*.
2. **Hub-and-Spoke Purity:**
   - Only `local_privateai` talks to AI models, vector stores, and external knowledge sources.
   - All sub-plugins (spokes) must require **zero AI configuration**—they call `\local_privateai\api` and automatically inherit hardware profiles, rate limits, PII scrubbing, and teacher guardrails.
3. **Full Control & Instant Safety ("Circuit Breakers"):**
   - Admins must have instant, reversible master controls at every stage (Pause All AI, Campus-Wide Exam Lockdown, Strict Grounded-Only Lock) plus visual X-ray tracing so nothing ever feels opaque or "out of control."
4. **Moodle Native Compliance:**
   - Maintain compatibility across **Moodle 4.5 LTS to 5.3** (respecting `public/` directory layouts on 5.1+).
   - Support Moodle's Privacy API, Task API (adhoc/scheduled tasks + worker pinning), Backup/Restore API, Capabilities, PHPUnit, and Behat CI gates with zero warnings.

---

## 2. Complete Modular Sub-Plugin Architecture (100% Moodle Surface Coverage)

| Plugin | Folder | Role & Core Capabilities | Target Round |
| :--- | :--- | :--- | :--- |
| **`local_privateai`** | `local/privateai` | **Core Hub:** AI connections, RAG index, student drawer, teacher guardrails, Mission Control, X-ray debugger, Model Manager, native activity hooks (`mod_forum`, `mod_book`, `mod_page`, `mod_feedback`, `mod_scorm`, `mod_lti`, `gradingform_rubric`, `core_badges`), and versioned SDK. | Core (v1.0 -> v2.0) |
| **`aiprovider_privateai`** | `ai/provider/privateai` | **Moodle AI Subsystem Provider:** Powers Moodle 5.0+ native AI actions (generate, summarise, explain). | Core (v1.0) |
| **`filter_privateai`** | `filter/privateai` | **Inline Checkpoints:** Shortcodes turning any Moodle text into interactive self-check questions, flashcards, and concept maps. | Core (v1.0 -> R1) |
| **`tiny_privateai`** | `lib/editor/tiny/plugins/privateai` | **Editor Co-Pilot:** Rewrite, simplify, shorten, translate, draft rubrics, generate alt-text, and IEP neurodiversity adaptations in TinyMCE. | Core (v1.0 -> R1) |
| **`local_aivideo`** | `local/aivideo` | **Multimedia, Voice & Virtual Classroom Spoke:** *Understand* pipeline (local Whisper transcription, `.vtt` auto-captions, timestamped video RAG citations, `mod_bigbluebuttonbn` auto-ingestion, interactive video checkpoints, `mod_book`/`mod_page` audio narration, Voice-to-Voice Language Lab) and *Create* pipeline (narrated slide explainers, animated STEM diagrams, B-roll and hybrid lessons rendered on a local media worker, always captioned). Moodle 5.0+. | Round 2 |
| **`tiny_aivideo`** | `lib/editor/tiny/plugins/aivideo` | **Video Editor Button:** Opens the "Make a video" wizard from TinyMCE and inserts the finished, captioned video. | Round 2 |
| **`assignfeedback_privateai`** | `mod/assign/feedback/privateai` | **Assignment Grading Co-Pilot:** Rubric-aware draft feedback and suggested criterion scores inside `mod_assign` (strict human-in-the-loop teacher approval). | Round 3 |
| **`qbank_privateai`** | `question/bank/privateai` | **Question Bank Architect:** Direct Question Bank generator with Bloom's Taxonomy tagging, distractor explanations, and exam fairness auditing. | Round 3 |
| **`mod_aisimulator`** | `mod/aisimulator` | **Interactive Roleplay & Oral Exam Activity:** Graded or ungraded simulations (oral defense, language partner, simulated patient, customer scenario) with gradebook & completion tracking. | Round 3 |
| **`block_privateai_study`** | `blocks/privateai_study` | **Student Study, Spaced-Repetition & Completion Block:** Personalized "Daily 5-Minute Warmup" from missed concepts, Moodle Calendar deadline coach, and Activity Completion next-best-action advisor. | Round 4 |
| **`block_privateai_pulse`** | `blocks/privateai_pulse` | **Teacher Live Classroom Block:** Pre-class "Muddiest Point" briefing, 1-click live classroom Exit Tickets, and `mod_forum` thread summarizer. | Round 4 |
| **`block_privateai_welcome`** | `blocks/privateai_welcome` | **Role-Adaptive Campus Concierge Block:** Greets new students with LMS onboarding help, teachers with quick-create wizards, and admins with live Mission Control health badges. | Round 4 |
| **`tool_privateai_ally`** | `admin/tool/privateai_ally` | **Accessibility & Accreditation Auditor:** 1-click WCAG 2.2 bulk course auto-fixer (alt-text, headings, contrast) + curriculum/accreditation standards evidence mapper. | Round 4 |
| **`tool_privateai_workflows`** | `admin/tool/privateai_workflows` | **Visual No-Code Workflow Canvas:** Drag-and-drop node graph (*Trigger -> AI Brain -> Moodle Action*) connecting Moodle events to automated AI help. | Round 5 |
| **`tool_privateai_pack`** | `admin/tool/privateai_pack` | **Offline Course Pack Exporter:** Exports self-contained HTML/EPUB study bundles (summaries, audio, flashcards, Q&A) for USB sticks in low-bandwidth regions. | Round 5 |
| **`report_privateai_insights`** | `report/privateai_insights` | **Institutional Intelligence & Leadership Report:** Privacy-preserving early-warning dropout radar, program prerequisite map, `mod_feedback` sentiment themes, and board-ready compliance PDFs. | Round 5 |
| **`search_privateai`** | `search/engine/privateai` | **Semantic Global Search Backend:** Upgrades Moodle Global Search with hybrid vector search across permitted courses. | Round 5 |

---

## 3. Complete Moodle Activity & Subsystem Coverage Matrix

Every major Moodle surface is covered natively without forcing users out of their normal workflow:

* **`mod_assign` & `gradingform_rubric`:** Rubric-assisted feedback drafts (`assignfeedback_privateai`), 1-click rubric/marking-guide generator inside Moodle's Advanced Grading editor, and optional student AI transparency logs.
* **`mod_quiz` & `qbank`:** Direct Question Bank generation (`qbank_privateai`), Bloom's Taxonomy balancing, exam fairness checks, post-quiz review coach, and automatic assistant lockout during active attempts.
* **`mod_forum`:** 1-click thread summaries highlighting unanswered questions and misconceptions, plus optional teacher-approved auto-replies for syllabus logistics.
* **`mod_book` & `mod_page`:** Top-of-page action bar for "Listen to Chapter" (local TTS), "Simplify Reading Level", and "Generate Study Flashcards".
* **`mod_lesson` & H5P:** Drag-and-drop builder converting SOPs or readings into branching `mod_lesson` paths or ready-to-import H5P interactive packages.
* **`mod_workshop`:** Private pre-submission peer-review coach helping students write constructive, rubric-aligned feedback.
* **`mod_feedback` & `mod_survey`:** Anonymous semester-end open-text theme and sentiment analyzer for teachers and deans.
* **`mod_bigbluebuttonbn`:** Automatic ingestion of recorded virtual classroom sessions into `local_aivideo` for transcripts, chapters, and timestamped Q&A.
* **`mod_scorm` & `mod_lti`:** Companion transcript/PDF attachment support so the student assistant drawer understands iframe-embedded external packages.
* **`mod_glossary` & `mod_data`:** Auto-extraction of course vocabulary into auto-linking glossaries and automated tagging/summarization of student database entries.
* **`core_badges` & Certificates:** Portfolio evidence verification against Open Badge criteria and personalized skill summaries.

---

## 4. Phased Execution Roadmap

### Round 1: Frictionless Core, Mission Control & Visual Builders (`local_privateai` v1.5)
*Goal: Eliminate every manual CLI/sysadmin step from v1.0, give admins full visual observability, and add OCR + Behat test coverage.*

**Execution stages** (one reviewed change each, in dependency order; detail in MASTER_SPEC section 12):

- [ ] **R1.0 Foundations:** schema (traces, model operations, node heartbeats, index generation), upgrade steps, new capabilities, shared triad-switch template, version 1.5.0 alpha. (CI, PR hygiene and release workflows were upgraded during the documentation consolidation.)
- [ ] **R1.1 Circuit breakers & policy engine:** Pause All AI, Exam Lockdown, Grounded-Only Lock enforced centrally for every caller and spoke.
- [ ] **R1.2 X-Ray tracer:** pipeline spans, trace report, timeline, replay sandbox, privacy-safe diagnostic zip.
- [ ] **R1.3 60-Second Campus Launch Wizard & auto-fixer:** hardware and server detection, institutional presets, confirmed cURL fix, streaming probe with polling fallback.
- [ ] **R1.4 Model Manager & Blue/Green Index Swapper:** curated catalogue, background downloads with progress, zero-downtime embedding change.
- [ ] **R1.5 Mission Control:** live topology, heartbeat gauges, breaker deck, Gap Radar with one-click actions.
- [ ] **R1.6 PII Scrubber, Night-Shift & OCR:** scrubber in the pipeline, off-peak window for heavy jobs, local OCR connection.
- [ ] **R1.7 Demo course, evaluation harness, Behat, release:** sandbox course, golden-set benchmark, Behat suite, screenshots, release 1.5.0.

1. **Zero-CLI Onboarding & 1-Click Environment Auto-Fixer:**
   - **60-Second Campus Launch Wizard:** Auto-detects server RAM/CPU/GPU and local Ollama ports; lets admins choose an institutional preset (*K-12 School*, *University*, *Corporate/Vocational Training*, *Strict Exam Mode*).
   - **1-Click Security & Streaming Fix:** Automatically updates `curlsecurityblockedhosts` and `curlsecurityallowedports` via Moodle DB APIs (with admin confirmation) and auto-detects SSE buffering, falling back smoothly to smart polling if Nginx/Apache buffers output.
   - **In-Moodle Ollama Model Manager:** Browse curated, educator-tested models with plain-English badges (*"Best for 16 GB RAM"*, *"Best for Code/Math"*), click **Download**, and monitor progress inside Moodle without SSH.
   - **Zero-Downtime Blue/Green Index Swapper:** When changing embedding models or running full indexing via background adhoc task, build the new index silently in parallel and swap instantaneously when ready.
2. **Mission Control Dashboard & X-Ray Debugger:**
   - **Live Topology & Heartbeat Gauges:** Visual flow diagram (`Users -> PII Scrubber -> Queue -> Local AI`) showing real-time latency, RAM pressure, and active worker nodes.
   - **Global Circuit-Breaker Deck:** Instant master switches to *Pause All AI*, trigger a *Campus-Wide Exam Lockdown*, or enforce *Strict Grounded-Only Mode*.
   - **Gap Radar & Proactive Enhancement Advisor:** Highlights unindexed courses, scanned PDFs missing OCR, or idle overnight RAM that could run higher-accuracy grading models.
   - **Visual X-Ray Request Inspector & Replay Sandbox:** Color-coded step-by-step trace of recent queries (`Access Check -> PII Scrub -> Vector Search -> Inference`) with plain-English error explanations and a safe "Replay in Sandbox" test button.
   - **1-Click Privacy-Safe Diagnostic Zip:** Generates a scrubbed support bundle (specs, masked config, recent error codes—zero student data) for GitHub issues.
3. **Privacy, Scheduling & Quality Foundations:**
   - **Automatic PII Scrubber:** Regex + local NER filter stripping student names, IDs, and emails before prompts reach the model.
   - **Smart "Night-Shift" Batch Scheduler:** Defers heavy indexing, OCR, and batch grading to off-peak hours automatically.
   - **Local OCR Pipeline:** Optional local OCR worker (Tesseract / PaddleOCR / vision fallback) to index scanned PDFs and worksheet images.
   - **Sandbox Demo Mode & Evaluation Harness:** 1-click safe demo course generator + automated Q&A accuracy benchmark suite.
   - **Behat Test Suite:** Full end-to-end Behat coverage wired into `.github/workflows/ci.yml`.

---

### Round 2: Multimedia, Audio & Inclusive Authoring (`local_aivideo` + Core Spokes)
*Goal: Unlock video lectures, virtual classrooms, voice labs, and inclusive learning formats on local hardware.*

1. **`local_aivideo` Spoke (Audio, Video & Virtual Classroom Intelligence):**
   - **Auto-Transcription & `.vtt` Captions:** Automatically transcribes uploaded Moodle videos/audio and recorded `mod_bigbluebuttonbn` sessions using local Whisper endpoints pinned to worker nodes.
   - **Timestamped Video RAG Citations:** Student drawer answers cite exact video timestamps (e.g., *[Lecture 3, 18:45]*) that jump directly to that moment in the player.
   - **Interactive Video Checkpoints & `mod_book`/`mod_page` Audio:** Auto-generates `filter_privateai` self-check questions at key video chapters plus 1-click "Listen to Chapter" local TTS narration on Moodle Books and Pages.
   - **Voice-to-Voice Language Lab:** Students speak into their microphone in a target language; local Whisper transcribes, the AI replies in character at their CEFR level (A1-C2), and local TTS speaks back.
2. **Inclusive & Neurodiverse Authoring (`tiny_privateai` & `filter_privateai`):**
   - **IEP & Neurodiversity Adaptation Engine:** 1-click conversion of dense assignments/readings into ADHD step-by-step checklists, literal/unambiguous phrasing, or simplified reading levels.
   - **Interactive Concept Map & Mind-Map Generator:** Renders clickable Mermaid.js / node graphs inside the student drawer and `filter_privateai` shortcodes.
   - **Drag-and-Drop Syllabus-to-Course, Lesson & H5P Architect:** Drag a PDF syllabus onto a visual board of draggable Moodle section/lesson/quiz/H5P cards, reorder visually, and generate the course structure natively.
   - **Companion Context for `mod_scorm` & `mod_lti`:** Attach companion transcripts/PDFs to SCORM and LTI activities so the assistant drawer remains context-aware.

---

### Round 3: Assessment, Grading Co-Pilot & Interactive Simulators
*Goal: Save teachers hours on grading while strengthening authentic assessment and academic integrity.*

1. **`assignfeedback_privateai` & Native Rubric Co-Pilot:**
   - Integrates directly into `mod_assign` grading panels alongside rubrics and marking guides, plus a 1-click rubric generator inside `gradingform_rubric`.
   - Evaluates student text/code/PDF submissions against each rubric criterion, drafting constructive feedback and suggested scores.
   - **Strict Human-in-the-Loop:** Drafts are visible only to graders until explicitly reviewed, edited, and approved.
   - **Ethical AI Transparency Workspace:** Optional student drafting mode that logs prompt history so teachers can reward transparent AI collaboration rather than relying on unreliable AI detectors.
2. **`qbank_privateai` (Question Bank & Exam Fairness Suite):**
   - Generates MCQ, True/False, Matching, Short Answer, and Essay questions directly into Moodle's Question Bank from selected course resources.
   - **Bloom's Taxonomy & Exam Blueprint Auditor:** Visualizes cognitive load distribution across a quiz and flags ambiguous wording, cultural bias, or questions that leak answers to other items.
3. **`mod_aisimulator` (Roleplay, Oral Defense & Clinical/Vocational Labs):**
   - Native Moodle activity module (`mod_*`) with gradebook integration and completion tracking.
   - Teachers pick a persona template (*Socratic Oral Examiner*, *Simulated Patient*, *Vocational Safety Inspector*, *Customer Support Escalation*) and rubric; students complete interactive text or voice scenarios.
   - **Apprenticeship & Practicum Logbook Reflector:** Coaches vocational/nursing/teaching interns on daily workplace log entries, linking field experiences back to classroom theory.

---

### Round 4: Classroom Pulse, Blocks & WCAG Accessibility (`block_*` & `tool_privateai_ally`)
*Goal: Empower daily classroom teaching, long-term student retention, and legal accessibility compliance.*

1. **`block_privateai_study` (Student Retention, Calendar & Completion Coach):**
   - **Daily 5-Minute Spaced-Repetition Warmup:** Automatically resurfaces concepts the student missed in past quizzes or `filter_privateai` checkpoints.
   - **Calendar & Completion Advisor:** Connects upcoming Moodle Calendar deadlines and Activity Completion tracking to recommend daily study steps and next-best activities.
2. **`block_privateai_pulse` (Teacher Classroom Command Center & Forum Moderator):**
   - **Pre-Class "Muddiest Point" Briefing:** Delivers a 5-bullet summary 1 hour before class highlighting what students struggled with most in pre-reading self-checks.
   - **Live Lecture Exit Tickets:** 1-click generation of a 3-question live poll during class with real-time misunderstanding visualization.
   - **Native `mod_forum` & `mod_workshop` Helpers:** Summarizes 100+ post forum threads, suggests syllabus-grounded replies to logistics questions, and coaches students before they submit `mod_workshop` peer reviews.
3. **`block_privateai_welcome` (Role-Adaptive Campus Concierge):**
   - Greets new students with LMS onboarding help, teachers with quick-create course wizards, and admins with a live Mission Control health summary.
4. **`tool_privateai_ally` (1-Click Accessibility & Accreditation Auditor):**
   - **Bulk WCAG 2.2 Course Auto-Fixer:** Scans courses for missing image `alt` text (auto-filling via vision model), broken heading hierarchies, and dense jargon—with 1-click bulk approval.
   - **Accreditation & Standards Evidence Mapper:** Upload national curriculum standards, ISO training rules, or university accreditation rubrics to auto-generate an evidence matrix mapping exact lectures and assessments to compliance criteria.
   - **K-12 Parent/Guardian Plain-Language Progress Translator:** Generates respectful, jargon-free weekly class summaries in families' home languages.

---

### Round 5: Visual No-Code Workflows, Offline Packs & Enterprise Governance
*Goal: Complete institutional automation, rural/offline equity, and multi-campus scale.*

1. **`tool_privateai_workflows` (Visual Node-Graph Automation Canvas):**
   - Interactive drag-and-drop canvas connecting **Trigger Nodes** (Blue: *Quiz score < 60%*, *24h unanswered forum post*), **AI Brain Nodes** (Purple: *Generate remedial study sheet*, *Draft rubric hint*), and **Moodle Action Nodes** (Green: *Send Moodle Message*, *Unlock remedial Page*)—complete with a live "Test Run" node highlighter.
2. **`tool_privateai_pack` (Offline USB / Low-Bandwidth Course Exporter):**
   - Exports a self-contained offline HTML/EPUB bundle containing course summaries, audio narrations, flashcards, and pre-computed Q&A for students in rural areas, prisons, or disaster-relief zones without reliable internet.
3. **`report_privateai_insights` (Institutional Intelligence, Feedback Themes & Leadership Reports):**
   - **Privacy-Preserving Early-Warning Retention Radar:** Flags at-risk cohorts or students to human advisors using engagement trends and struggle topics without exposing private chat transcripts.
   - **`mod_feedback` & `mod_survey` Open-Text Analyzer:** Groups anonymous end-of-semester course evaluation comments into actionable strengths, improvement themes, and urgent alerts.
   - **Program-Level Visual Curriculum Tree & Badge Verifier:** Interactive node map across multi-year degree/apprenticeship programs showing prerequisite gaps, plus `core_badges` portfolio evidence verification.
   - **Monthly Leadership Compliance PDFs:** Non-technical executive summaries proving zero data leakage, WCAG progress, and adoption metrics.
4. **`search_privateai` & Multi-Tenant Governance:**
   - **Semantic Global Search Backend:** Powers Moodle's global search bar with hybrid vector search across permitted courses.
   - **Department / Category Quotas & Model Routing:** Assign distinct local AI endpoints, model tiers, and daily quotas per Moodle Course Category.
   - **1-Click Community Recipe Exchange:** Import/export signed JSON bundles of teacher guardrails, workflow graphs, and rubric presets.

---

### Round 6 (Horizon): Campus Platform & Customisation
*Goal: Let the whole institution, not only Moodle, use its private AI, and let teachers shape models to their courses.*

1. **`tool_privateai_gateway`:** OpenAI-compatible campus API (`/v1/chat/completions`, `/v1/embeddings`, `/v1/models`) with per-department keys, quotas, scrubbing, breakers and X-ray, so campus tools stop calling commercial services.
2. **`aiplacement_privateai`:** Hub features inside Moodle's own AI placements for sites that prefer core UI.
3. **`tool_privateai_tune`:** Teacher-approved Q&A pairs train small LoRA adapters on a local GPU worker, compared in the evaluation harness before use.
4. **`local_privateai_mobile`:** Moodle App add-on for the drawer, study tools and voice lab.
5. **Private tool bridge & federation:** Approved hub tools exposed to institutional agents over the Model Context Protocol on the private network; optional exchange of anonymised evaluation results and signed guardrail recipes between institutions.

---

## 5. Suggested Development Cadence & CI Gates

For every round and every new spoke in the monorepo:

1. **Design & Schema First:** Define `db/install.xml`, `db/upgrade.php`, `db/access.php`, and privacy metadata (`classes/privacy/provider.php`) before UI coding.
2. **Zero-Warning CI Gate:** Every commit must pass `moodle-plugin-ci` (PHPLint, PHPCS `moodle-extra`, PHPMD, PHPDoc, Mustache lint, Grunt ESLint/Stylelint, PHPUnit, and Behat) across Moodle 4.5, 5.0, and 5.3 on both PostgreSQL 17 and MariaDB 11.4 (5.1 and 5.2 on PostgreSQL, `main` as an experimental row). A single required check, `ci-result`, gates every merge.
3. **Plain-Language String Audit:** Verify all `lang/en/*.php` strings include clear help popups (`_help`) written for non-technical teachers and admins.
4. **Release Packaging:** Update `bin/build-release.sh` to generate both individual plugin `.zip` files and an all-in-one **"Complete Enterprise Suite"** bundle on every release (in place: `release.yml` runs `bin/build-release.sh`, which builds both).
