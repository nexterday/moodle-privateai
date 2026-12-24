<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Supporting workflow recipes

With `tool_privateai_workflows`, teachers find **Workflow recipes** in the menu of a course. A recipe prepares replies to unanswered questions,
study sheets after a weak quiz, or a check of a copied course. Teachers decide about everything learners see.

- **It needs a model and the [Private AI Engine](../engine.md)** with the tasks `draft_reply` and `write_sheet`. After an update of the engine, check it once
  under **Connections**, so that Private AI sees its new tasks. The check of copied courses needs only `tool_privateai_checkup`.
- **Use a model with 7 billion parameters or more.** In our try the smaller `qwen2.5:3b` misjudged 2 of 8 questions and once invented that a report is
  cancelled.
- **Study sheets look at the grades of learners.** A person decides about every sheet, and nobody is graded or left out by it. Still, check
  with your data protection officer whether you may use grades like this, and tell learners about it. Under
  **Site administration > Plugins > Admin tools > Workflow recipes** you can take this recipe away in **Allowed recipes**.
- **Pause all recipes** on the same page stops the work on the whole site at once. Drafts that are ready stay.
- Moodle looks for work every 15 minutes with the scheduled task **Look for work for the workflow recipes**. One draft is one or two requests to
  the model in the background. Teachers choose how many drafts a day a recipe makes, at most 50.
- A recipe sees no more than the person who switched it on. When that person leaves the course or loses the right, the recipe is switched off
  and the page says so.
- When the AI server is off, drafts wait. After five failed tries a draft counts as failed, and the teacher can write the text without AI.
- A reply is posted with the rights of the teacher who checked it. Forum settings, such as who may reply, still count.
- `tool/privateai_workflows:manage` decides who may use recipes. Each request to the model is in X-ray, and Moodle's log shows who switched a recipe
  on or off and who posted, sent or threw away a draft.
- Drafts and study sheets are deleted after **Keep for days**, by default 180. Posted replies stay in the forum. Recipes and drafts are not part of
  course backups and are deleted with the course.
