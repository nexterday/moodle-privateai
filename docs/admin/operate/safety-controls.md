<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Pause AI or lock it for exams

Open **Site administration > Plugins > Local plugins > Private AI > Safety controls**. Managers can use
the page (`local/privateai:breakers`). Changes apply from the next request; an answer that is already
being written finishes first.

| Control | Stops | Keeps running |
|---|---|---|
| **Pause all AI** | Every AI feature for everyone, indexing and background jobs | The tests in the setup assistant, so you can check a repair |
| **Exam lockdown** | Every AI feature for people | Indexing |
| **Grounded answers only** | Answers without a source in the course | Everything else |

- Set an end time, and nobody has to remember to switch the control off.
- **Exam lockdown** covers the whole site, or the course categories you choose between the start and
  end time. With categories, anyone who has an open quiz attempt in one of them is locked in all their
  courses until they submit, also before the start time.
- By default the lockdown includes teachers. Tick **Teachers keep AI** if they should go on preparing
  material in the courses they teach.
- Learners see why AI is resting and when it returns. Teachers and administrators see a notice with your
  reason above the content of every page.
- Jobs that people started wait and run afterwards.
