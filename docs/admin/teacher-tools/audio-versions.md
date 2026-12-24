<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Supporting audio versions

With `local_aivideo` and a voice, teachers see **Create audio version** on Pages and on the chapters of Books. Nothing is
read aloud by itself.

- The text goes to the worker in pieces of about a minute, one background task each. With Night-Shift on, they wait for the
  night.
- A text can have about 100,000 characters, roughly two hours. An hour of sound takes up to 60 MB, depending on the worker.
- The audio version belongs to one state of the text. After any change learners do not hear it any more, until a teacher
  creates a new one. The new one replaces the old file.
- Who may read the text may listen to it. The sound goes when the chapter or activity goes.
- `local/aivideo:generate` decides who may create them, by default teachers and managers.
