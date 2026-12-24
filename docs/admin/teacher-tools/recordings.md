<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Supporting recordings

With `local_aivideo` (Moodle 5.0 and later) teachers open **Recordings and captions** in the course menu, tick
recordings and start. Nothing is transcribed by itself.

- Each recording is one request to the worker, sent by cron. While it runs, it takes up one ad hoc task runner, so
  allow at least two (`task_adhoc_concurrency_limit`).
- With Night-Shift on, the listening waits for the night. Checking the file and writing the captions do not.
- The transcript belongs to the activity: who may open the activity may read it. It goes when the activity goes.
- A recording that is replaced loses its captions, because they would no longer fit. Start a new transcript for it.
- Captions appear in Moodle's own video player. Audio files get a link to the transcript.
- The assistant answers from transcripts and cites the time. They are part of the search index: a lecture of one hour adds
  roughly 100 passages. Look for `local_aivideo_transcript` in the index overview on Mission Control.
- To keep transcripts out of answers, switch `local_aivideo` off under **Connected plugins**, which also stops new
  transcripts, or switch off *Use as knowledge for the assistant* in the AI settings of one activity.

## Online classes in BigBlueButton

Recordings of BigBlueButton activities are in the same list. Moodle fetches the sound from the BigBlueButton server, sends
it to the media worker and deletes its copy when the job ends.

- Moodle must reach the host that plays the recordings. If it has a private address, change **HTTP security** as in
  [Let Moodle reach the server](../server/connection.md).
- The server must publish one of the formats podcast, presentation or video. Podcast is the smallest. Each is tried in
  this order.
- Protected recordings cannot be fetched, and recordings imported from another activity are not listed. Transcribe the
  original instead.
- Teachers can switch on transcripts for new recordings of their course. Cron looks for them every half hour. Tell
  participants that what they say is written down.
- Who may watch the recording may read the transcript. In hidden sections and chapters that is only the teacher, and in a
  lesson only learners who have the page with the recording open. When a recording is deleted, learners lose the transcript too. A recording without a group in an activity with separate groups is
  for people who see all groups.

## Chapters and questions

Chapters are written by the chat model, not by the media worker, and need the [Private AI Engine](../engine.md), which gets the transcript. The transcript is sent in parts of about 8,000
characters, so an hour of speech takes several requests. With Night-Shift on, they wait for the night. Learners see
the chapters at once, and the questions when a teacher shows them.
