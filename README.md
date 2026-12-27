<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Private AI

**Course-grounded AI that can run on your institution's own hardware, made for schools, universities and training centers that believe educational tools should be private and accessible. A set of experimental plugins for Moodle.**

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

Private AI explores how far openly available language models, run on an institution's own server, can support learning and teaching in Moodle. An assistant answers questions from the course material that a learner may see, and names its sources. Further plugins draft questions, feedback and other teaching material, which teachers check before learners see it. By default, no data leaves the local network.

This is a personal, non-commercial hobby project. It is experimental, is tested with small language models on local hardware, and comes without any warranty.

- **Moodle versions:** 4.5 LTS to 5.3
- **Current version:** 3.0.0-beta4 (2026122601), a test release
- **Licence:** GNU GPL v3 or later for all plugins. The optional engine has [its own terms](#licences).

## Background

Most capable AI tools for teaching are offered as cloud services. Using them usually means a price for every user and the processing of student work on servers of a third party. For many schools and universities, one or both are difficult. This project looks at an alternative: models that run locally, under the rules of the institution, with source code that anybody can read.

The ideas are older than the code. They have accumulated over more than three years of working with Moodle and contributing to its community. They became practical when open language models got small enough for an ordinary server, and when Moodle 4.5 brought its own AI subsystem in October 2024. The code here is recent: it was first published in December 2026.

## Approach

- **Retrieval from course material.** Passages of a course are indexed. A question is answered from the passages found, with numbered references to them.
- **Access rights at the time of the question.** Enrolment and roles are checked for every question, not only when material is indexed.
- **Local by default.** Only servers in the local network are allowed. An administrator can allow another server; course material and questions then leave the network.
- **Privacy filter.** Known names, e-mail addresses and similar details are replaced before a text reaches a chat or image model. The filter is incomplete.
- **People decide.** Generated material is a draft. By default, teachers check feedback and points before learners see them.
- **Calculation outside the model.** Deadlines, late penalties and grade totals are calculated by Moodle where possible, not by the language model.

One plugin, `local_privateai`, connects to the models. The others are optional and use it. See [the plugins](docs/start/plugins.md) and [the functions in detail](docs/start/features.md).

![Mission Control, the overview page for administrators](docs/screenshots/mission-control.png)

## Preliminary observations

Private AI is tested with real language models on one computer, with invented course material. I read the results, compare them with the material and change the instructions for the models where they fall short. The figures come from small, informal tests, mostly a single run each. Some prompts were adjusted with the same questions. They are not a scientific evaluation and do not predict results in a real course.

| Task | `qwen2.5:7b` | `qwen2.5:3b` |
| :--- | :--- | :--- |
| Everyday questions about three courses, answered correctly | 36 of 40 | 32 of 40 |
| Answers that name a source | 18 of 20 | about 7 of 20 |
| Suggested points that were right (0 points every time: 15 of 30) | 21 of 30 | 18 of 30 |
| Written true or false questions with the wrong answer marked | 3 of 56 | 2 of 14 |
| Hints on drafts: planted gaps found | 8 of 8 | 7 of 8 |
| Hints on drafts: needless hints on fulfilled criteria | 5 of 10 | 8 of 10 |

Suggested points are not reliable enough for grading. The automated tests (PHPUnit and Behat) use a stand-in for the AI server, so that each run gives the same result. Larger models, ordinary server hardware and real courses are the next steps.

## Quality

| What | How much (version 3.0.0-beta4) |
| :--- | :--- |
| Unit tests | 914 tests with 15,691 checks on Moodle 5.3 and 15,686 on Moodle 5.0, with PostgreSQL. On Moodle 4.5 with MariaDB, where four plugins cannot be installed: 740 tests with 13,117 checks, one of them left out because this version has no penalty rules |
| Browser tests | 128 scenarios with 2,446 steps in Chrome on Moodle 5.3. The same on Moodle 5.0, except for one scenario that needs Moodle 5.1. On Moodle 4.5: 90 scenarios with 1,769 steps |
| Security | every page opened as administrator, teacher and learner with program code in the names of courses, activities, groups and servers: it was shown as text each time. As a tutor of one group, no learner of another group was found on 200 pages |
| Real models | see [Preliminary observations](#preliminary-observations) |

Not tested: large sites, larger models, ordinary server hardware and real courses. There was no outside audit. These numbers do not replace a trial on your own site. The [test plan](docs/TEST_PLAN.md) says how to repeat the tests.

## Limitations

- Language models make mistakes that look convincing. Do not use their output for grades, exams or decisions about people without checking it yourself.
- Speed on ordinary servers and the possible number of users have not been measured. There is no experience from everyday use.
- The privacy filter misses some details, for example first names on their own and anything in pictures.
- The German and French texts have not been read by native speakers.
- Exam questions, feedback drafts, simulations, videos, chapters, speaking practice, translation, plans of the course builder and new concept maps need the separate [Private AI Engine](docs/admin/engine.md).

The full list with the details of each test: [Known limitations](docs/reference/limitations.md).

## Installation

You need a Moodle test site, a server that can run a language model, and somebody who can install Moodle plugins.

1. Install [Ollama](https://ollama.com) on the Moodle server and start it.
2. Install all plugins at once with the [install script](docs/start/install.md#install-all-plugins-at-once) or [Composer](docs/start/install.md#install-with-composer). By hand: copy the plugin folders into your Moodle directory, or upload the zip files of a release, and open **Site administration > Notifications**. On Moodle 5.1 and later, plugin folders are under `public/`.
3. Open **Site administration > Plugins > Local plugins > Private AI > Setup assistant** and follow the steps.

Requirements, other AI servers and uninstalling: [Install the plugins](docs/start/install.md). Updating: [UPGRADING.md](UPGRADING.md).

## Documentation

| Topic | Guide |
| :--- | :--- |
| Overview and installation | [Getting started](docs/start/README.md) |
| Use by learners | [For learners](docs/learners/README.md) |
| Use in a course | [For teachers](docs/teachers/README.md) |
| Operation of the servers | [For administrators](docs/admin/README.md) |
| Data protection | [Privacy](docs/privacy/README.md) |
| Interfaces and extensions | [For developers](docs/developers/README.md) |
| Commands, limits and changes | [Reference](docs/reference/README.md) |

## About the project

Private AI is still a slightly silly personal hobby. I earn nothing from it. I make it in my own time because I think good learning tools should be within reach of every school and university, and because I hope that, someday, it helps to solve some of the biggest hurdles in academia.

I write code and share it. That is all. I have no idea whether anybody will ever want to use it for real, and I am curious to find out.

### Use and responsibility

- **No service.** I do not host, install or run Private AI for anybody, and there is no support contract. I may answer slowly or not at all, and I may stop working on it at any time.
- **No warranty.** The software is provided as it is, without any warranty. As far as the law allows, I am not liable for damage from using it. The licences say this in full.
- **Responsibility of the site.** Whoever installs Private AI checks whether it is suitable, secure and lawful there. That includes data protection, exams, accessibility and rules on AI. Nothing in these pages is legal advice.
- **No data for the author.** Private AI does not send me anything. Please do not send me real data of learners either, for example in an issue.
- **Test first.** Try it on a test site and keep backups.

### Independence

This is an independent project and does not speak for any institution. Names of universities, libraries and products appear only to say what Private AI works with. They do not mean a partnership or an endorsement.

Private AI is independent of Moodle Pty Ltd and is not endorsed by it.

## Contributing

Reports of errors, critical reviews and independent tests are the most useful contributions. A good test uses made-up data and a real AI server, and says what broke, what was confusing and what was simply wrong. Please [open an issue](https://github.com/nexterday/moodle-privateai/issues). Translations and code are welcome too, see [CONTRIBUTING.md](CONTRIBUTING.md). Please report security problems privately, see [SECURITY.md](SECURITY.md).

## Licences

**Plugins:** All Moodle plugins in this repository are under the **GNU General Public License v3.0 or later**, see [LICENSE](LICENSE).

**Private AI Engine:** The [engine](https://github.com/nexterday/privateai-engine) is a separate, optional program with its own repository, and is not part of the plugin packages. Its source is public, but it is not open source: it is under the **PolyForm Noncommercial License 1.0.0**, which allows use for education, research, public institutions and personal purposes, and does not allow commercial use.

Author and copyright: [Nexterday](https://github.com/Nexterday). No warranty, use at your own risk.
