<!--
This file is part of Moodle - https://moodle.org/
@package    local_paperexams
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Exams on paper

Marks exams that learners write by hand. An assignment gets answer sheets with a number in place of the name. Teachers upload the scans, check the order of the
pages and give the points next to the picture. Learners see their scans when the points are released, and can ask for a second look.

* A model on your own server can read the page numbers and the handwriting. Everything works without it.
* If an administrator allows it, a language model suggests points for a text a teacher has checked. A teacher decides about each criterion. This was tried
  only with answers made on a computer.
* Points are saved in the assignment, with its rubric, marking guide, workflow and gradebook.
* Needs [`local_privateai`](../privateai). Works on Moodle 4.5 to 5.3. Reading needs a connected Private AI Engine and an image model.

Copy the folder to `local/paperexams` and open **Site administration > Notifications**. The guides are in the documentation of the suite.

Use at your own risk.
