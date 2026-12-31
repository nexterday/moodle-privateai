<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Private AI

Experimental Moodle plugins for language models that run on an institution's own server.

Private AI adds an assistant to Moodle courses. It answers questions from the course material a learner may see, and names its
sources. Other plugins draft questions, feedback and teaching material, which teachers check first. The language models run on a
server of the school or university. By default, no data leaves the local network.

**This is a personal hobby project and a test release.** It has been tried with small models on one computer, not in real courses.

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/figure-1-dark.svg"><img src="docs/images/figure-1-light.svg" width="100%" alt="Figure 1. A tree inside a frame, the network of the institution. Moodle, with courses, roles and questions, is connected to the optional engine and to the model server with the language models. A third line to other servers outside ends at the frame. It is closed by default."></picture>

*Figure 1. Course material and questions stay inside the network unless an administrator allows another server.*

## Background

Most capable AI tools for teaching are cloud services, so student work is processed on servers of a third party. This project studies an
alternative: open models, run locally, with source code anybody can read. The code was first published in December 2026.

## Design

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/table-design-dark.svg"><img src="docs/images/table-design-light.svg" width="100%" alt="Design decisions. Answers come from course material, so readers can check the source; answers can still be wrong. Access is checked at every question, because roles and enrolments change; this is more work for each question. Known names are replaced before a model reads a text, because models need no names; the filter misses some, and all in pictures. Results are treated as drafts, because models make convincing mistakes; teachers need time to check."></picture>

The plugin `local_privateai` connects to the models. [The other plugins](docs/start/plugins.md) are optional. Some
[functions](docs/start/features.md) also need the separate [Private AI Engine](docs/admin/engine.md).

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

Version 3.0.0-beta4 passes 914 unit tests and 128 browser scenarios on Moodle 5.3. On Moodle 4.5, where four plugins cannot be
installed, it passes 740 and 90. These tests use a stand-in for the language model. The [test plan](docs/TEST_PLAN.md) describes how
to repeat them.

Not tested: large sites, larger models, ordinary server hardware and real courses. There was no outside audit, and no native speaker
has read the German and French texts. See [all known limitations](docs/reference/limitations.md).

## Installation

You need a Moodle test site, version 4.5 to 5.3, and a server that can run a language model.

1. Install [Ollama](https://ollama.com) on the Moodle server and start it.
2. Install the plugins with the [install script](docs/start/install.md#install-all-plugins-at-once), with
   [Composer](docs/start/install.md#install-with-composer) or [by hand](docs/start/install.md).
3. Open **Site administration > Plugins > Local plugins > Private AI > Setup assistant** and follow the steps.

Guides: [learners](docs/learners/README.md), [teachers](docs/teachers/README.md), [administrators](docs/admin/README.md),
[privacy](docs/privacy/README.md), [developers](docs/developers/README.md), [reference](docs/reference/README.md),
[updating](UPGRADING.md).

## Use and responsibility

- **No service.** I do not host, install or run Private AI for anybody, and there is no support contract. I may answer slowly or not at all, and I may stop working on it at any time.
- **No warranty.** The software is provided as it is, without any warranty. As far as the law allows, I am not liable for damage from using it. The licences say this in full.
- **Responsibility of the site.** Whoever installs Private AI checks whether it is suitable, secure and lawful there. That includes data protection, exams, accessibility and rules on AI. Nothing in these pages is legal advice.
- **No data for the author.** Private AI does not send me anything. Please do not send me real data of learners either, for example in an issue.
- **Test first.** Try it on a test site and keep backups.

This is an independent project and does not speak for any institution. Names of universities, libraries and products appear only to say what Private AI works with. They do not mean a partnership or an endorsement. Private AI is independent of Moodle Pty Ltd and is not endorsed by it.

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
