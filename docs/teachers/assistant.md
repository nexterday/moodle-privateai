<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Set up the course assistant

The assistant answers questions of your learners from the material of your course. Everybody gets answers only from what they may see themselves.

Open **AI settings** in the course menu. Settings left on *Inherit* follow your site. You can change most of them for a single activity too, under **Private AI** in its settings.

## The settings that matter most

| Setting | What to choose |
| :--- | :--- |
| **AI assistant** | On when your material is ready for questions |
| **Stick to course material** | *Only course material* refuses what the course does not cover. *Prefer course material* also uses general knowledge and says so |
| **Teaching style** | *Explain* gives explanations, *Guide with questions* gives hints |
| **Academic integrity** | *Hints only* does not write graded work. *Strict* also refuses to complete exercises |
| **Topics to avoid** | One topic per line, for example a case study you are grading |
| **Instructions for the assistant** | Plain words, for example "Use examples from nursing practice" |
| **Questions per learner per day** | Counts study tools too. 0 means no limit in your course |
| **Available from** and **Available until** | For example closed before the final exam |

A model does not always follow these rules, so try some typical questions yourself. While a learner takes a quiz, the assistant is paused for them.

## Keep solutions out

Set **Use as knowledge for the assistant** to *No* in the settings of every activity with answer keys, solutions or drafts. Otherwise people who may open it can get answers from it.

SCORM packages and external tools cannot be read. Add a script or a handout under **Script or transcript of this activity**, see [Plan a course](course-builder.md#companion-files).

## See what learners ask

**AI insights** in the course menu shows how much the assistant is used and which questions your material did not answer. That often points at a topic worth adding. Names are never shown, and details appear only when at least three learners used the assistant. In a small group you may still recognise somebody, so use this with care. In a course with separate groups you see figures of your own groups, unless you may see all groups.

## Answer a question once

Learners can send you a question when the assistant could not help. You find them under **Questions to the teacher** in the course menu, with the name of the learner. You get a message for the first one, and another only after you have worked through the list.

1. Choose **Answer**. Questions that look alike are shown together. **Read each one:** "Where do we meet?" and "Do I have to come?" look alike and need different answers. Take the tick away from a question that does not fit.
2. Write your answer and choose **Who can see it**: only the learners who asked, everybody in the course, or one group.
3. When you share it, check the text of the question too. **Remove everything that says something about a single person.** Private AI stops you when the text contains the name of a learner who asked, but it cannot notice an illness or a mark.
4. For a deadline, set **Use it until**, so that the assistant does not repeat it next year.

The assistant then uses a shared answer for similar questions, also when they are worded differently, and names it as *Answered by your teacher*. It can still get a detail wrong, like any answer. **Edit** or **Withdraw** it at any time. Your change counts after the next background run, usually within minutes, and a withdrawn answer is gone at once. A learner may still have an old reply in their chat.

In a course with separate groups you see the questions of your own groups, unless you may see all groups. To switch this off, set **Questions to the teacher** to *Off* in **AI settings**.

![Open questions, two of them put together](../screenshots/ask-teacher.png)

## Improve a weak answer

Open **Improve answers** in the course menu, or from **AI insights**. The page lists questions that got a weak answer: a learner reported it, your material did not cover it, or it did badly in the last model test. You can also write a question yourself.

1. Choose **Look into it**, or write a question and choose **Ask the assistant**. You see the answer of today, how much of it your sources support, and what the assistant found.
2. If your site has the Private AI Engine, you also read whether your material seems to lack the answer or the assistant overlooked it. **That is a guess of the model and sometimes wrong.** Look at the listed sentences yourself.
3. Choose a change: **Write the answer yourself** or **Change the instructions for the assistant**. Administrators can also try another model. **Try it** shows the new answer next to the old one.
4. New instructions count for every question in the course. If you have written test questions, choose **Try it on the test questions** first. It asks up to ten of them before and after the change and marks the ones that got worse.
5. Choose **Use this change**. Until then, nothing changes for learners. An answer of yours counts after the next background run, usually within minutes, and new instructions count at once.

**Read both answers.** The figures compare words with your sources. They cannot tell whether an answer is true, and the same question can get another answer next time.

Everybody in the course can read an answer you write here, together with the question. Take out everything that says something about a single person.

All changes are listed at the bottom, and **Undo** takes one back. This is not possible when somebody has changed the same thing again. The list is deleted after some time, the changes stay. You then find your answers under **Questions to the teacher** and the instructions in **AI settings**.

Questions of learners appear without names, and only when at least three learners used the assistant. You do not see the answer they got. The assistant answers again, from material that everybody in the course can read.

![A weak answer: the text is right, but the number points to the wrong source](../screenshots/improve-answers.png)

## Help to choose a good model

Under **Test questions for AI** you write five to ten questions that your course clearly answers. Your administrator uses them to compare models. Learners never see them.

## Research papers

If your site is connected to a research library, open **Research papers** in the course menu and approve the papers that may answer in your course.

**A message about a new AI model?** Your administrator tries another model in your course. Read some answers, and tell them if they got better or worse. You get another message when the trial ends.
