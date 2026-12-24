<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Train a model with checked examples

The plugin `tool_privateai_tune` trains a small model on your own hardware, with questions and answers teachers have released. The model
learns the tone and the usual answers of your institution.

**Try course material first.** The assistant reads it, names its sources, and a change counts at once. A trained model names no sources,
can still be wrong, and cannot forget.

**Not tested with a real model.** The way from the example to the finished model runs in automatic tests with a stand-in. The training
itself has not been done by this project yet. You need patience and somebody who knows PyTorch.

## What you need

- The [Private AI Engine](../engine.md) without Docker or in an image of your own, with the Python packages `torch`, `transformers`, `peft`
  and `safetensors`, and a graphics card with enough memory.
- A folder with models in the format of Hugging Face. Start the engine with `ENGINE_TUNE_MODELS` for this folder and `ENGINE_TUNE_OUTPUT`
  for the results. Its README has the details.
- A licence of the model that allows changed versions.
- At least 50 different questions with answers. More, and more varied ones, are better. A training takes
  at most 5000: with more, the page asks you to choose fewer courses.

After you have set up the folder, open **Connections > Private AI Engine** and check the connection again. Only then do teachers find the
page for examples in their courses.

## Train

1. Teachers [release examples](../../teachers/model-examples.md) in their courses.
2. Open **Site administration > Plugins > Admin tools > Tuning studio** and choose **Train a model**.
3. Choose the model to start from, a name and the courses, and confirm the two warnings.
4. The training starts within minutes, or in the [time window for heavy work](../server/night-shift.md). If the assistant runs on the same graphics
   card, it is slow or does not answer meanwhile.

A tenth of the examples is held back. Afterwards the page says whether the model fits these better than before. If not, do not use it.

## Put it to use

1. Run the command the page shows on the server of the engine, for example `ollama create campus-tutor -f Modelfile` in the folder of the
   model. If your AI server is another machine, copy the folder first. These are several gigabytes.
2. Choose **I have added it: look for the model**.
3. Compare it with the present model on your test questions, let a few courses try it, and only then switch. See
   [Change the model safely](model-change.md).

Nothing is switched by itself.

## Data protection

- **What a model has learned can come out again,** for everybody who uses it and in every course. Private AI refuses examples with a name of
  a person of the course, an e-mail address, or a phone or id number, and checks this again before a training. It does not find everything.
- An example taken back stays in models trained before. To remove it, train a new model and delete the old one, also on the AI server.
- The engine deletes the examples when a training ends. The finished model stays there until you delete the training.
- In the EU, whoever changes a model may get duties of a provider under the AI Act. Ask your legal office before you start.
- Examples are not part of course backups. They are deleted with their course.
