<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Security

Please report security problems privately through GitHub's
[private vulnerability reporting](https://github.com/Nexterday/moodle-privateai/security/advisories/new),
not in public issues. You will get an answer within a week.

Only the latest release is supported with security fixes.

## Design notes

- AI connections are limited to localhost and private networks unless an administrator opts in per
  connection. Moodle's cURL blocked hosts and allowed ports settings apply to every request.
- Keys and passwords of connections are encrypted with `\core\encryption` and never sent to the
  browser.
- Every answer is built only from content the asking user can access; access is checked again at
  question time, not only at indexing time.
- Prompts and answers are never written to logs or events. Events carry ids only.
