<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Draft feedback for assignments

You get a suggestion for each criterion of your rubric or marking guide, next to the work of the learner. **You read the work, you decide, and learners see only what you save.**

> [!WARNING]
> **Suggested points are often wrong.** In a small test with 30 criteria, a mid-sized model suggested the right points for 21, and a small one for 18. Both gave 0 points to a calculation that was fully correct. Never take over a suggestion without reading the work.

## Switch it on

1. Open the settings of the assignment and tick **Feedback drafted by Private AI** under **Feedback types**.
2. Write **Notes for drafted feedback**: what a good answer contains, typical mistakes, the tone you like. Learners do not see them, but a draft can repeat them.
3. Tick **Ask learners how they used AI** if you want them to list where AI helped. The list is what they say themselves, not a check.

## Grade with drafts

1. Open the work of a learner and choose **Draft feedback**.
2. Read the work first, then each suggestion. It shows the words of the work it refers to.
3. **Use this draft** puts text and points into the usual form. Change what you like.
4. Save as always.

For a whole class, select the submissions and choose **Draft feedback**, or open **Feedback drafts**. This runs in the background and can wait for the night. You get a message.

## Turn your notes into feedback

You have read the work and know what you want to say? Then write only a few words.

1. Type them under **Your notes** in the grading panel, for example "good method, wrong unit, no source for claim 2".
2. With a rubric or marking guide, choose what the notes are about.
3. Choose **Write sentences**. Each sentence appears below its note.
4. **Compare every sentence with your note.** Change it, or empty it to leave it out.
5. **Put into the form** adds the text to the usual feedback. Save as always.

AI does not read the work here and gives no points, so it also works for a talk or a test on paper. Notes and sentences are not stored. Names are not needed: leave them out.

> [!WARNING]
> **AI can twist your words.** In a trial with 121 notes in three languages, a mid-sized model got 6 sentences wrong. It turned "calories add up" into "not added up correctly". Five of the six were marked for a closer look, one was not. A large model got 1 wrong, and a small one about 38. Ask your administrator which model you have.

## No rubric yet?

An assignment without one offers a rubric or marking guide drafted from its description. It opens in the usual editor. Check every line before you save it.

## Hints before handing in

Learners can have AI look at their draft and get up to three hints for each criterion. They see no points and no level, and passages to copy are taken out where they can be recognised.

1. The assignment needs a rubric or marking guide that is ready for use.
2. In the settings, under **Feedback types**, set **Hints before handing in** to **Yes**.
3. Choose **Hints: number of tries** and **Hints: until**. An extension for one learner counts.
4. With **Hints: teachers can read them** you see the hints when you grade. Learners are told before they ask. Without it you see only how often hints were used. Learners can mark what they want to change and get a short list. You do not see these marks.

> [!WARNING]
> **Many hints are not needed, and some are wrong.** In a test with six made-up drafts, a mid-sized model found all 8 gaps we had planted, but also gave a hint on 5 of 10 criteria that were already fulfilled. A small model found 7 gaps and gave 8 needless hints. Say in class that good hints do not mean a good grade.

Your notes for drafted feedback and the texts for markers are never used for hints. The other texts of the rubric or marking guide are, so hints can show what it asks for, even if you hide it before grading.

## "Why is my total 64?"

Open **Explain a grade** in the course menu and choose a learner. You see each part of the course total, how much it counts and what it adds, as Moodle calculated it. No AI takes part.

![The parts of a course total and notes about the gradebook](../screenshots/explain-grade.png)

- Learners find the same for themselves on their desk. The page says when they do not, because you hide a grade or the weights.
- **Settings worth a look** point at weights that do not add up to 100, activities that do not count and hidden grades. They are hints, not errors.
- There is no explanation when the parts do not give the total of Moodle, for example after you changed the total by hand or with a formula of your own.
- With separate groups you see only learners of your groups. The same goes for feedback drafts.

## Good to know

- Up to about 5,000 words of a submission are read. Pictures and formulas are not judged. The page says when a part was left out.
- The name of the learner is not sent to the model, but a name inside the text is part of the work.
- Drafts are deleted after 180 days. Feedback you saved stays.
- **Tell your learners** that feedback is drafted with AI and checked by you. Some institutions require it.
