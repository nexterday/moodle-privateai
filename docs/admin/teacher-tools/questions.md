<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Supporting question writing

With `qbank_privateai`, teachers find **Write questions with AI** in the menu of the question bank and **Check questions with AI**
under **More** in a quiz. The teacher tools of Private AI must be on in the course.

- **Both need the [Private AI Engine](../engine.md)**. Without it, teachers read that the feature is not ready and whom to ask.
- The engine gets the material or the questions of the quiz, with the right answers, before the privacy filter replaces names. Run it in
  your own network.
- Both run in the background with cron and do not wait for the off-peak window. Up to four questions are written in one request,
  and six are checked in one request. A quiz with 30 questions needs six requests.
- After an error the work goes on where it stopped. After three errors it ends, and the page shows the reason.
- Up to 30,000 characters of material are read. Like feedback drafts, these requests ask Ollama for a larger context window.
- For a topic without chosen activities, the course has to be [indexed](../../start/install.md).
- Lists of written questions and checks are deleted 90 days after their last change. They are not part of course backups; saved
  questions are.
- `qbank/privateai:generate` decides who may have questions written. Saving also needs `moodle/question:add`, and a check needs
  `mod/quiz:manage`. To stop the plugin everywhere, switch it off under **Connected plugins**, or disable it under
  **Site administration > Plugins > Question bank plugins**.
