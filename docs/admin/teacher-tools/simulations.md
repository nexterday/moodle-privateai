<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Supporting simulations

With `mod_aisimulator`, teachers add the activity **Simulation** to a course.

- **Simulations need the [Private AI Engine](../engine.md)**. It gets what learners say and write before the privacy filter replaces names, so run
  it in your own network. Without it, learners read that the simulation is not ready. Attempts that were handed in wait for a teacher.
- While a learner talks, each turn is one request, and the learner waits for the answer. A class that starts at the same moment
  sends as many requests at once, so try it with a few people first. The AI server answers them one after the other when it has no
  room for more.
- Speaking needs a [speech server](../media/worker.md). Without one, learners type. A recording has at most 120 seconds or 8 MB and is
  deleted as soon as it is written down.
- After an attempt is handed in, cron has it assessed: one request for each criterion and one for the summary. These requests ask
  Ollama for a larger context window. They wait for a pause and for the exam lockdown to end, but not for the off-peak window.
- After an error the assessment goes on where it stopped. After three errors the teacher grades by hand or asks the AI again.
- A task that runs every 15 minutes hands in attempts that are still open after the end.
- Logbooks and simulations with **Use the course material** search the course, so it has to be [indexed](../../start/install.md). When only
  grounded answers are [allowed on the site](../operate/safety-controls.md), other simulations rest.
- Learners should know that AI plays the other side and suggests the result. The start page says so. By default a teacher checks
  every result. In the EU and elsewhere, strict rules can apply to AI that grades people. Ask the person responsible for
  data protection or compliance before results reach learners without a teacher.
- Attempts are kept until they are deleted, by the teacher, a course reset or a privacy request. They are part of course backups
  with user data, sound is not stored.
- `mod/aisimulator:grade` lets people read what learners said. In separate groups they see only learners of their own groups. To
  stop the activity everywhere, switch it off under **Connected plugins**.
