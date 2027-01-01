<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Private AI Engine

The engine is a separate program that prepares questions for the AI model and checks the answers. **It is optional,** but these
features do not work without it: feedback drafts, feedback from notes and hints for [assignments](teacher-tools/grading.md), writing and checking [exam questions](teacher-tools/questions.md), simulations
and [practice logbooks](teacher-tools/simulations.md), [videos](teacher-tools/videos.md), chapters of [recordings](teacher-tools/recordings.md), [speaking practice](teacher-tools/speaking.md), [course translation](teacher-tools/translations.md), plans of the
[course builder](teacher-tools/course-builder.md) and new concept maps. Most of them say so where people would use
them, and administrators get a link to the page where an engine is connected. The buttons for concept maps are
hidden instead. Maps that are already in a text are drawn without an engine. [Questions to the teacher](../teachers/assistant.md#answer-a-question-once) work without it too, but similar ones are
then not shown together. [Improve answers](../teachers/assistant.md#improve-a-weak-answer) works without it, but does not say why an answer was weak. The [course check-up](teacher-tools/check-up.md) needs it only for hints at rules that contradict each other.
The [tuning studio](operate/tuning-studio.md) trains models with it.
[Workflow recipes](teacher-tools/recipes.md) need it for replies and study sheets, not for the check of copied courses.

```bash
docker build --tag privateai-engine --build-arg VIDEO=no .
docker run --detach --name privateai-engine --restart unless-stopped \
  --publish 10.0.0.5:8090:8090 --env ENGINE_KEY=choose-a-long-key privateai-engine
```

Leave out `--build-arg VIDEO=no` if you want videos. The engine also runs without Docker, with Python 3.9 or later and nothing else. Its
README has all settings.

1. Open **Connections > Private AI Engine** and choose **Connect an engine**. The page shows these steps with a fresh key.
2. Enter the address, here `http://10.0.0.5:8090`, and the key.
3. Save. Private AI asks the engine whether it is ready. If Moodle's HTTP security blocks the address, the message says what to change.
4. Choose **Try with the AI model** to have the engine and your model work together on a made-up text.

![Setup help with a fresh key](../screenshots/engine-setup.png)

![A connected engine after a try with a local model](../screenshots/engine-connection.png)

**Who sees what**

- The engine never calls a model. It gives its question to Moodle, and Moodle asks the model with the privacy filter, the safety controls, the
  limits and X-ray as always.
- **The engine gets material, syllabi, the work of learners questions from forums, and what learners say in simulations and speaking practice before the privacy filter replaces names.** It gets no
  names of accounts, but a name inside a text is part of the text. So run it in your own network. It stores no texts, except the examples
  of a [training](operate/tuning-studio.md) until it ends, and writes no texts to its log.
- Moodle refuses an engine outside your network until an administrator confirms the risk, and always asks for https there. Mission Control
  goes on showing a warning. The confirmation is asked for again with every change of the connection.
- Images stay in Moodle. The engine only says which of them the model should look at, by number.
- **The privacy filter cannot remove names from images.** This is true for every feature that shows images to a model. Keep names off
  scanned pages or cover them, above all when the image model runs outside your network.

![Warning before an engine outside the network can be saved](../screenshots/engine-outside.png)

X-ray shows each step of a task, with the engine before and after the model:

![Stages of a task of the engine](../screenshots/engine-x-ray.png)
