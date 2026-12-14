<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Private AI for Moodle

Course-grounded AI for students and teachers that runs on your own server.

![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)
![PHP 8.1+](https://img.shields.io/badge/PHP-8.1%2B-777bb4)
[![CI](https://github.com/Nexterday/moodle-privateai/actions/workflows/ci.yml/badge.svg)](https://github.com/Nexterday/moodle-privateai/actions/workflows/ci.yml)
![License GPL v3](https://img.shields.io/badge/license-GPL%20v3-blue)

Most AI features for Moodle send course material and student questions to a cloud service. Many
schools and universities cannot do that, for legal reasons or because there is no budget for per-token
fees. Private AI runs open models on a server you control, often the Moodle server itself, and
answers only from the courses each user is enrolled in, with links to the sources.

It is built for modest hardware. A single CPU-only server with 16 GB of RAM can run it; one click in
the setup wizard picks models that fit. Larger sites add a GPU box or a separate worker node later
without changing anything in Moodle.

## The suite

| Plugin | Folder | What it does | Moodle |
|---|---|---|---|
| [`local_privateai`](local/privateai) | `local/privateai` | The hub: models, index, assistant, teacher and admin tools, SDK | 4.5 to 5.3 |
| [`aiprovider_privateai`](ai/provider/privateai) | `ai/provider/privateai` | Makes the hub a provider of the Moodle AI subsystem | 5.0 to 5.3 |
| [`filter_privateai`](filter/privateai) | `filter/privateai` | Self-check questions inside pages, books and labels | 4.5 to 5.3 |
| [`tiny_privateai`](lib/editor/tiny/plugins/privateai) | `lib/editor/tiny/plugins/privateai` | Improve, simplify, translate, rubric and alt text in the TinyMCE editor | 4.5 to 5.3 |

Only the hub is required. The other three are optional and can be added at any time.

## Features

**For students**
- Course assistant in a side drawer on every course page, grounded in the course with numbered sources.
- Guided learning mode that answers with hints and questions instead of solutions.
- Study tools: summaries, flashcards and practice questions for a course or one activity.
- Quiz coach on the review page that explains the concepts behind missed questions.
- Live answers about their own deadlines and grades, checked against their permissions.
- Works in the Moodle App through web services.

**For teachers**
- AI settings per course, activity and block: switch features on or off, set the tone, reading level,
  language, answer length, a welcome message and suggested questions.
- Guardrails: strict grounding, academic integrity level, blocked topics, own instructions, a daily
  limit per student and availability windows (for example off during an exam).
- Quiz question generator that writes Moodle XML from course content, ready for the question bank.
- Course insights: what students ask, which topics have no answer in the material, usage over time,
  with small groups hidden for privacy.
- Checkpoints: `[privateai prompt="..."]` in any text becomes an inline self-check.
- Editor tools in TinyMCE, including alt text drafts for images.
- Settings travel with course backup, restore and import.

**For administrators**
- Six-step setup wizard with hardware profiles (tiny, small, standard, GPU) and a health check that
  explains every problem in plain language and links to the fix.
- Local by default: endpoints are limited to localhost and private networks. A remote server needs an
  explicit, labelled opt-in per connection, and Moodle's HTTP security settings still apply.
- Several AI connections (Ollama or any OpenAI-compatible server), routed per purpose: chat,
  embeddings, vision.
- Knowledge connections to institutional data (REST APIs or external databases) with a visual field
  mapping, filters, value maps and course matching, for sources whose schema looks nothing like Moodle.
- Connected plugins: allow, block, route and set quotas for every plugin that uses the hub.
- Usage dashboard, background job report, scheduled indexing, cluster worker pinning, full event log,
  privacy API export and deletion.

**For developers**
- A versioned PHP API, a hook to add content sources, assistant tools and job types, seven web
  services and a Moodle AI provider. See the [SDK guide](local/privateai/SDK.md).

## Screenshots

| Course assistant | Course AI settings |
|---|---|
| ![Assistant](docs/screenshots/assistant.svg) | ![Course settings](docs/screenshots/course-settings.svg) |

| Setup wizard | Knowledge connection mapping |
|---|---|
| ![Setup](docs/screenshots/setup.svg) | ![Mapping](docs/screenshots/mapping.svg) |

## Requirements

- Moodle 4.5 LTS to 5.3. The AI provider needs Moodle 5.0 or later.
- PHP and database as required by your Moodle version. PostgreSQL, MariaDB and MySQL all work; with
  PostgreSQL you can optionally keep vectors in a separate pgvector database for faster search.
- An AI server: [Ollama](https://ollama.com) on the same machine or your network, or any
  OpenAI-compatible server (vLLM, LocalAI, llama.cpp server, an institutional AI centre).
- Optional: `pdftotext` (poppler-utils) for better PDF extraction.

## Installation

1. Download the zips from the [latest release](https://github.com/Nexterday/moodle-privateai/releases),
   or copy the folders from this repository into your Moodle code (on Moodle 5.1 and later, into
   `public/`):

   ```
   local/privateai                      -> local/privateai
   ai/provider/privateai                -> ai/provider/privateai
   filter/privateai                     -> filter/privateai
   lib/editor/tiny/plugins/privateai    -> lib/editor/tiny/plugins/privateai
   ```

2. Visit **Site administration > Notifications**, or run `php admin/cli/upgrade.php`.
3. Open **Site administration > Plugins > Local plugins > Private AI > Setup assistant** and follow the wizard.
4. Optional: enable the provider on **Site administration > General > AI > AI providers**, the filter
   on **Manage filters**, and the editor tools on **Manage TinyMCE editor plugins**.

The [operations guide](docs/OPERATIONS.md) covers the AI server, hardware sizing, web server streaming,
pgvector, clusters and backups.

## Uninstalling

Uninstall the optional plugins first, then `local_privateai`, on **Site administration > Plugins >
Plugins overview**. All tables, settings, files and the index are removed. An external pgvector
database is left untouched; drop it yourself if you no longer need it.

## Capabilities

| Capability | Default roles | Purpose |
|---|---|---|
| `local/privateai:use` | Student, teacher, editing teacher, manager | Use the assistant and study tools |
| `local/privateai:readprivate` | Teacher, editing teacher, manager | See private and other groups' content in answers |
| `local/privateai:generatequiz` | Editing teacher, manager | Generate quiz questions |
| `local/privateai:useteachertools` | Teacher, editing teacher, manager | Teacher tools such as missing submissions |
| `local/privateai:configure` | Editing teacher, manager | Change AI settings of a course, activity or block |
| `local/privateai:viewinsights` | Teacher, editing teacher, manager | See course insights |
| `local/privateai:manage` | Manager | Manage connections, clients and the index |
| `tiny/privateai:use` | Teacher, editing teacher, manager | Use the editor tools |

## Privacy

Everything runs on servers the administrator chooses. Conversations are stored only when history is
switched on and are deleted after the retention period. The privacy provider exports and deletes
conversations, usage records and AI jobs per user and context. Course insights never show groups of
fewer than three students and do not show question text unless the administrator allows it.

## Known limitations

- Answer quality depends on the model. Small CPU models are good at grounded answers and summaries,
  less so at long reasoning.
- Scanned PDFs without a text layer are not indexed (no OCR).
- Behat scenarios are not part of this release yet; PHPUnit covers the API, web services, privacy,
  backup and restore, events and the mapping engine.
- Streaming answers need the web server settings in the operations guide; without them answers
  appear at once instead of word by word.

## Roadmap

- Behat scenarios for the main journeys.
- OCR for scanned PDFs through an optional local service.
- Rubric-aware feedback drafts for assignments.
- Moodle App add-on for the drawer.
- Evaluation sets so admins can compare models on their own courses.

## Development

```
bin/build-release.sh          # one zip per plugin in dist/
```

CI runs moodle-plugin-ci for every plugin on Moodle 4.5, 5.0 and 5.3 with PostgreSQL and MariaDB.
Pushing a tag `v*` builds the zips and attaches them to the GitHub release. See
[CONTRIBUTING.md](CONTRIBUTING.md).

## License

GNU GPL v3 or later. See [LICENSE](LICENSE).

Author: [Nexterday](https://github.com/Nexterday)

Use at your own risk.
