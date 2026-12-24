<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Making videos

To turn storyboards into videos you need a voice (see [Voices](voices.md)) and a video worker. The voice reads, the chat model chooses
what is drawn, and the video worker puts everything together. It has no model of its own and needs no graphics card. It is part of
the [Private AI Engine](https://github.com/nexterday/privateai-engine). In the folder of that program:

```bash
docker build --tag privateai-engine .
docker run --detach --name privateai-engine --restart unless-stopped --memory 2g --shm-size 512m \
  --publish 10.0.0.5:8090:8090 --env ENGINE_KEY=choose-a-long-key privateai-engine
```

The engine is not under the GPL like the plugins. It is free for education, research, public institutions and personal use. It is
not licensed for commercial use.

1. Open **Connections > Media workers**, choose **Add media worker** and the type **Video worker (part of the Private AI Engine)**.
2. Enter the address, here `http://10.0.0.5:8090`, and the key.
3. Save. Private AI asks the worker whether it is ready. The health check on Mission Control does so as well.

- The worker makes one video at a time, and others wait. It takes about 2 GB of memory while it works. Try one video on
  your server to see how long it takes there.
- Cron asks the worker how far it is and fetches the result. Moodle deletes the video from the worker afterwards. If the worker is
  restarted, Moodle hands the video in once more.
- With Night-Shift on, reading aloud, drawing and handing in wait for the night.
- The worker gets the texts, the sound and the pictures of the scenes, without the name of the teacher, the course or the files.
- A finished video is seen by the teachers of the course. With the plugin `tiny_aivideo` they insert it into a text: the editor
  copies the video and its captions there. Copies follow the access rules of the activity, are part of its backup and stay when
  the original is deleted. The original and its storyboard are not part of course backups.
- Moodle drops files that are larger than a text allows, so the editor does not offer them. Raise **Maximum uploaded
  file size** if teachers meet that limit.
- `tiny/aivideo:use` decides who gets the button, by default teachers and managers.
