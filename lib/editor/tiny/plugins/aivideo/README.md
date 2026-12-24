<!--
This file is part of Moodle - https://moodle.org/
@package    tiny_aivideo
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Private AI videos in the editor (`tiny_aivideo`)

Part of the [Private AI suite](https://github.com/nexterday/moodle-privateai/blob/main/README.md). Adds the button "Insert a video made with Private AI" to the
TinyMCE editor, in the toolbar and in the Insert menu.

- Lists the finished videos of the course and inserts the chosen one with its captions.
- The video and the captions are copied to the files of the text. They follow the access rules of the activity and are part of
  its backup. Changing or deleting the video in Video AI later does not change the copy.
- Videos that are larger than the text allows are shown, but cannot be chosen.

- Requires Moodle 5.0 to 5.3, `local_privateai` and `local_aivideo`.
- Capability `tiny/aivideo:use` (teachers and managers by default). The user also needs to see the videos of the course, and the
  text must accept files.
- The filter "Multimedia plugins" shows the video in the Moodle player. Without it the browser's own player is used.

Author: [Nexterday](https://github.com/Nexterday). License: GNU GPL v3 or later. Use at your own risk.
