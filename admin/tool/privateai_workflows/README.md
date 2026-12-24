<!--
This file is part of Moodle - https://moodle.org/
@package    tool_privateai_workflows
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Private AI workflow recipes (`tool_privateai_workflows`)

Part of the [Private AI suite](https://github.com/nexterday/moodle-privateai/blob/main/README.md). Teachers switch on a recipe, and it prepares something when
something happens in their course. Nothing reaches a learner before a teacher has read it.

| Recipe | When | What it prepares |
| :--- | :--- | :--- |
| **Reply to unanswered questions** | Nobody has replied to a topic of a learner for some hours | A reply from the course material, for the teacher to post |
| **Study sheet after a weak quiz** | A grade in a quiz is below a limit | A study sheet about the questions that went wrong, for the teacher to send |
| **Check copied courses** | Somebody makes a new course from this one | A course check-up of the copy, and a message to its teachers. Needs no AI |

**What teachers can rely on**

- Each recipe has two or three blanks to fill in and a preview of what it would have found in the last seven days.
- A recipe looks only at what happens after it is switched on, prepares at most the number a day the teacher allows, and sends at most three messages a day.
- Drafts use only material that everybody in the course can read. Own grades of a learner and posts in forums stay out.
- Teachers see the sentences a draft is based on, figures that are not in the material, and a note when a question looks like an exercise.

**What it needs**

- `local_privateai` and, for the third recipe, `tool_privateai_checkup`.
- For the first two recipes a model connected to Private AI and the [Private AI Engine](https://github.com/nexterday/privateai-engine) with the tasks
  `draft_reply` and `write_sheet`, a separate program for your own server. The engine is not part of this plugin and has its own licence, the
  PolyForm Noncommercial License 1.0.0. It gets the question and the passages before names are replaced. Run it in your own network.
- Cron. Moodle looks for work every 15 minutes.

**Good to know**

- **Drafts can be wrong.** Small models often copy a rule correctly and draw the wrong conclusion from it.
- The recipe for study sheets looks at the grades of learners. Check whether your rules on data protection allow that.
- Administrators can pause all recipes at once, and choose which ones teachers may use.
- `tool/privateai_workflows:manage` decides who may use recipes, by default editing teachers and managers.
- Recipes and drafts are not part of course backups.

Requires Moodle 4.5 to 5.3. Copy the folder to `admin/tool/privateai_workflows`.

Author: [Nexterday](https://github.com/Nexterday). License: GNU GPL v3 or later. Use at your own risk.
