<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Private AI in the Moodle App

The plugin `local_privateai_mobile` brings the assistant and the study tools into the official Moodle App. It has no settings.

## Switch it on

1. Copy the folder to `local/privateai_mobile` and open **Site administration > Notifications**.
2. Allow the app on the site under **Site administration > General > Mobile app > Mobile settings**.
3. People who are signed in see the assistant after they pull down to refresh, or sign in again.

To hide it, use **Site administration > General > Mobile app > Mobile features**.

## Good to know

- Every check happens on the server, as in the browser: access, limits, safety controls and the lock during a quiz attempt.
- It was tried in the web version of the app (5.2.1) with `qwen2.5:7b`, **not on a
  real phone** and not in an app under an own name.

What learners see is in [Use the assistant in the Moodle App](../../learners/moodle-app.md).
