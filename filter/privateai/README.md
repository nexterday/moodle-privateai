<!--
This file is part of Moodle - https://moodle.org/
@package    filter_privateai
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Private AI checkpoints (`filter_privateai`)

Part of the [Private AI suite](https://github.com/nexterday/moodle-privateai/blob/main/README.md). Turns a short code in any course text into an inline
self-check that answers from the course material.

```
[privateai prompt="Explain in your own words why the sample mean varies." mode="checkpoint" label="Check your understanding"]
```

- `prompt`: the question the student answers. Leave it out for an open question box.
- `mode`: `checkpoint` (feedback on the student's answer, the default with a prompt), `tutor`, or
  `socratic` (the default without a prompt).
- `label`: the button text.

Two more codes put study tools into a text:

```
[privateai mode="flashcards" prompt="Water cycle"]
[privateai mode="map" label="Water cycle" map="Sun > warms > Water; Water > becomes > Vapour"]
```

- `flashcards` makes cards from the course material when a learner asks for them. `prompt` is the topic.
- `map` draws the concept map you write: idea, connection, idea, separated by `>`, and `;` between two links. Without
  `map` learners get one made from the course material. A map you wrote is shown to everybody who can read the text.

The widget is shown only to logged-in users with `local/privateai:use` in courses where the teacher
has not switched checkpoints off. For everyone else the short code is removed, so no raw text shows.

- Requires Moodle 4.5 to 5.3 and `local_privateai`.
- Enable it on **Site administration > Plugins > Filters > Manage filters**.

Author: [Nexterday](https://github.com/Nexterday). License: GNU GPL v3 or later. Use at your own risk.
