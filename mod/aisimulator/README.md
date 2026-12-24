<!--
This file is part of Moodle - https://moodle.org/
@package    mod_aisimulator
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Simulation (`mod_aisimulator`)

Part of the [Private AI suite](https://github.com/nexterday/moodle-privateai/blob/main/README.md). An activity in which learners practise difficult conversations with a partner
played by AI, or keep a practice logbook with a coach. The models run on the AI servers of the site.

**For teachers**

- Add the activity **Simulation** and choose a template: oral examiner, simulated patient, safety inspector, upset customer,
  language partner, practice logbook, or an empty one. Change all texts as you like.
- Decide what learners know and what only the AI knows, for example symptoms they have to ask about.
- Set up to eight criteria with points. After an attempt, the AI suggests points and feedback for each of them, with a quotation
  of what the learner said.
- By default learners see a result only after you have checked and released it. You can change everything, also later.
- Try the simulation out yourself. Your own attempts do not count.

**For learners**

- Type, or speak and listen when the site has a speech server.
- In a logbook, write about your working days. The coach shows where the course fits in.
- Read the feedback and take the next step in another attempt.

**Good to know**

- An administrator has to connect the [Private AI Engine](https://github.com/nexterday/privateai-engine), a separate program for your own
  server. It is not part of this plugin and has its own licence, the PolyForm Noncommercial License 1.0.0.
- The engine gets what learners say and write before names are replaced. Run it in your own network.
- The partner can leave its role or give away what learners should find out. Try each simulation yourself first.
- Grades (points or a scale), completion, opening and closing times, groups, course reset, backup and privacy export work as in
  other activities.
- Teachers can read what learners say and write. Learners are told so before they start.
- Recordings are deleted as soon as they are written down. Pronunciation is not judged.
- Models make mistakes. The teacher is responsible for every grade.

Requires Moodle 4.5 to 5.3, `local_privateai` and a Private AI Engine with the tasks `play_role`, `coach_entry` and `assess_practice`.

Author: [Nexterday](https://github.com/Nexterday). License: GNU GPL v3 or later. Use at your own risk.
