<!--
This file is part of Moodle - https://moodle.org/
@package    local_aivideo
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Private AI audio and video (`local_aivideo`)

Part of the [Private AI suite](https://github.com/nexterday/moodle-privateai/blob/main/README.md). Makes recordings and videos part of a course, on your own servers.

It writes transcripts and captions for the recordings of a course, and the
assistant answers from them. It also reads Pages and Books aloud, makes videos from course material, and lets
learners practise speaking a language.

- Requires Moodle 5.0 to 5.3 and `local_privateai`. Working with recordings also needs a media worker, see
  [Audio and video](https://github.com/nexterday/moodle-privateai/blob/main/docs/admin/media/README.md).
- **Videos, chapters and speaking practice need the [Private AI Engine](https://github.com/nexterday/privateai-engine)**, a separate program
  for your own server that an administrator connects. It is not part of this plugin and has its own licence, the PolyForm Noncommercial
  License 1.0.0. It gets the material, the transcript or what learners say before names are replaced, so run it in your own network. Transcripts,
  captions and audio versions work without it.
- There is nothing else to set up. Addresses, models, limits, Night-Shift and the safety controls are those of the hub.
- **Recordings and captions** in the course menu lists the audio and video files of a course. Teachers tick
  recordings and start. Captions then appear in the video player, and a link below it leads to the transcript.
- **Online classes:** recordings of BigBlueButton activities are in the same list. Who may watch one may read its
  transcript. A switch below the list has new classes of the course transcribed by themselves.
- **Chapters and questions** on the page of a transcript divides it into chapters. Each can end with a question: the player
  stops there and learners get feedback on their answer. Questions stay hidden until a teacher shows them. They need
  the plugin `filter_privateai` to give feedback.
- Unless that switch is on, nothing is transcribed by itself. Work of learners is never listed. AI makes mistakes, so teachers should look at
  the captions. They can delete a transcript they started and create a new one.
- The assistant answers from what is said and cites the time, for example *Lecture 3, 18:45*. The link opens the recording
  there. In the transcript, a click on a time plays from that sentence.
- Only people who may open the activity get answers from it. Recordings in hidden or restricted course sections, hidden
  book chapters and lesson pages are never used. *Use as knowledge for the assistant* in the AI settings of an activity
  keeps its recordings out.
- **Listen to Pages and Books:** teachers create an audio version of a Page, a chapter or a whole Book, and learners find the
  player above the text. When the text changes, the old version is not played any more. This needs a media worker with a
  model for reading aloud.
- **Make a video** in the course menu asks for the topic, the material and the style, and AI writes a storyboard. Teachers
  check every scene next to a preview, and sort, change, add and remove scenes. This needs the engine and no media worker.
- **The finished video** follows from the storyboard with one click: slides, drawings and pictures, read aloud and with
  captions. This needs a voice and a video worker, see [Making videos](https://github.com/nexterday/moodle-privateai/blob/main/docs/admin/media/making-videos.md). Teachers can go back to the
  storyboard and make it again. The plugin `tiny_aivideo` inserts the video into a text.
- **Film clips:** with ComfyUI connected, scenes can also show short silent clips, marked as made by AI.
- **Speaking practice** in the course menu: teachers choose a language, a level from A1 to C2 and who learners talk to. Learners
  speak or type, an AI partner answers in its role, and at the end they read what to say better. Nobody else can read a
  conversation. Speaking needs a worker for transcripts, listening a voice; typing works without both.
- **Backups, imports and copies** of activities keep transcripts, captions, chapters, questions and audio versions. Transcripts
  of online classes need a backup with user data. Storyboards and their videos are not included, but copies in texts are. Speaking
  exercises are part of course backups, conversations never are.
- **Audio and video jobs** (`/local/aivideo/index.php?courseid=...`) lists the jobs of a course. Teachers cancel or
  restart their own, managers those of everybody.

## Web services

| Function | Purpose |
|---|---|
| `local_aivideo_create_job` | Start the transcript of a file |
| `local_aivideo_get_job_status` | How far a job is |
| `local_aivideo_get_captions` | Captions for the players on a page, also for the Moodle app |
| `local_aivideo_save_storyboard` | Store the changes to the storyboard of a video |
| `local_aivideo_send_turn` | Say something in a speaking exercise and get the answer |
| `local_aivideo_speak_turn` | Have an answer read aloud |
| `local_aivideo_finish_dialogue` | End a conversation and get feedback |

## Permissions

| Permission | Allows | Given to |
|---|---|---|
| `local/aivideo:transcribe` | Have recordings transcribed and captioned | Teachers, managers |
| `local/aivideo:generate` | Create audio versions of texts, plan and make videos, write speaking exercises | Teachers, managers |
| `local/aivideo:voicelab` | Practise speaking a language | Students, teachers, managers |
| `local/aivideo:manage` | See, cancel and restart all jobs | Managers |

## How jobs run

Each job is a series of short steps in ad hoc tasks. A step that fails is tried three times. When a server restarts in the
middle, another one takes over within a quarter of an hour of the claim running out. Results go when their activity
or course is deleted. When a person is deleted, finished transcripts and videos stay with the course without the name.
Failed and cancelled jobs are removed after 90 days, conversations after 180 days without use.

Author: [Nexterday](https://github.com/Nexterday). License: GNU GPL v3 or later. Use at your own risk.
