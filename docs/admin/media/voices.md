<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Voices

To have texts read aloud, fill in **Model for reading aloud** and **Voices**, in the same worker or in one of its own. With
Speaches, download a model first:

```bash
SPEACHES_BASE_URL=http://localhost:8000 uvx speaches-cli model download speaches-ai/Kokoro-82M-v1.0-ONNX
```

The first line under **Voices** is the usual voice. Add a line for each language that needs another one, and the model
after `|` if the voice belongs to a different one:

```text
af_heart
fr = ff_siwis
de = thorsten | speaches-ai/piper-de_DE-thorsten-medium
```

- A language without its own line is read by the usual voice, which can sound wrong. Listen to one Page in each language
  you teach in.
- The worker must answer with MP3. The check after saving looks for the models, but it does not try the voices.
