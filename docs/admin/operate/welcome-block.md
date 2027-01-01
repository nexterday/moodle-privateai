<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Welcome block

The plugin `block_privateai_welcome` shows people on their dashboard what they can do next with Private AI.

| Who | What they see |
| :--- | :--- |
| Learners | The next deadline, a link to [their desk](../../learners/assistant.md#your-desk), the assistant of their courses, and three first steps they can hide |
| Teachers | The tools of each course they teach, with the number of open questions of learners |
| Administrators | Whether anything failed in the last hour, with a link to Mission Control |

The link to the desk appears when the desk is switched on and the person has a course with the assistant. It is hidden during an exam lockdown.

It never asks an AI server, so it does not slow the dashboard down.

## Add it

- **For everybody:** open **Site administration > Appearance > Default Dashboard page**, switch editing on, add **Private AI welcome** and
  reset the dashboards of all users. **The reset removes blocks people have added themselves.**
- **For yourself:** switch editing on on your dashboard and add the block.
- It also works on the front page. Visitors who are not signed in do not see it.

## A link in the main menu

To have the desk in the main menu of Moodle as well, open **Site administration > Appearance > Advanced theme settings** and add this line
to **Custom menu items**:

```text
Your desk|/local/privateai/index.php
```

Moodle shows such an entry to everybody, also to people without a course that has the assistant.

The note for administrators comes from the records of the last hour. It says nothing about a server nobody has used, so Mission Control
stays the place for a full check.
