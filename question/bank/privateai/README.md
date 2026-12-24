<!--
This file is part of Moodle - https://moodle.org/
@package    qbank_privateai
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Private AI questions (`qbank_privateai`)

Part of the [Private AI suite](https://github.com/nexterday/moodle-privateai/blob/main/README.md). Writes questions for the question bank from course material and checks the
questions of a quiz, on the AI servers of the site.

**Write questions**

- Open the question bank and choose **Write questions with AI** in its menu. Pick activities, or enter a topic to search the
  whole course for.
- Multiple choice, true or false, matching, short answer and essay questions, up to 30 at a time, spread over the levels of
  Bloom's taxonomy you choose.
- Every wrong answer of a multiple choice question explains the mistake. Essay questions come with notes for graders.
- You look at all questions first and choose which ones to save, in which category, as drafts or ready to use. Nothing reaches
  the question bank by itself.
- Saved questions carry the tags `Private AI`, their level (for example `Bloom: apply`) and their source.

**Check a quiz**

- Open a quiz and choose **More > Check questions with AI**.
- A table shows how many questions and marks belong to each level. Tags count; for other questions the check estimates the level.
- The check points out unclear wording, possible bias, and questions that give away the answer to another one. A quotation that
  is not in the question is never shown. Your quiz is not changed.

**Before you start**

- An administrator has to connect the [Private AI Engine](https://github.com/nexterday/privateai-engine), a separate program for your own
  server. It runs with Docker or with Python alone, and the page **Connections** of Private AI shows how. It says what to ask the model and
  checks the answers. Without it, the plugin says that it is not ready.
- The engine is not part of this plugin and has its own licence, the PolyForm Noncommercial License 1.0.0.
- The engine gets the course material, or the questions with their answers, before names are replaced. Run it in your own network.

**Good to know**

- The work runs in the background with cron, and a message tells you when it is finished.
- Up to about 5,000 words of material are read at once. The page says when something was left out.
- Random questions of a quiz are not checked, and pictures in questions are not seen.
- Lists of written questions and checks are deleted 90 days after their last change. Saved questions stay.
- Models make mistakes, and **true or false questions sometimes have the wrong answer marked**. The teacher is responsible for every question.

Requires Moodle 4.5 to 5.3, `local_privateai` and a Private AI Engine with the tasks `write_questions` and `check_questions`.

Author: [Nexterday](https://github.com/Nexterday). License: GNU GPL v3 or later. Use at your own risk.
