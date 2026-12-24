<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Supporting speaking practice

Teachers write exercises under **Speaking practice** in the course menu: a language, a level and who learners talk to. The chat
model plays that role.

- **Speaking practice needs the [Private AI Engine](../engine.md)**. It gets what learners say and write before the privacy filter replaces names, so
  run it in your own network. Without it, learners read that the feature is not ready and whom to ask.
- A worker for transcripts lets learners speak, and a voice reads the answers aloud. Without them learners type and read.
- Learners wait for every answer, so use a fast model for transcripts and set **Voices** for each language you teach. A
  small Whisper model needs a graphics card or a few seconds per sentence.
- These requests do not go through cron. Each keeps one PHP process of the web server busy until the answer is there. When a
  whole class practises at once, allow for as many processes and limit requests under **Connected plugins** if needed.
- Browsers offer the microphone only on pages with HTTPS.
- A recording is at most a minute long and 4 MB large, so `post_max_size` in PHP must allow 6 MB. It is deleted as soon as it is
  written down. Moodle keeps the words for the learner until they delete them, or 180 days after the last use.
- Teachers and managers cannot read conversations in Moodle, and the X-ray holds none of their words. They are in the database and
  its backups, like everything else.
- With **grounded answers only** switched on, nobody can practise, because the partner does not answer from course material.
- `local/aivideo:generate` decides who writes exercises, `local/aivideo:voicelab` who may practise.
