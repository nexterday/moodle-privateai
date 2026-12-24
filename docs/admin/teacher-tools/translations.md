<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Supporting course translation

With `local_aitranslate`, teachers find **Translations** in the menu of a course. They have pages, book chapters and descriptions of assignments translated,
check them next to the original and show them to learners.

- **It needs a model and the [Private AI Engine](../engine.md)** with the task `translate_texts`. After an update of the engine, check it once under
  **Connections**, so that Private AI sees its new task.
- **Choose the model by language, and have a speaker look at a sample.** No language has been checked by a speaker yet, so every language shows a warning.
  In our try `qwen2.5:7b` was usable as a draft in German, French and Spanish, with wrong terms in each of them, and poor in Arabic. `qwen2.5:3b` was clearly worse.
- **Load:** With `qwen2.5:7b` on one computer, a page with 14 short passages took about 20 seconds. The work runs in the background. With
  [Night-Shift](../server/night-shift.md) it waits for the night.
- When the AI server is off, a text is tried three times. Then it counts as failed, and what was already translated stays.
- **It does not use Moodle's multi-language filter.** The original stays as it is, and translations have a page of their own. Texts written for that filter are left out.
- Translations are shown with the same rules as the original. Who cannot open an activity cannot read its translation.
- `local/aitranslate:manage` decides who may translate, by default editing teachers and managers. Requests to the model are in X-ray, and Moodle's log
  shows who showed a translation to learners or hid it.
- Translations are part of course backups, without the names of teachers. They are deleted with the activity.
