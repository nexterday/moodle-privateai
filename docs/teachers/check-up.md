<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Check your course for mistakes

Good at the start of a term, and right after you copied a course.

1. Open your course and choose **More > Course check-up**.
2. Choose **Check now**. Most results are there at once. Links to other websites and AI hints follow a few minutes later, so choose **Reload**.
3. Choose **Fix** to go to the place where you can change it. Choose **Dismiss** for what is right as it is. It comes back only when something
   about it changes.

**Nothing in your course is changed by itself.** Learners do not see this page.

![Findings of a check. The last three come from AI](../screenshots/check-up.png)

## What it finds

| Found without AI | Example |
| :--- | :--- |
| Dates that cannot be right | An assignment from last year, a quiz that closes before it opens |
| Dead links | A web page that no longer exists |
| Links to deleted activities, or into another course | Left over after a copy |
| Missing pictures and files | A gap in a text, a File activity without a file |
| Empty sections | A title and nothing else |
| Pictures without a description | A screen reader says nothing, or `IMG_0042.jpg` |
| Headings that skip a level | A small heading directly below a large one |
| Links such as "here" | Nobody knows where they lead who only hears them |
| Tables without header cells | A screen reader cannot name the columns |

It reads the texts of the course, sections, Pages, Books, Lessons and assignments, and the descriptions of all other activities. It does not
read questions of quizzes or anything learners wrote.

## Describe pictures for people who do not see them

Choose **Fix** next to a picture without a description. You see the picture and the text around it.

1. Write one or two sentences that say what the picture is there for. Or choose **Suggest with AI** and wait up to a minute.
2. **Compare the suggestion with the picture.** AI misreads numbers and labels, and may miss what matters. Change what is wrong.
3. Is the picture only decoration? Then tick that, and screen readers skip it.
4. Choose **Save**. The description is now in the text of your course. **Undo** takes it back until the next check.

![A picture and the description a model suggests](../screenshots/describe-picture.png)

Do not add a description to a picture in a test when it would give away the answer. Say what is to be seen instead, not what it means.

These checks help, but they do not make a course accessible by themselves. Colours with too little contrast, films without captions and PDF files that a screen
reader cannot read are not found.

## Rules that contradict each other

With a tick at **Also let AI look for rules that contradict each other**, a model compares your texts, documents and settings. It can find that the
welcome page says 19 June and the assignment 12 June. You see both places side by side.

> [!WARNING]
> **AI hints are often wrong, and some contradictions are not found.** Read both places before you change anything. When nothing is found, that does not
> mean that everything is right.

It compares dates, times, durations, shares of the grade, points, attempts and lengths. Dates are understood in English, German, French, Italian and Spanish.

## Good to know

- A link can be fine although it is in the list: a filter in the network of your site can hide a website. Try the link yourself.
- Websites that ask for a login or answer with an error count as *without a clear answer*. Open those yourself.
- Moodle marks pictures as decoration with an empty description. The check-up leaves them out.
- If the tick for AI is missing, the page says why. All other checks work without AI.
