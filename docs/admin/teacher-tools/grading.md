<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Supporting feedback drafts

With `assignfeedback_privateai`, teachers switch on **Private AI feedback drafts** under **Feedback types** of an assignment. Drafts
then appear in the grading panel. The teacher tools of Private AI must be on in the course.

- **Drafts need the [Private AI Engine](../engine.md)**. It gets the text of the submission before the privacy filter replaces names, so run it in
  your own network.
- Drafts for one learner are written while the teacher waits, one criterion after the other. Drafts for a class run in the
  background with cron. Each criterion is one request, so a rubric with four criteria and 30 submissions makes 150 requests.
- Class drafts count as heavy work: they wait for the off-peak window of [Night-Shift](../server/night-shift.md), for a pause and for the exam
  lockdown to end. A submission that fails three times is listed on the page **Feedback drafts** with the reason.
- **Turn your notes into feedback** in the grading panel needs the engine 0.2.0 or later and appears by itself once the engine offers it. After an
  update of the engine, choose **Check now** on the Connections page. Each click makes two requests, in our trial 5 to 14 seconds with `qwen2.5:7b` on a fast
  computer. The engine gets the notes, the name of the assignment and of the criterion, never the submission. Nothing is stored.
  **Use a model of at least the size of `qwen2.5:7b`:** in a trial with 121 notes, `qwen2.5:3b` got about a third of the sentences wrong.
- Long submissions need a larger context window. Ollama is asked for up to 16,384 tokens in these requests, which takes more
  memory than a chat answer. Watch the memory of the AI server when the first class is drafted.
- Up to 30,000 characters of a submission are read. Scanned files need [text recognition](../server/text-recognition.md), and the draft waits for it.
- Drafts are deleted after 180 days, and at once with the submission. They are not part of course backups; saved feedback is.
- **Hints before handing in** run in the background, one request for each criterion. When a whole class asks on the last evening, a queue forms:
  30 learners and four criteria are 120 requests. In our test, three criteria took 18 seconds with `qwen2.5:7b` on a fast computer. Requests wait while
  AI rests, and are given up after a day. Teachers switch hints on in each assignment. To stop them everywhere, untick
  **Allow hints before handing in** in the settings of the plugin. Hints are deleted after 180 days and are not part of course backups.
- `assignfeedback/privateai:draft` decides who gets drafts and may have rubrics drafted. Teachers see drafts only for learners
  they grade. To stop the plugin everywhere, switch it off under **Connected plugins**.
- Tell learners that drafts are written with AI and checked by a teacher. Some institutions require it.
