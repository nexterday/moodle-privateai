<!--
This file is part of Moodle - https://moodle.org/
@package    quiz_privateai
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Same answers together (`quiz_privateai`)

Part of the [Private AI suite](https://github.com/nexterday/moodle-privateai/blob/main/README.md). A report for the quiz that shows the same written answers
together, so a teacher marks each of them once.

**No AI is used.** The report needs no model, no server and no other plugin of the suite.

- Works with the question types *Essay* and *Short answer*, for answers of up to 300 characters without pictures, files or special formatting.
- Answers are the same when they differ only in capitals, in the number of spaces or in a mark at the end. With a digit in the answer, capitals count
  too. The teacher sees every way an answer was written and can take some out.
- Points and comments are saved by the marking of the quiz itself, with its history and events. Points that were given by hand stay unless the
  teacher chooses to change them.
- The report suggests no points and shows no names.

**How to use it**

- Copy the folder to `mod/quiz/report/privateai`.
- Open a quiz and choose **Results > Same answers together**. This needs the permission `mod/quiz:grade`.

Requires Moodle 4.5 to 5.3.

Author: [Nexterday](https://github.com/Nexterday). License: GNU GPL v3 or later. Use at your own risk.
