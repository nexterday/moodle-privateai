<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Data protection in the EU

This page collects the facts about Private AI that a data protection officer usually asks for. **It is not legal advice, and installing Private AI does not make a site compliant.** Your institution decides why and how data is used, and stays responsible.

## Where data goes

| Situation | Who receives texts of people |
| :--- | :--- |
| AI server, engine and media workers in your own network (default) | Nobody outside |
| An administrator allows a server outside your network | Whoever runs it: questions, course material and, depending on the feature, work of learners, recordings and pictures |
| An address outside is entered as a research library, a source of course material or a link to check | The other side sees the address of your server and what is searched for, not who asked |

- The plugins send no usage data to their authors and load nothing from other websites. The AI server itself downloads models from the Ollama library when you ask for one.
- **Outside servers can mean a transfer to another country.** Before you allow one, clarify where it stands, who can access it, the contract for processing on your behalf, and whether texts are kept or used for training. The plugin cannot check any of this.
- An address outside has to begin with `https`. A connection saved by an earlier version still works without it, and Mission Control then shows a warning.

## What is stored, and for how long

Everything is in the database and file storage of Moodle, except the search index when you use pgvector. "Until deleted" means that nothing removes it by itself.

| What | Personal? | How long |
| :--- | :--- | :--- |
| Conversations with the assistant, questions to teachers | Yes, with the text | 90 days, can be changed; 0 keeps them for good |
| Usage: who, plugin, course, model, tokens, time | Yes, without texts | 365 days, can be changed, at least 30 |
| X-ray traces | Yes, without texts | As usage |
| Finished background jobs | Who started them | 30 days |
| Course plans that were not added | Teacher | 90 days without a change |
| Lists of written questions, video plans | Teacher | 90 days without a change |
| Feedback drafts, hints before handing in | Yes, about work of learners | 180 days |
| Speaking practice (words, no sound) | Yes | 180 days after the last use |
| Drafts of workflow recipes, study sheets | Yes | 180 days, can be changed |
| Simulations and logbooks | Yes | Until deleted |
| Exams on paper: pictures of the pages, suggested points, requests for a second look | Yes, handwriting too | Until deleted |
| Search index | Course material. Grades and hidden material only if you switch that on | As long as the material |

Learners see a shorter version in [Who sees what learners write](../learners/privacy.md). Export and deletion of the data of a person work with the privacy tools of Moodle. **Backups of your database keep what was deleted since,** and course backups with user data contain conversations and simulations.

Logs of your web server and of the AI server are outside Moodle. Questions are not part of an address, so they do not appear in the usual access logs. An AI server can write requests to its own log when it is set to do so, so look at its settings.

## Notes for an impact assessment

You may need one before you start, for example when AI is used in many courses or helps with grading. Ask your data protection officer. This list can help:

- **Purpose:** Which features, for whom, and what they replace. Switch off the rest: every feature has a switch for the site, and most for a course too.
- **Minors, and data about health or beliefs:** Learners may type them although the assistant asks them not to. The [privacy filter](filter.md) does not recognise them.
- **Wrong answers:** [Known limitations](../reference/limitations.md) lists what went wrong in our tests. Try your own material and your own languages before you start.
- **Refusal:** Decide what learners get who do not want to use AI. Private AI has no form for consent.
- **Access:** [Permissions](../reference/capabilities.md) says who can read what.

## AI that helps with grades

The EU AI Act counts systems that evaluate what people have learned, or decide about access to education, as **high-risk**. It depends on how you use a feature, so clarify it before you use drafted feedback, suggested points, assessed simulations or checks for exams. The duties for such systems apply from 2 December 2027. Private AI has not been certified for such a use. **Suggested points for [exams on paper](../admin/teacher-tools/paper-exams.md#data-protection) are such a system in all likelihood,** also when a teacher decides about each point. They are off until an administrator allows them.

What the plugins do towards human oversight:

- **A person decides.** Feedback, points, questions, replies, translations and descriptions are drafts until a teacher saves or releases them. Exception: a teacher can choose that the result of a simulation is released without a check.
- Drafts say that AI wrote them and can be wrong, and most show what they rest on.
- Private AI has no feature that recognises emotions, predicts who will fail or detects AI-written text.
- An administrator can [pause AI](../admin/operate/safety-controls.md) at once.

What they cannot do: make sure that a teacher really reads a draft. Give people time for it, and look at samples.

## Telling people that it is AI

- The assistant, simulations and speaking practice name themselves as AI, and warn that answers can be wrong.
- Drawings and film clips made by AI are marked in the video.
- A text that a teacher took over, for example feedback or a question, carries no mark. For the text of a page, a line can be added. Decide in your institution when AI must be mentioned.

## Before you start

1. Decide on servers, features and storage times, and write them down.
2. Add Private AI to your privacy notice and your record of processing.
3. Agree on rules for teachers: what they check, and what they may not upload.
4. Tell learners what the assistant is for and [who sees what they write](../learners/privacy.md).
5. Look at the health checks in Mission Control. They warn about a filter that is off, endless storage and unprotected connections.
