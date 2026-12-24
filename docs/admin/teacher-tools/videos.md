<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Supporting video plans

With `local_aivideo`, teachers find **Make a video** in the course menu. The chat model writes a storyboard, and no media worker
is needed for that.

- **Planning needs the [Private AI Engine](../engine.md)**. It gets the request and the material before the privacy filter replaces names, so run
  it in your own network. Drawings and film clips are planned with it as well. A storyboard that is ready can be changed without it.
- A plan takes about one request to the model for every three scenes, and up to 20 more when the material is long. With
  Night-Shift on, they wait for the night. Reading the material does not wait.
- Up to 20 activities, 5 files and 5 web pages can be chosen for one video. Pictures are described by the vision model when
  you have one. Scans are read by your text recognition. The planning waits for that up to an hour.
- A web page is opened by your Moodle server, which must reach the internet for it. The other side sees the address of
  your server and nothing about the teacher or the course. Servers in your own network are always refused. The settings
  under **Site administration > General > Security > HTTP security** apply as well, so you can limit it further there.
- `local/aivideo:generate` decides who may plan videos. A storyboard and its files belong to that person and to managers.
  They are deleted with the person, and are not part of course backups.
