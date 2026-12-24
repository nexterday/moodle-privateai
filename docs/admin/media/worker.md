<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Connect a media worker

A media worker turns speech into text, text into speech, or both. It is optional, and only plugins that work with audio
and video use it. Any server with the OpenAI audio API works. Private AI uses these addresses below the one you enter:

| Request | Used for |
|---|---|
| `GET /models` | Health check: is the worker there, and does it have the model? |
| `POST /audio/transcriptions` | One recording, with `model`, `response_format=verbose_json` and, if set, `language` |
| `POST /audio/speech` | One piece of a text, with `model`, `voice`, `input` and `response_format=mp3` |

**Example with [Speaches](https://github.com/speaches-ai/speaches)** (Whisper) in a container next to the AI server,
without a graphics card:

```bash
docker run --detach --name speaches --publish 8000:8000 \
  --volume hf-hub-cache:/home/ubuntu/.cache/huggingface/hub ghcr.io/speaches-ai/speaches:latest-cpu
SPEACHES_BASE_URL=http://localhost:8000 uvx speaches-cli model download Systran/faster-whisper-small
```

1. Open **Connections > Media workers** and choose **Add media worker**.
2. Enter the address, here `http://10.0.0.5:8000/v1`, and the model for transcripts, here
   `Systran/faster-whisper-small`.
3. Save. Private AI asks the worker whether it is ready and says what to change if not. No recording and no text is sent.

If Moodle blocks the address, the message names the host and the port to change under **HTTP security**
(see [Let Moodle reach the server](../server/connection.md)). The setup assistant only opens the address of the AI server.

- The first enabled worker with a model for the task is used. To replace one, add the new one and disable the old one.
- **Minutes per file** (60 by default) ends requests that take too long. Without a graphics card a long lecture
  can take about as long as it lasts.
- Web servers in front of the worker must accept large uploads.
- The worker gets the recording without its file name. Recordings can contain voices and faces, so use a
  worker outside your network only with an agreement that covers them.
