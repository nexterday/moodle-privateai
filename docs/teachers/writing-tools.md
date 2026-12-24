<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Writing tools and checkpoints

## In the editor

Select some text and open the menu **Private AI** in the editor.

| Choose | To |
| :--- | :--- |
| **Improve writing**, **Shorten**, **Simplify language** | change the wording |
| **Translate** | get the text in another language |
| **Adapt for learners** | make a step-by-step checklist, clear and literal wording, or an easier version (A2 or B1) |
| **Draw a concept map** | show how ideas are connected. Needs the filter and the Private AI Engine |
| **Draft a marking rubric** | start from the description of an assignment |
| **Write alt text for the selected image** | describe a picture you uploaded in this editor |

You see every result first, and nothing changes until you accept it. An easier version can drop a detail, so compare it with the original. Read alt text with the picture in view: a small image model can get it wrong.

## Checkpoints inside a text

If your site has the filter *Private AI checkpoints*, you can put a question into any text. Learners answer in their own words and get feedback from the course material:

```text
[privateai prompt="Explain in your own words why the sample mean varies." mode="checkpoint" label="Check your understanding"]
```

Two more codes make study tools:

```text
[privateai mode="flashcards" prompt="Water cycle"]
[privateai mode="map" label="Water cycle" map="Sun > warms > Water; Water > becomes > Vapour"]
```

- `prompt` is the question or the topic, and `label` the text on the button.
- In a concept map, write *idea > connection > idea*, with `;` between two links. Without `map`, learners get one made from your material, which needs the Private AI Engine.
- **Read every link of a map you did not write.** A link can point the wrong way, such as "salt water > needs > mussels".
- Try it as a learner before you use it in class. Without the filter, learners see the code itself.
