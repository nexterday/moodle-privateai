<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Supporting the classroom block

`block_privateai` adds the block **Private AI classroom** for courses. Teachers add it themselves, like any other block.

- **Most of it needs no AI server:** the warm-up, difficult questions of a quiz and exit tickets also work when Private AI is switched off. Ideas, summaries of
  discussions and drafted tickets need a model and the [Private AI Engine](../engine.md) with the tasks `brief_class`, `summarize_discussion`,
  `find_themes` and `write_questions`. After an update of the engine, check it once under **Connections**.
- **What the engine and the model receive:** the text of difficult questions with their numbers, without names. Posts of a discussion, where the names of the people
  who wrote are replaced by dots. Other personal details in a post reach the engine unchanged, and the privacy filter of Private AI works between Moodle and the
  model. The same holds for answers in feedback activities, which are sent without names and in mixed order. Run the engine in your own network.
- **Feedback about teaching can be about the performance of staff.** Many places have rules or agreements with staff on that, also for automatic analysis. Clear it before you
  recommend this part. Themes need `mod/feedback:viewreports` as well.
- What a model wrote is kept for a day, so that the same question is not asked twice.
- **Exit tickets are not anonymous in the database.** A row holds who answered, so that nobody answers twice. Teachers cannot see it, and reports hide results below three
  answers. The log of Moodle also notes that somebody answered, without the answer.
- Answers and the state of the warm-up are deleted with the course, and by a course reset. They are part of the export and deletion of personal data, and not of course backups.
- `block/privateai:teach` opens the pages for teachers, `block/privateai:practise` the warm-up and tickets. In courses with separate groups teachers see
  their own groups.
