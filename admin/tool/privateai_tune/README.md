# Private AI tuning studio

An administration tool for Moodle. It trains a small language model with questions and answers that teachers have checked, on your own
hardware. The model learns the tone and the usual answers of an institution.

**For facts, course material is the better way.** The assistant reads it, names its sources, and a change counts at once. A trained model
names no sources and cannot forget.

## How it works

1. Teachers release examples in their course: answers they have shared with the whole course, or new ones. Texts with a name of the
   course, an email address, or a phone or ID number are refused. This check does not find everything, so teachers confirm that they have
   read each text.
2. An administrator chooses courses and a model to start from and orders a training.
3. The [Private AI Engine](https://github.com/nexterday/moodle-privateai/blob/main/docs/admin/engine.md) trains the model. A tenth of
   the examples is held back to find out whether it learned more than the wording.
4. The administrator puts the finished model on the AI server with a command the page shows, compares it with the present one, and decides.

Nothing is switched automatically. Learners keep the present model until an administrator changes it.

## Not tested

**The training itself has not been run with a real model by this project yet.** The tests use a stand-in for it. Expect to need patience
and somebody who knows PyTorch.

## Requirements

Moodle 4.5 to 5.3, the plugin `local_privateai` of the same release, and a Private AI Engine with PyTorch, Transformers and PEFT, a folder
with models in the safetensors format, and a suitable graphics card.

## Installation

Copy the folder to `admin/tool/privateai_tune` (Moodle 5.1 and later: `public/admin/tool/privateai_tune`) and open the administration page.

## Capabilities

| Capability | Default | Allows |
| --- | --- | --- |
| `tool/privateai_tune:manage` | Administrators only | Order and delete trainings |
| `tool/privateai_tune:approve` | Teachers with editing rights, managers | Release examples of a course |

## Privacy

The plugin stores the examples and who released them. The engine deletes the examples when a training ends. **The model itself keeps what it
learned.** An example that is taken back stays in models trained before. Examples are not part of course backups.

## License

GNU GPL v3 or later. Use at your own risk.
