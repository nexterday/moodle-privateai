<!--
This file is part of Moodle - https://moodle.org/
@package    local_privateai_mobile
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Private AI in the Moodle App (`local_privateai_mobile`)

Part of the [Private AI suite](https://github.com/nexterday/moodle-privateai/blob/main/README.md). Brings the assistant and the study tools into the official
Moodle App.

**What it does**

- **AI assistant** in the menu of the app answers questions about all courses of a person, and in a course about that course, with sources.
- A course also has summaries, explanations, flashcards and practice questions.
- Answers appear while they are written. Phones that lose the network for a moment collect the answer afterwards.
- A course with speaking practice (`local_aivideo`) has a link that opens it in the browser.

**How to use it**

- Copy the folder to `local/privateai_mobile`, and install `local_privateai` first. There are no settings.
- The app must be allowed on the site: **Site administration > General > Mobile app > Mobile settings**.
- People who are signed in see the assistant after they pull down to refresh, or sign in again.

**Good to know**

- Every check happens on the server, as in the browser: access, limits, safety controls, and the lock during a quiz attempt.
- The app shows neither pictures of concept maps nor the desk, and has no buttons to ask a teacher or to report an answer. Use the browser for these.
- It needs a connection. Nothing works offline, except reading what is on the screen.
- To hide it in the app, use **Site administration > General > Mobile app > Mobile features**.

Requires Moodle 4.5 to 5.3 and `local_privateai`.

Author: [Nexterday](https://github.com/Nexterday). License: GNU GPL v3 or later. Use at your own risk.
