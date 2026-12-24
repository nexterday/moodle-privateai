<!--
This file is part of Moodle - https://moodle.org/
@package    block_privateai
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Private AI classroom (`block_privateai`)

Part of the [Private AI suite](https://github.com/nexterday/moodle-privateai/blob/main/README.md). A block for courses that helps to learn from mistakes and to prepare the
next lesson.

**Without AI**

- **Warm-up:** Learners get back questions they got wrong in a quiz, after 1, 3, 7, 14 and 30 days, at most five a day. Only when the quiz shows the right answers.
- **Difficult questions:** Teachers see what most learners got wrong, and the most frequent wrong answer.
- **Exit tickets:** Up to three questions at the end of a lesson. Teachers see numbers from the third answer on, and no names.

**With a model and the Private AI Engine**

- Ideas for the lesson about difficult questions. **AI does not know why learners chose an answer, and its ideas can be wrong.**
- Summaries of discussions with links to the posts, without the names of the people who wrote.
- Themes in the free answers of feedback activities, with the answers behind each one. The numbers are rough.
- Drafted exit tickets that a teacher checks and opens.

The [Private AI Engine](https://github.com/nexterday/privateai-engine) is a separate program for your own server with its own licence, the PolyForm Noncommercial License
1.0.0. It is not part of this plugin.

**How to use it**

- Copy the folder to `blocks/privateai`, and install `local_privateai` first. The hub can stay switched off.
- Open a course, switch editing on and choose **Add a block > Private AI classroom**.

**Good to know**

- The database holds who answered an exit ticket, so that nobody answers twice. Teachers cannot see it.
- In courses with separate groups teachers see their own groups only.
- Tickets, answers and the warm-up are deleted with the course and are not part of course backups.

Requires Moodle 4.5 to 5.3 and `local_privateai`.

Author: [Nexterday](https://github.com/Nexterday). License: GNU GPL v3 or later. Use at your own risk.
