<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Private AI

> [!IMPORTANT]
> **Many functions need a second program, the [Private AI Engine](https://github.com/nexterday/privateai-engine).** It is free for
> noncommercial use, runs on your own server next to Moodle, and is [connected in a few steps](docs/admin/engine.md).
>
> - **Only with the engine:** exam questions, feedback drafts and hints for assignments, simulations and practice logbooks, videos,
>   speaking practice, course translation, plans of the course builder, new concept maps.
> - **Without it:** the course assistant with its sources, search, transcripts, captions and texts read aloud.

> [!NOTE]
> **This is a personal hobby project and a test release.** It has been tried with small models on one computer, not in real courses.
> It is an early idea with a long way to go, and it needs time to take shape.
>
> This is an independent project and does not speak for any institution. Names of universities, libraries and products appear only to say what Private AI works with. They do not mean a partnership or an endorsement.

Experimental Moodle plugins for language models that run on an institution's own server.

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/overview-dark.svg"><img src="docs/images/overview-light.svg" width="100%" alt="With a cloud service, a text from Moodle leaves the institution and is processed by a provider. With Private AI, Moodle and the server with the language model stand in the network of the institution. By default, no text leaves it."></picture>

The assistant in a Moodle course answers questions from the course material a learner may see, and names its sources. Other plugins draft
questions, feedback and teaching material, which teachers check first. An administrator can allow a server outside the network. Texts then
leave it.

## What happens when ...

Five cases, each in three steps. Names, texts and numbers in the drawings are made up.

### ... an answer is wrong?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-1-dark.svg"><img src="docs/images/scene-1-light.svg" width="100%" alt="Three steps. A learner asks what two days late costs. The assistant answers: 5 points, and names passage 1. The learner opens the passage, which says: 10 points for each day. The answer was wrong. The learner chooses This is wrong, and teachers can read the question without a name."></picture>

This happens. **Learner:** opens the passage when an answer matters. **Teacher:** finds such questions in a list, once at least three people
have used the assistant, and can [write the right answer](docs/teachers/assistant.md#improve-a-weak-answer).

### ... a page is hidden from learners?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-2-dark.svg"><img src="docs/images/scene-2-light.svg" width="100%" alt="Three steps. A teacher hides the page with the solutions. A learner asks for a solution, and Moodle checks what this learner may open: week 3 yes, solutions no. Only the text of week 3 is given to the language model."></picture>

**Teacher:** hides the page as usual. The check is made at every question, but an answer already in a chat stays there. More:
[Keep solutions out](docs/teachers/assistant.md#keep-solutions-out).

### ... a question contains a name?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-3-dark.svg"><img src="docs/images/scene-3-light.svg" width="100%" alt="Three steps. A learner writes: I work with Tim Meier and Anna. The filter replaces the full name Tim Meier by PERSON_1, but the first name Anna on its own stays. The answer shows the real name again, only to the learner who asked."></picture>

**Learner:** leaves out what others should not read. The filter lowers the risk and does not make a text anonymous. It misses first names on
their own, unusual spellings and everything in pictures. More: [Privacy filter](docs/privacy/filter.md).

### ... a learner is taking a quiz?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-4-dark.svg"><img src="docs/images/scene-4-light.svg" width="100%" alt="Three steps. Before the quiz, the assistant answers questions. While the learner has an open attempt in the course, it is paused. After the learner has handed in, it answers again."></picture>

**Teacher:** nothing to do. An administrator can also [lock all AI functions for an exam](docs/admin/operate/safety-controls.md). Neither
stops other programs or devices.

### ... a teacher needs exam questions?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-5-dark.svg"><img src="docs/images/scene-5-light.svg" width="100%" alt="Three steps. The language model drafts four questions. It answers them once more without the key, and one question with another result is taken out. The teacher reads the three others, chooses two and saves them."></picture>

**Teacher:** reads every question and every answer before saving. The second look misses errors, for example a mistake the model makes twice.
This function needs the separate [Private AI Engine](docs/admin/engine.md). More: [Write questions](docs/teachers/questions.md).

## Preliminary observations

These figures come from small, informal tests with invented courses, mostly one run each. Some prompts were adjusted with the same
questions. They are not a scientific evaluation and do not predict results in a real course.

| Task | `qwen2.5:7b` | `qwen2.5:3b` |
|:--|:--|:--|
| Everyday questions answered correctly | 36 of 40 | 32 of 40 |
| Answers that name a source | 18 of 20 | about 7 of 20 |
| Suggested points that were right[^1] | 21 of 30 | 18 of 30 |
| True or false questions with the wrong answer marked | 3 of 56 | 2 of 14 |

**Suggested points are not reliable enough for grading.** Do not use any output for grades, exams or decisions about people without
checking it yourself.

Version 3.0.0-beta5 passes 1,177 unit tests and 151 browser scenarios on Moodle 5.3, and 98 tests of its JavaScript. On Moodle 4.5,
where four plugins cannot be installed, it passes 974 and 111. The unit tests ran on PostgreSQL and MariaDB and execute 88 percent of
the PHP code; the pages themselves are only covered by the browser scenarios, which ran in Chromium on PostgreSQL. All of these tests
use a stand-in for the language model, so they say nothing about the quality of answers. The [test plan](docs/TEST_PLAN.md) describes
how to repeat them.

Not tested: large sites, larger models, ordinary server hardware and real courses. There was no outside audit, and no native speaker
has read the German and French texts. See [all known limitations](docs/reference/limitations.md).

## Installation

You need a Moodle test site, version 4.5 to 5.3, and a server that can run a language model.

1. Install [Ollama](https://ollama.com) on the Moodle server and start it.
2. Install the plugins with the [install script](docs/start/install.md#install-all-plugins-at-once), with
   [Composer](docs/start/install.md#install-with-composer) or [by hand](docs/start/install.md).
3. Open **Site administration > Plugins > Local plugins > Private AI > Setup assistant** and follow the steps.

| You want to | Page |
|:--|:--|
| Use the assistant as a learner | [Guide for learners](docs/learners/README.md) |
| Set up a course, or check drafts | [Guide for teachers](docs/teachers/README.md) |
| Choose hardware, run and update it | [Guide for administrators](docs/admin/README.md), [updating](UPGRADING.md) |
| See all plugins and functions | [Plugins](docs/start/plugins.md), [features](docs/start/features.md) |
| Check data protection and permissions | [Privacy](docs/privacy/README.md), [capabilities](docs/reference/capabilities.md) |
| Know why it is built this way | [Background and design decisions](docs/start/about.md#design-decisions) |
| Extend it, or look something up | [Guide for developers](docs/developers/README.md), [reference](docs/reference/README.md) |

## Use and responsibility

- **No service.** I do not host, install or run Private AI for anybody, and there is no support contract. I may answer slowly or not at all, and I may stop working on it at any time.
- **No warranty.** The software is provided as it is, without any warranty. As far as the law allows, I am not liable for damage from using it. The licences say this in full.
- **Responsibility of the site.** Whoever installs Private AI checks whether it is suitable, secure and lawful there. That includes data protection, exams, accessibility and rules on AI. Nothing in these pages is legal advice.
- **No data for the author.** Private AI does not send me anything. Please do not send me real data of learners either, for example in an issue.
- **Test first.** Try it on a test site and keep backups.

## Contributing

Critical reviews and independent tests help most, especially by professional testers and Moodle administrators. Please use made-up data and
[report what you find](https://github.com/nexterday/moodle-privateai/issues). Translations and code are welcome too, see
[contributing](CONTRIBUTING.md). Report security problems [privately](SECURITY.md).

## Colophon

| Checks on `main` | Current release | Moodle | Licence |
|:--|:--|:--|:--|
| [![Result of the latest checks](https://img.shields.io/github/actions/workflow/status/nexterday/moodle-privateai/ci.yml?branch=main&style=flat-square&label=&color=57534c)](https://github.com/nexterday/moodle-privateai/actions/workflows/ci.yml) | [![Latest release](https://img.shields.io/github/v/release/nexterday/moodle-privateai?include_prereleases&style=flat-square&label=&color=57534c)](https://github.com/nexterday/moodle-privateai/releases) | 4.5 to 5.3 | [GNU GPL v3 or later](LICENSE) |

The separate [engine](https://github.com/nexterday/privateai-engine) has its own terms, the PolyForm Noncommercial License 1.0.0. It allows
use for education, research, public institutions and personal purposes, and does not allow commercial use.

Copyright 2026 [Nexterday](https://github.com/nexterday). No warranty, use at your own risk.

[^1]: Giving 0 points every time would have been right for 15 of 30.
