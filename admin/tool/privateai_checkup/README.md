<!--
This file is part of Moodle - https://moodle.org/
@package    tool_privateai_checkup
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Private AI course check-up (`tool_privateai_checkup`)

Part of the [Private AI suite](https://github.com/nexterday/moodle-privateai/blob/main/README.md). Finds old dates, dead links, missing files and empty
sections in a course. Teachers see where to fix each one. Nothing is changed by itself.

**What it finds without AI**

- Activities that end before the course starts, close before they open or are planned after the end of the course.
- Links to web pages that do not exist any more, to deleted activities, and into another course after a copy.
- Pictures and files that a text shows but that are not there, and File activities without a file.
- Sections with a title and nothing else.
- Pictures without a description, headings that skip a level, links such as "here" and tables without header cells.

**What it finds with AI**

- Rules that may contradict each other, such as two dates for one deadline in a text and in the settings. **These hints are often wrong, and
  some contradictions are not found.** Teachers see both places next to each other.
- Descriptions of pictures, as a suggestion that a teacher checks before it is saved. **They can hold mistakes.** This needs an image model and the task
  `write_alt_text` of the engine. The picture goes to the model and never to the engine.
- The search for contradictions needs a model connected to Private AI and the [Private AI Engine](https://github.com/nexterday/privateai-engine) with the task
  `find_contradictions`, a separate program for your own server. The engine is not part of this plugin and has its own licence, the PolyForm
  Noncommercial License 1.0.0. It gets the texts and documents of the course before names are replaced. Run it in your own network.

**How to use it**

- Copy the folder to `admin/tool/privateai_checkup`, and install `local_privateai` first. The hub can stay switched off.
- Open a course and choose **More > Course check-up > Check now**. Links and AI hints are checked in the background with cron.
- `tool/privateai_checkup:check` decides who may check a course, by default editing teachers and managers.

**Good to know**

- Your server opens the public web pages that teachers link to. The other websites see its address and nothing else. This can be switched off in the settings
  of the plugin.
- Addresses inside your own network are never opened.
- Only the last check-up of a course is kept, and it is not part of course backups.

Requires Moodle 4.5 to 5.3 and `local_privateai`.

Author: [Nexterday](https://github.com/Nexterday). License: GNU GPL v3 or later. Use at your own risk.
