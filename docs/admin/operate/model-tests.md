<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Try and compare models

Open **Site administration > Plugins > Local plugins > Private AI > Model tests**.

**Demo course.** *Create the demo course* makes a hidden course about the water cycle in your language, as far as the
plugin is translated. Learners cannot see it. The assistant can answer from it after the next background run. *Remove
the demo course* deletes it with everything in it, like any other course. You need permission to create courses.

**Test questions.** Teachers open *Test questions for AI* in the settings menu of their course. Five to ten questions
that the material answers clearly are a good start. If one activity holds the answer, name it: a good answer then has
to cite it. A course can have at most 50 questions.

**Test runs.** Choose a course and a model, and start a run. It asks every question in the background and never changes
the model learners use. Download a model in the Model Manager first if you want to compare it. To replace the model in use, follow
[Change the model safely](model-change.md).

| Column | Meaning |
|---|---|
| Grounded | Share of sentences whose words mostly appear in the material the model received |
| Citations | Share of citations that exist and fit their sentence; 0 if the named activity was not cited |
| Seconds per answer | Average time, including the time to load the model |

- Only runs with the same questions are compared. If you change a question, start new runs.
- The scores compare words, not meaning. An answer that only repeats the question can score high, and an answer in
  another language than the material scores low.
- Material that is personal or belongs to a group is never used in a run.
- Runs wait while all AI is paused. The exam lockdown does not stop them.
- Teachers can ask up to ten of these questions before and after a change, under *Improve answers* in their course. This does not make a run.
  It needs up to two answers of the model for each question, so many teachers at once can slow the assistant down. A teacher can try 100 questions an hour.
- Runs are deleted together with the usage records, after the time set in the Settings Studio.
