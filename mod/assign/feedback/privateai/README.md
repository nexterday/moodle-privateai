<!--
This file is part of Moodle - https://moodle.org/
@package    assignfeedback_privateai
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Private AI feedback drafts (`assignfeedback_privateai`)

Part of the [Private AI suite](https://github.com/nexterday/moodle-privateai/blob/main/README.md). Drafts feedback for the people who grade assignments, on the AI
servers of the site.

**For graders**

- One draft for each criterion of the rubric or marking guide, and one for the work as a whole, next to the submission.
- Each draft shows the words of the work it refers to and suggests a level or points. A quotation that is not in the work
  is never shown.
- **Use this draft** puts the text and the suggestion into Moodle's own grading form. Change what you like, then save.
  Learners see only what was saved there. Nothing is graded or published automatically.
- For a whole class, choose the submissions and **Draft feedback**, or open **Feedback drafts**. The work runs in the
  background and a message tells you when it is finished.
- An assignment without a rubric or marking guide can get a drafted one, which opens in Moodle's editor.

**For learners**

- When the assignment asks for it, learners list where AI helped them. The list is their own statement. Conversations with
  the course assistant are never read.

**Good to know**

- An administrator has to connect the [Private AI Engine](https://github.com/nexterday/privateai-engine), a separate program for your own
  server. It is not part of this plugin and has its own licence, the PolyForm Noncommercial License 1.0.0.
- The engine gets the text of the submission before names are replaced. Run it in your own network.
- Reads online text and the files the Private AI hub can read, up to about 5,000 words for each submission. The panel says
  when something was left out.
- Names of learners and names of files are not sent to the model. A name inside the text or a file is part of the work.
- Drafts are removed after 180 days, and at once when the submission is removed.
- Switch it on for each assignment under **Feedback types**, or for new assignments in the plugin settings.
- Models make mistakes. A grader is responsible for every grade.

Requires Moodle 4.5 to 5.3, `local_privateai` and a Private AI Engine with the tasks `draft_feedback` and `draft_grading_form`.
Hints need the task `give_hints`, and feedback from notes needs `word_notes` (engine 0.2.0).

Author: [Nexterday](https://github.com/Nexterday). License: GNU GPL v3 or later. Use at your own risk.
