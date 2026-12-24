<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Trace a request

Open **Site administration > Plugins > Local plugins > Private AI > X-ray**. Managers can use the page
(`local/privateai:missioncontrol`).

- **Requests** lists every AI request with its result and duration. *Refused* means a rule said no, as
  intended, for example a limit or the exam lockdown. *Failed* means something is broken. Open a request
  to see which stage took the time or stopped it, and what to do.
- **Replay sandbox** asks a question the way a chosen person would. Their courses, permissions and limits
  apply, and nothing is added to their conversation or usage. Testing as someone else also needs
  `moodle/user:loginas`, because the answer can contain anything that person may see. The Moodle log
  records who was tested, without the question.
- **Diagnostic file** creates a zip for a support request or a public issue. Private settings appear only
  as set or empty.

Traces never contain a question, a source or an answer. They are deleted together with the usage
statistics (**Keep usage statistics for**).
