<!--
This file is part of Moodle - https://moodle.org/
@package    local_aitranslate
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Private AI course translation

Offers pages, book chapters, descriptions of assignments and their captions in other languages. A model writes a draft, a teacher compares it with the
original and approves it, and only then learners can read it.

* Links, formulas, code and pictures stay where they are. Doubtful passages are marked, but not every mistake is found.
* A changed passage is shown in the original until its new translation is approved.
* Needs [`local_privateai`](../privateai) and a connected Private AI Engine. Works on Moodle 4.5 to 5.3.

Copy the folder to `local/aitranslate` and open **Site administration > Notifications**. The guides are in the documentation of the suite.

Use at your own risk.
