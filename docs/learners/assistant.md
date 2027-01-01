<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Ask the course assistant

The assistant answers questions about your course from the material in it. It uses only material that you may see yourself.

## Ask a question

1. Open your course and choose the button **Open the AI assistant**, or **AI assistant** in the course menu.
2. Write your question and choose **Send**.
3. Choose a number such as **[1]** in the answer. You read the passage it relies on, word for word, and can open the activity from there.

The first words can take a while, above all when many people ask at the same time. After a few seconds you read that it takes longer, and you can choose **Stop**.

Your teacher can give the assistant another name, so the page may show that name instead of *Course assistant*.

If your site offers the assistant on the Dashboard, you can ask about all your courses at once.

![An answer with numbers that open their passage](../screenshots/source.png)

![The passage behind a number, word for word](../screenshots/passage.png)

The passage has no pictures and no layout, because the assistant sees only text. You read that a passage has changed when somebody edited the page after the answer. A passage you cannot see any more is not shown. Answers from before the update open the activity instead.

## Get better answers

- **Ask one thing at a time,** and use the words of your course: "Why does the sample mean vary?" works better than "Explain week 3".
- **Say what you already know.** "I understand the mean, but not the standard error" gets you further.
- **Ask again** when an answer is too short or too difficult: "Give me an example" or "Say it more simply".

## Hints instead of answers

Switch on **Guide me, do not tell me the answer**. The assistant then asks questions back and gives hints, so that you find the answer yourself. That takes longer, and you learn more from it. Sometimes it gives the answer away all the same.

## Your desk

On the page that covers all your courses, your desk stands above the question box. If your dashboard has the block **Private AI**, it links to your desk. In the side panel, open **Your desk**. Everything on it comes from Moodle, not from the AI, and it also works while the AI server is down.

![The desk with the next deadline, the week, what is new and an explained course total](../screenshots/desk.png)

- **Next** and **This week** show what is due in all your courses, with your extensions, and whether you have handed it in. **What it asks for** lists word limit, file types, attempts and the last day. **Ask about this** sends a question to the assistant.
- **Late, but still open** shows work you can still hand in.
- **New since your last visit** lists new and changed material, announcements, and grades that came back. It names no points.
- **How your course totals come about** shows each part of your total, how much it counts and what it adds.
- **Change this view** leaves only the next deadline and the question box, or hides what is new.

The desk can be up to three minutes old. It knows only dates that are set in Moodle. A date that stands in a text or was told in class is missing.

There is no explanation of a total when your teacher hides a grade or the weights, or when the course calculates in an unusual way. The grade report shows what you may see.

## Deadlines, places and grades

You can also ask: "What is due next?", "How many words may the report have?", "Did I miss anything?", "Who teaches this course?", "Why is my total 64?". The AI reads the answer from Moodle, but it can leave something out or put it wrongly. Compare it with your desk or the activity before you rely on it.

## Exact calculations

Ask what late work costs you, which grade you still need, how long it is until a date, or for a sum. Moodle calculates these, not the AI, and shows the result in a box above the answer. The box also holds the figures and the rule it used.

![The points lost for late work, calculated by Moodle](../screenshots/calculation.png)

- **Compare the box with your question.** The sum is right, but the AI picks the figures and the rule. It can pick the wrong ones.
- **When the box and the text say different things, trust the box.**
- **No box** means that the AI wrote the figures itself. Calculate again.
- Moodle gives no result when a number is not in your question or the course material, when more than one rule fits, or when the rule is too complicated.
- The grade you need is only calculated in courses with simple weights and one open task. Hidden grades are never used.

Sums are not offered while the assistant only gives hints.

## Check the answer

- **"This answer names no source"** means that the text holds no number. It can come from the general knowledge of the AI instead of your course. Be extra careful with it.
- **Open the passage** when the answer matters. The assistant can misread a text or name the wrong one. **Also found** lists other passages it received but did not name.
- It is not your teacher. What counts for your course is what your teacher says.

## Report a wrong answer

Choose **This is wrong** below an answer. You read what happens before you confirm with **Report it**. Your teachers can then read your question in a list, without your name and only when at least three people used the assistant. They do not see the answer or the rest of your conversation. In a small group somebody may still guess who asked.

Nobody replies to a report. If you need an answer, ask your teacher.

The button is missing when your teacher or your site has switched off the insights for teachers.

## Ask your teacher

When an answer did not help, choose **Ask your teacher** below it. You see your question once more and can change it. It is sent only when you choose **Send to your teacher**.

Your teachers see your name and this text, so leave out anything they should not know. You get a message when there is an answer. All your questions are under **Questions to the teacher** in the course menu, together with answers your teacher shared with everybody.

The button is missing when your teacher or your site has switched it off.

## When it does not answer

| What you see | What it means |
| :--- | :--- |
| No button | AI is switched off here, or this page has none, for example while you take a quiz |
| The assistant is paused | You have an open quiz attempt. Hand it in first |
| A message that AI is resting | Your institution has paused it, for example during exams |
| You reached the daily number of questions | Your teacher set a limit. Study tools count too. Try again tomorrow |
| You are signed out | Your session has ended. Your question is still in the field: copy it, reload the page and sign in |
| The answer stops in the middle and is marked as incomplete | The connection broke. Ask again |
| The assistant is not available right now | Something is wrong with the AI server. Try again later, and tell your teacher when it stays that way |
| It refuses a topic or an assignment | Your teacher wants you to solve this yourself, or to ask in person |
