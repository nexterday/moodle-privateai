<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Why Private AI exists

Private AI began with a question: can a Moodle server on modest hardware, even a machine with 16 GB of memory and no graphics card, run a useful assistant that answers from course material, without sending the data of learners to a cloud service?

The ideas are older than the code. They have accumulated over more than three years of working with Moodle and contributing to its community. They became practical when open language models got small enough for an ordinary server, and when Moodle 4.5 brought its own AI subsystem in October 2024. The code is recent: it was first published in December 2026.

The aim is easy to say and hard to reach: schools and universities should not have to choose between the privacy of learners, their budget and good learning tools.

Four principles guide the work:

1. **Open source plugins:** All plugins are released under the GNU GPL v3 or later. You can use, study, change and share them. The optional Private AI Engine is a separate program with [its own terms](plugins.md#licences). Running your own models costs no token fees, only hardware and electricity.
2. **Modest hardware:** The project is meant for institutions with small budgets as well. Small models run without a graphics card, but they are slower and make more mistakes.
3. **Local control of data:** By default Private AI only talks to servers in your own network. An administrator can allow a server outside it; course material and questions then leave your network. Enrolment and roles are checked every time a question is asked.
4. **Explained operation:** A setup assistant, explained settings and health checks support setup and daily use. Someone still has to install and look after an AI server, so plan for a person who is comfortable with that.

## Design decisions

Most capable AI tools for teaching are cloud services, so student work is processed on servers of a third party. This project studies an alternative: open models, run locally, with source code anybody can read.

| Decision | Reason | Cost |
| :--- | :--- | :--- |
| Answer from course material | Readers can check the source | Answers can still be wrong |
| Check access at every question | Roles and enrolments change | More work for each question |
| Replace known names before a model reads a text | Models need no names | The filter misses some, and all in pictures |
| Treat results as drafts | Models make convincing mistakes | Teachers need time to check |

The plugin `local_privateai` connects to the models. [The other plugins](plugins.md) are optional. Some [functions](features.md) also need the separate [Private AI Engine](../admin/engine.md), which prepares the instructions for a model and checks its answers.

## A personal project

Private AI is still a slightly silly personal hobby. I earn nothing from it. I make it because I think good learning tools should be within reach of every school and university, and because I hope that, someday, it helps to solve some of the biggest hurdles in academia.

I make Private AI in my own time. It is an independent project and does not speak for any institution. Names of universities, libraries and products appear only to say what Private AI works with. They do not mean a partnership or an endorsement.

It owes a lot to open conversations about teaching and AI, in the Moodle community and beyond. Thank you to everyone who shared a thought.

I am not an AI scientist. Some features may turn out to be far-fetched, or not all that useful in a real course. If you find one, please tell me.

Private AI is independent of Moodle Pty Ltd and is not endorsed by it.

## What to expect

I write code and share it. That is all. I have no idea whether anybody will ever want to use it for real, and I am curious to find out.

- **No service.** I do not host, install or run Private AI for anybody, and there is no support contract. I may answer slowly or not at all, and I may stop working on it at any time.
- **No warranty.** You get the software as it is, without any warranty. As far as the law allows, I am not liable for damage from using it. The licences say this in full.
- **You decide, and you are responsible for your site.** Whoever installs Private AI checks whether it is suitable, secure and lawful there. That includes data protection, exams, accessibility and rules on AI. Nothing in these pages is legal advice.
- **I do not get your data.** Private AI does not send me anything. Please do not send me real data of learners either, for example in an issue.
- **Try it on a test site first,** and keep backups. It has not been proven in everyday use.

## Testers wanted

This is the project of one person in their free time. I cannot test everything the way a professional team would.

If you test software or run Moodle professionally and would like to put Private AI through a serious test, I would be glad to have your help. What helps most is a test site with made-up data and a real AI server, and an honest report of what broke, what was confusing and what was simply wrong. Please [open an issue](https://github.com/nexterday/moodle-privateai/issues) and tell me what you could test. Security problems go by private message, see [SECURITY.md](../../SECURITY.md).
