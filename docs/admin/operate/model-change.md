<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Change the model safely

A new model can make answers worse, and usually nobody notices until people complain. This page takes you through the change in four steps, with a way back.

Open **Site administration > Plugins > Local plugins > Private AI > Change the model safely**.

| Step | What happens | Who notices |
| :--- | :--- | :--- |
| **1. Choose** | You pick a model that is already on one of your AI servers | Nobody |
| **2. Compare** | Both models answer the [test questions](model-tests.md) of a course | Nobody |
| **3. Try** | The new model answers in the courses you choose | Learners and teachers there. Teachers get a message at the start and at the end |
| **4. Switch** | The new model answers everywhere | Everybody |

![Two models compared, with the answers that differ most](../../screenshots/model-change.png)

**Read the answers.** The page shows the five that differ most, next to each other. The scores compare words, so a good answer without a citation scores low.
With fewer than 20 test questions the page says that chance can decide the result. You can skip steps 2 and 3, but the page warns you.

## Go back

After the switch, **Go back to the old model** brings the old model back at once, everywhere. The search index is not touched. When you are content, choose
**Keep the new model and finish**.

Until then, both models stay on their servers and the Model Manager does not remove them. They need space on the disk, and memory while both are in use. On a
small server that slows answers down.

## Good to know

- **Search models are not part of this.** Changing them means building the index again. Do that in the Model Manager.
- **Questions outside a course**, for example on the dashboard, keep the old model during step 3. So do plugins that you gave an AI server of their own.
- **A server outside your network** needs a tick in steps 3 and 4, because questions of learners and course material are sent there.
- **Same name, other model.** An AI server can get a new version of a model under the same name. Private AI looks once a day and tells you on this page and in
  the list of checks. Results of the older version are no longer compared. Only Ollama tells its version. A service on the internet can change a model
  without anybody noticing.
- If somebody chooses another model in the Model Manager or the settings meanwhile, the change ends and there is no way back to offer.
