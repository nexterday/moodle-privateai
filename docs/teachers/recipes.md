<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Let recipes prepare work for you

A recipe watches your course and prepares something when it is needed. **Nothing reaches a learner before you have read it.**

| Recipe | When | What you get |
| :--- | :--- | :--- |
| **Reply to unanswered questions** | Nobody has replied to a topic of a learner in a forum for the hours you choose | A draft of a reply. You post it under your name |
| **Study sheet after a weak quiz** | The grade of a learner in a quiz is below the percentage you choose | A draft of a study sheet about the questions that went wrong. You send it to the learner |
| **Check copied courses** | Somebody makes a new course from this one | A [course check-up](check-up.md) of the copy. Its teachers get a message. This works without AI |

## Switch a recipe on

1. Open your course and choose **More > Workflow recipes**.
2. Choose **Set up** and fill in the blanks.
3. Choose **Preview**. You see what the recipe would have found in the last seven days. Nothing is prepared or sent.
4. Choose **Save and switch on**. The recipe looks only at what happens from now on. Older questions and grades stay as they are.

**At most a day** limits how many drafts there are within 24 hours. The rest waits until the next day. You get at most three messages a day from a recipe, however many drafts wait.

## Check a draft

Open **Workflow recipes** and choose **Check** next to a draft. You see the question, the draft and the sentences it is based on.

![A study sheet with the sentences behind it](../screenshots/study-sheet.png)

> [!WARNING]
> **Read every draft before you post or send it.** AI often copies a rule correctly and then says the wrong thing about what follows from it. In one of our tries the material said "10 percent less for each day, not accepted after five days". The draft said that handing in two days late is not possible.

- **These figures are not in the material:** the draft has a number that you should check first.
- **This looks like an exercise:** the draft may give the solution away.
- **There is no draft:** the material does not seem to answer the question. You can write a reply yourself.

Change the text as you like. Then choose **Post the reply** or **Send to the learner**, or **Throw away**. A sentence says that AI drafted the text and a teacher checked it. You can leave it out, but we recommend that learners know.

## Before you use study sheets

- A low grade can have many reasons, and AI knows none of them. Decide for each learner whether a sheet helps.
- A sheet tells learners that you know their result. Private AI sends it only once they may see the grade, by the review options of the quiz and in the gradebook. Wait until everybody has finished the quiz too, because a sheet can hint at its questions.
- The model gets the questions that went wrong, not the answers of the learner. Up to ten questions of the last attempt are used, also those without an answer.
- Each learner gets one sheet for a quiz, also after more attempts.

## Good to know

- Drafts use only material that everybody in the course can read. The grades of a learner and posts in forums are left out.
- Topics in the standard forum, the blog-like forum and the forum with one topic for each person count. Q&A forums, announcements and single discussions do not.
- With separate groups you see only drafts about learners in your groups and topics you can open.
- Nothing is sent to somebody who has left the course or cannot open the activity any more. The page tells you why.
- If you leave the course, your recipes are switched off. Another teacher can switch them on again.
- Is something missing or off? Ask your administrator, who can pause recipes for the whole site.
