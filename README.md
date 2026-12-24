<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Private AI

**Course-grounded AI that can run on your institution's own hardware, made for schools, universities and training centers that believe educational tools should be private and accessible. A set of experimental plugins for Moodle™ software.**

> [!NOTE]
> **About this project**
>
> **Private AI is a very, very slow hobby.** The ideas behind it have accumulated over more than three years. Next to a full-time job there is very little personal time for it, so it keeps evolving only as time allows, and long breaks are normal.
>
> Many features began as ideas that came up along the way and seemed worth trying. I am not an AI expert or scientist, so expect some of them to be a bit far-fetched, or not all that useful in Moodle.
>
> Some features came out of conversations about AI in academia, in the Moodle community and beyond, so credit goes to everyone who shared a thought.
>
> Ideas, feature requests and suggestions for improvement are always welcome.
>
> **Professional testers are always welcome too,** especially from universities in the DACH region (Germany, Austria and Switzerland). If you test software or run Moodle professionally, please put Private AI through a serious test and [tell me what you find](https://github.com/nexterday/moodle-privateai/issues).
>
> *No sales team, no price list, just open models and a stubborn idea. Let's see if a hobby can give the big commercial tools a run for their money.*

Private AI explores how far openly available language models, run on an institution's own server, can support learning and teaching in Moodle. An assistant answers questions from the course material that a learner may see, and names its sources. Further plugins connect the models with Moodle's own AI tools, the text editor and texts in a course. By default, course material and questions stay in the local network.

This is a personal, non-commercial hobby project. It is experimental, is tested with small language models on local hardware, and comes without any warranty.

- **Moodle versions:** 4.5 LTS to 5.3
- **Current release:** 1.5.2 (2026122203)
- **Licence:** GNU GPL v3 or later

## Background

Most capable AI tools for teaching are offered as cloud services. Using them usually means a price for every user and the processing of student work on servers of a third party. For many schools and universities, one or both are difficult. This project looks at an alternative: models that run locally, under the rules of the institution, with source code that anybody can read.

The ideas are older than the code. They have accumulated over more than three years of working with Moodle and contributing to its community. They became practical when open language models got small enough for an ordinary server, and when Moodle 4.5 brought its own AI subsystem in October 2024. The code here is recent: it was first published in December 2026.

## Approach

- **Retrieval from course material.** Passages of a course are indexed. A question is answered from the passages found, with numbered references to them.
- **Access rights at the time of the question.** Enrolment and roles are checked for every question, not only when material is indexed.
- **Local by default.** Only servers in the local network are allowed. An administrator can allow another server; course material and questions then leave the network.
- **Privacy filter.** Known names, e-mail addresses and similar details are replaced before a text reaches the model. The filter is incomplete.
- **People decide.** Generated questions, rubrics and texts are drafts for teachers to check.

| Plugin | Folder | Role | Moodle |
| :--- | :--- | :--- | :--- |
| **`local_privateai`** | `local/privateai` | Connections to models, search index of course material, course assistant, settings for teachers, administration pages and developer interface. | 4.5 to 5.3 |
| **`aiprovider_privateai`** | `ai/provider/privateai` | Lets the AI tools of Moodle 5.0 and later (generate, summarise, explain) use the local models. | 5.0 to 5.3 |
| **`filter_privateai`** | `filter/privateai` | Turns short codes in a Moodle text into self-check questions and boxes where learners can ask for a hint. | 4.5 to 5.3 |
| **`tiny_privateai`** | `lib/editor/tiny/plugins/privateai` | Tools in the TinyMCE editor: improve, simplify, shorten and translate texts, draft rubrics and descriptions of pictures. | 4.5 to 5.3 |

On Moodle 5.1 and later, plugin folders are under `public/`. Only `local_privateai` is required.

## Testing

Private AI is tested in two ways:

- **With real language models.** I run it with `qwen2.5:3b`, `qwen2.5:7b`, the image model `qwen2.5vl:7b` and the search model `nomic-embed-text` on one computer, with invented course material. I read the results, compare them with the material and change the instructions for the models where they fall short. The recorded runs were made with the development version that follows 1.5.2.
- **With automated tests.** PHPUnit and Behat check access rights, settings and the main pages on Moodle 4.5 to 5.3. They use a stand-in for the AI server, so that each run gives the same result.

Larger models, ordinary server hardware, many users at once and real courses are the next steps. Results from other sites are very welcome.

## Limitations

- Tests with real models used small models and invented material. Speed on ordinary servers and the possible number of users have not been measured.
- Language models make mistakes that look convincing. Do not use their output for grades, exams or decisions about people without checking it yourself.
- Answer quality depends on the model. Small models that run without a graphics card are expected to be weaker, above all at long reasoning.
- The privacy filter misses some details, for example first names on their own and anything in pictures.
- Scanned PDFs without a text layer need a text recognition connection (a Tesseract worker or a vision model) before they are indexed.
- Model tests compare the words of an answer with the course material. They do not understand meaning, so read some answers yourself.
- Text recognition workers and pgvector have not been tested outside the automated tests. Try them, and the model you choose, on a test site first.

## Installation

You need a Moodle test site, a server that can run a language model, and somebody who can install Moodle plugins.

1. Install [Ollama](https://ollama.com), or another server with an OpenAI-compatible interface, on `127.0.0.1:11434` or a private address in your network, and start it.
2. Copy the plugin folders into your Moodle directory, or upload the zip files of the release, and open **Site administration > Notifications**.
3. Open **Site administration > Plugins > Local plugins > Private AI > Setup assistant** and follow the steps. It shows the change to Moodle's HTTP security settings before it is made, and its last step starts indexing in the background.

Optional: enable the provider on **Site administration > General > AI > AI providers**, the filter on **Manage filters**, and the editor tools on **Manage TinyMCE editor plugins**.

### Requirements

* Moodle 4.5 LTS to 5.3. The AI provider needs Moodle 5.0 or later.
* PHP and database as required by your Moodle version (PostgreSQL, MariaDB or MySQL).
* An AI server on your own machine or network: [Ollama](https://ollama.com), or any OpenAI-compatible server (vLLM, LocalAI, llama.cpp server).
* Optional: `pdftotext` (poppler-utils) for better PDF extraction.

### Hardware profiles

The setup assistant suggests a profile. These are estimates, not measurements.

| Profile | Typical Server | Chat Model | Embeddings | Vision |
| :--- | :--- | :--- | :--- | :--- |
| **Tiny** | 4 cores, 8 GB RAM (shared with Moodle) | `qwen2.5:1.5b` | `nomic-embed-text` | None |
| **Small** | 4 to 8 cores, 16 GB RAM | `qwen2.5:3b` | `nomic-embed-text` | `moondream` |
| **Standard** | 8 cores, 32 GB RAM | `qwen2.5:7b` | `nomic-embed-text` | `qwen2.5vl:7b` |
| **GPU** | Server with an 8 GB+ GPU | `qwen2.5:14b` | `bge-m3` | `qwen2.5vl:7b` |

*(Changing the embedding model needs a new index. It is prepared in the background, and answers use the current one until it is complete.)*

### Web server settings for streaming

Answers are streamed with Server-Sent Events (`local/privateai/stream.php`). This needs:

* **Nginx:** Set `fastcgi_buffering off;` and `gzip off;` for `/local/privateai/stream.php`.
* **Apache:** Set `SetEnv no-gzip 1` for that path.

*(The setup assistant tests this. If buffering cannot be changed, the browser asks for the text once per second instead.)*

### Storage of the index

The index is kept in the Moodle database (PostgreSQL, MariaDB or MySQL). PostgreSQL with pgvector is an option for large sites. See [the guide for administrators](docs/OPERATIONS.md).

### Uninstalling

Uninstall the optional plugins first, then `local_privateai`, on **Site administration > Plugins > Plugins overview**. All tables, settings, files and the index are removed. An external pgvector database is left untouched.

## Security and privacy

This is how Private AI is meant to work. It is not a guarantee, so test it on your own site.

* **Network Endpoint Guard:** Connections are restricted to `localhost`, `127.x`, `::1`, `host.docker.internal`, and RFC 1918 private networks by default. Any external host requires an explicit, clearly labeled admin opt-in.
* **Query-Time Access Verification:** Every passage is checked against the enrolment, groups, visible activities and `readprivate` capability of the person who asks, at the time of the question.
* **Privacy Filter and Its Limits:** A built-in filter replaces names of people in the course, e-mail addresses, phone numbers, and ids in the formats you set before prompts reach the model. It lowers the risk but does not make a text anonymous: it misses first names on their own, people who are not in the course, unusual spellings, and anything shown in pictures. Text for the search index is filtered only when the search model runs outside your network.
* **Encrypted Secrets:** API tokens and database credentials are encrypted using Moodle's core encryption API and never exposed to the browser. Extra headers of a REST source are not encrypted, so keys belong in the key field.
* **Exam Protection:** The student assistant, the study tools and Moodle's AI buttons that use Private AI automatically lock during active Moodle quiz attempts and respect teacher-defined availability windows; the exam lockdown covers the whole site or chosen course categories.
* **Logs, Conversations & Privacy API:** System events log IDs only (never prompt text). The conversations of learners with the assistant are stored in Moodle, for 90 days unless you change it. Export and deletion through Moodle's Privacy API are built in. This alone does not make a site compliant with data protection law. Groups of fewer than three learners are hidden from aggregate insights.

## For developers

Other plugins can use the models and the index through the PHP interface `\local_privateai\api`, a hook for extensions and web services. See [`local/privateai/SDK.md`](local/privateai/SDK.md) for examples and [`local/privateai/UPGRADING.md`](local/privateai/UPGRADING.md) for changes.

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

### Commands

| Command | Description |
| :--- | :--- |
| `php local/privateai/cli/check.php` | Run system health check (`0` = OK, `1` = Warning, `2` = Error) |
| `php local/privateai/cli/check.php --json` | Output machine-readable health status for monitoring tools |
| `php local/privateai/cli/index.php --all` | Index all eligible courses immediately |
| `php local/privateai/cli/index.php --course=42` | Index a single course by ID |
| `php local/privateai/cli/index.php --sync` | Sync external REST/database knowledge connections |

Every command has a button in the admin interface. The guide for administrators is [`docs/OPERATIONS.md`](docs/OPERATIONS.md).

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

## About the project

Private AI is still a slightly silly personal hobby. I earn nothing from it. I make it in my own time because I think good learning tools should be within reach of every school and university, and because I hope that, someday, it helps to solve some of the biggest hurdles in academia.

I write code and share it. That is all. I have no idea whether anybody will ever want to use it for real, and I am curious to find out.

### Use and responsibility

- **No service.** I do not host, install or run Private AI for anybody, and there is no support contract. I may answer slowly or not at all, and I may stop working on it at any time.
- **No warranty.** The software is provided as it is, without any warranty. As far as the law allows, I am not liable for damage from using it. The licence says this in full.
- **Responsibility of the site.** Whoever installs Private AI checks whether it is suitable, secure and lawful there. That includes data protection, exams, accessibility and rules on AI. Nothing in these pages is legal advice.
- **No data for the author.** Private AI does not send me anything. Please do not send me real data of learners either, for example in an issue.
- **Test first.** Try it on a test site and keep backups.

### Independence

This is an independent project and does not speak for any institution. Names of universities, libraries and products appear only to say what Private AI works with. They do not mean a partnership or an endorsement.

Moodle™ is a registered trademark of Moodle Pty Ltd. Private AI is independent of Moodle Pty Ltd and is not endorsed by it.

## Contributing

Reports of errors, critical reviews and independent tests are the most useful contributions. A good test uses made-up data and a real AI server, and says what broke, what was confusing and what was simply wrong. Please [open an issue](https://github.com/nexterday/moodle-privateai/issues). Translations and code are welcome too, see [CONTRIBUTING.md](CONTRIBUTING.md). Please report security problems privately, see [SECURITY.md](SECURITY.md). All changes are listed in [CHANGELOG.md](CHANGELOG.md).

## Licence

All plugins in this repository are under the **GNU General Public License v3.0 or later**, see [LICENSE](LICENSE).

Author and copyright: [Nexterday](https://github.com/Nexterday). No warranty, use at your own risk.
