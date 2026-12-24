<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Supporting the course builder

**Course builder.** Teachers find it in the course menu. They need `local/privateai:buildcourse`, the right to change the course
and its activities, and the teacher tools must be on in the course.

- **Planning needs the [Private AI Engine](../engine.md).** It gets the syllabus and the wishes before the privacy filter replaces names, so run it in
  your own network. Drafts that are ready can be changed and added to the course without it.
- The syllabus is read in the background, so cron has to run. The page shows how far it is, and says so when it failed.
- Scanned files need [text recognition](../server/text-recognition.md). Files without readable text are named on the page and left out.
- A draft has at most 20 sections and 60 activities. Very long syllabi are read in parts; the page says when the end was cut.
- Only kinds of activities the teacher may add are offered. For flashcards install the H5P content type *Dialog Cards*.
- **Texts of pages:** one request to the model for each draft, up to 30,000 characters of material, while the teacher waits. Nothing is stored until the teacher saves. It needs the same permissions and the engine with the task `write_page`.
- Drafts are stored with their files until they are built, deleted, or unchanged for 90 days. Only their owner sees them. They
  are not part of course backups.

**Companion files.** Private AI cannot look into SCORM packages and external tools. Teachers add a script, transcript or caption
file under **Private AI** in the settings of the activity, and the assistant answers from it. Learners cannot open the file,
but they can ask about what it says. Do not add answer keys.
