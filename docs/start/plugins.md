<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# The plugins

Private AI uses a **Hub-and-Spoke architecture** that works with many of Moodle's activities and subsystems, and more are planned. Only the core hub (`local_privateai`) is required; every specialized sub-plugin connects automatically to the hub through one versioned API (`\local_privateai\api`) and uses its hardware limits, privacy rules and teacher settings.

```text
[ Students, Teachers & Admins in Moodle ]
                   │
   ┌───────────────┼───────────────┐
   ▼               ▼               ▼
[ Spokes ]   [ Assistant ]   [ Moodle Core ]
(TinyMCE,    (Course Drawer,  (AI Subsystem,
 Video,       Study Tools,     Search*,
 Grading,     Concept Maps,    Forums, Books,
 Workflows,   Simulators)      Quizzes, BBB)
 Blocks)                      * planned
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

## Available plugins

| Plugin | Folder | Role | Moodle |
| :--- | :--- | :--- | :--- |
| **`local_privateai`** | `local/privateai` | **The Hub:** AI connections, RAG content index, student assistant drawer, teacher guardrails, admin Mission Control, native activity hooks, and developer SDK. | 4.5 to 5.3 |
| **`aiprovider_privateai`** | `ai/provider/privateai` | **Moodle AI Provider:** Connects Moodle 5.0+ native AI tools (generate, summarise, explain) directly to your local hub. | 5.0 to 5.3 |
| **`aiplacement_privateai`** | `ai/placement/privateai` | **Study Buttons:** Summary, Explain, Flashcards and Practice questions above pages, books, files and folders, through the AI placements of Moodle. For sites that prefer Moodle's own AI controls to the assistant in the side panel. | 5.0 to 5.3 |
| **`filter_privateai`** | `filter/privateai` | **Inline Checkpoints:** Turns simple shortcodes in any Moodle text into interactive self-check questions, flashcards, and concept maps. | 4.5 to 5.3 |
| **`tiny_privateai`** | `lib/editor/tiny/plugins/privateai` | **Editor Co-Pilot:** Improve, simplify, shorten, translate, draft rubrics, generate alt-text, and apply neurodiversity adaptations inside TinyMCE. | 4.5 to 5.3 |
| **`assignfeedback_privateai`** | `mod/assign/feedback/privateai` | **Grading Co-Pilot:** Drafts feedback for each criterion of a rubric or marking guide inside the grading panel, for one learner or a whole class. Learners see only what a teacher has checked and saved. Turns short notes of a teacher into sentences. Can also give learners hints before they hand in, draft rubrics and marking guides, and ask learners how they used AI. | 4.5 to 5.3 |
| **`local_paperexams`** | `local/paperexams` | **Exams on Paper:** Answer sheets with a number in place of the name, scans sorted into booklets, marking next to the picture and a second look for learners, also without AI. With an image model it reads page codes and handwriting. If an administrator allows it, a language model suggests points, and a teacher decides about each. | 4.5 to 5.3 |
| **`qbank_privateai`** | `question/bank/privateai` | **Question Writer & Quiz Check:** Writes questions of five types from course material, on the levels of Bloom's taxonomy a teacher chooses. Teachers look at them first and save the good ones in the question bank. Also shows how demanding a quiz is and points out unclear wording, possible bias and answers given away by other questions. | 4.5 to 5.3 |
| **`quiz_privateai`** | `mod/quiz/report/privateai` | **Same Answers Together:** Shows the same written answers of a quiz together, so a teacher marks each once. Uses no AI and needs no other plugin. | 4.5 to 5.3 |
| **`block_privateai`** | `blocks/privateai` | **Classroom Block:** Brings back questions learners got wrong, shows teachers what was difficult in a quiz, and offers exit tickets, also without AI. With a model it suggests ideas for the next lesson, summarises discussions and finds themes in feedback. | 4.5 to 5.3 |
| **`tool_privateai_workflows`** | `admin/tool/privateai_workflows` | **Workflow Recipes:** Prepares replies to unanswered questions, study sheets after a weak quiz and checks of copied courses. Teachers see a preview, set a daily limit and check every draft before learners get it. | 4.5 to 5.3 |
| **`local_aitranslate`** | `local/aitranslate` | **Course Translation:** Pages, book chapters, descriptions of assignments and captions in other languages. Teachers check every translation next to the original before learners see it. | 4.5 to 5.3 |
| **`tool_privateai_checkup`** | `admin/tool/privateai_checkup` | **Course Check-up:** Finds old dates, dead links, missing files, empty sections and barriers for screen readers in a course and shows where to fix them, also without AI. With a model it hints at rules that contradict each other and suggests descriptions of pictures. | 4.5 to 5.3 |
| **`tool_privateai_gateway`** | `admin/tool/privateai_gateway` | **Campus Gateway:** Lets other programs of the institution use the AI server through an interface like that of OpenAI, with a key, daily limits and the privacy filter. Off until an administrator switches it on. | 4.5 to 5.3 |
| **`tool_privateai_tune`** | `admin/tool/privateai_tune` | **Tuning Studio:** Teachers release checked examples, and administrators train a small model with them on their own hardware. Needs the Private AI Engine with extra libraries and a graphics card. Not run with a real model yet. | 4.5 to 5.3 |
| **`local_privateai_mobile`** | `local/privateai_mobile` | **Moodle App:** The assistant, summaries, explanations, flashcards and practice questions in the official Moodle App. | 4.5 to 5.3 |
| **`block_privateai_welcome`** | `blocks/privateai_welcome` | **Welcome Block:** First steps, the next deadline, tools for teachers and the state for administrators on the dashboard. Asks no AI server. | 4.5 to 5.3 |
| **`mod_aisimulator`** | `mod/aisimulator` | **Simulation Activity:** Learners talk with a partner played by AI, typed or spoken: an oral examiner, a patient, a safety inspector, an upset customer, a language partner, or a role of your own. In a practice logbook a coach links each entry to the course. Feedback and points follow the teacher's criteria, and by default teachers check them before learners see them. With grades, completion and backups. | 4.5 to 5.3 |
| **`local_aivideo`** | `local/aivideo` | **Audio & Video:** Transcripts and captions for the recordings of a course and its BigBlueButton classes, written by your own media worker in the background. The assistant answers from them and cites the time. Chapters with questions stop the player and check what learners understood. Pages and Books can be read aloud. Teachers plan videos from course material, scene by scene, and your video worker makes them, with captions and short film clips. Learners practise speaking a language with a partner at their level. | 5.0 to 5.3 |
| **`tiny_aivideo`** | `lib/editor/tiny/plugins/aivideo` | **Videos in the Editor:** Insert a finished video with its captions into any text of a course. | 5.0 to 5.3 |

*(Note: On Moodle 5.1 and later, plugin folders reside under `public/`.)*

## Licences

**Plugins:** All Moodle plugins in this repository are licensed under the **GNU General Public License v3.0 or later**, see [`LICENSE`](../../LICENSE).

**Private AI Engine:** The [engine](https://github.com/nexterday/privateai-engine) is a separate, optional program with its own repository, and is not part of the plugin packages. Its source is public, but it is not open source: it is licensed under the **PolyForm Noncommercial License 1.0.0**. The engine is free for education, research, public institutions and personal use. It is not licensed for commercial use.

Author and copyright: [Nexterday](https://github.com/Nexterday). No warranty, use at your own risk.
