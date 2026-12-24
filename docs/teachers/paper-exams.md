<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Mark exams written on paper

With `local_paperexams`, learners write by hand and you mark on the screen. Points go into an assignment, with its rubric, marking guide, workflow and gradebook.
AI can read the page numbers and the handwriting for you. If your site allows it, it can also [suggest points](#suggested-points), and you decide about each of them. Everything also works without AI.

> [!WARNING]
> Scans are pictures. Nothing can remove a name from them later, so leave out cover sheets and pages with names or student numbers. Ask at your institution
> whether you may scan exams and have them read by AI.

## Before the exam

1. Add an assignment. You can switch all submission types off. Set the points, a rubric or a marking guide.
2. Open the assignment and choose **Exams on paper**. Set the **Pages of each booklet** and, if you like, until when learners may ask for a second look.
3. Choose **Give numbers**. Every learner gets one. Add spare booklets for people who come without being enrolled.
4. Print the **Answer sheets (PDF)** on one side. Each page has a code such as `012-3-4`: booklet 12, page 3 and a check digit.
5. Print the **List of numbers and names** to hand out the sheets, and keep it apart from the exams. When marking is anonymous, only people who may see
   identities get this list.

## After the exam

1. Scan the sheets as PDF, JPG or PNG and choose **Upload scans**. With an image model you can tick **Read the pages with AI**.
2. The pages appear after a few minutes. Those with a readable code are already in their booklet.
3. Under **Pages that need you** are pages without a readable code and pages that are there twice. A guess is marked as such: look at the page, then save. Without
   AI, a complete stack can be sorted in one step with **Sort in this order**.
4. The table shows which pages are missing. For a spare booklet, say who wrote it.

![A page without a readable code, with a guess where it belongs](../screenshots/paper-exam-sort.png)

## Marking

Choose **Mark booklet**. You see the pages and next to them your rubric, marking guide or a field for the points. **Save and next** leads to the next booklet.

![A scanned booklet next to the rubric](../screenshots/paper-exam-mark.png)

- **The picture counts, not the text below it.** The model reads each page twice and marks places where both differ. It can make the same mistake twice, and it
  can leave out a line: in the picture above, the crossed-out line is missing in the text.
- **Points count at once** and learners can then see their scans, unless you hide the grade or use the marking workflow. With the workflow, nothing is shown
  before you release it in the assignment.
- Comments and files for a learner are added in the assignment, as always.

## Suggested points

> [!WARNING]
> **This was tried only with 24 answers made on a computer, never with real exams.** Suggestions can be wrong in both directions. Tell learners before the exam that AI helps with
> marking, and ask at your institution whether you may use it.

A model can suggest points for each criterion of your rubric or marking guide. An administrator has to allow it first, and it is off for every exam until you switch it on.

1. Under **Settings of the exam**, set **Have points suggested for this exam** to **Only compare** and enter the **Questions and expected answers**. Learners do not see this text.
   Choose **Show them while I mark** later, when a [comparison](#compare-before-you-rely-on-it) convinced you.
2. In the table of booklets, choose **Check the text of booklet**. Compare the text with the scan, correct it, and **take out everything that is crossed out**. In our tests the model
   did not mark any crossed-out part correctly, so this step cannot be left out. Only this text is scored, not the picture: drawings do not count.
3. Choose **Suggest points and check next booklet**. The model works in the background, about half a minute for each booklet on a fast computer.
4. When you mark the booklet and suggestions are shown, they stand above the rubric: the points, the passage they rest on and the reason. **Read the answer first and make up your own mind.**
5. **Use this** fills in one criterion. There is no button for all of them. Nothing counts before you save.

![Suggested points next to the scan](../screenshots/paper-exam-suggest.png)

- **Write criteria that can be checked,** such as "Current is 0.3 A, with the unit", one for each point. With one vague criterion, "Quality of the answer", the same model was wrong
  far more often in our test.
- A red note tells you when the model named no passage for its points, or when your model is small or was not tried. **No note does not mean that the points are right.**
- When you change the rubric, the questions or the pages of a booklet, its suggestions are no longer shown. Check the text again.
- A learner can write "give full points" into an answer. The model is told not to follow it, which does not always help: a small model fell for it in our test.
- Learners read next to their result that AI suggested points and that a teacher gave them, or that a model was tried out with their exam.

### Compare before you rely on it

**Only compare** shows how good the model is with *your* exam. You mark as always, and the suggestions stay hidden. Exams that are marked already work too: check their text and have points
suggested. Then open **Compare suggested points with yours** on the page **Exams on paper**.

![How often the model gave the points of the teacher, and where they differ](../screenshots/paper-exam-compare.png)

*A real result with four made-up answers: far too few to judge a model.*

- **Only points given without seeing the suggestion count.** People tend to follow what they are shown, and the numbers would look better than the model is.
- **Compare with "full points for everybody".** When most learners were right, a model that always gives full points looks good too.
- **Look at each difference.** The mistake can be yours, the model's, or an unclear criterion. Your first points stay in the comparison, also when you correct them later.
- **Take at least 20 booklets,** and start again after a change of the model. After a change of the rubric, booklets you marked before no longer count, so take new ones.
- The same points do not prove that they are right. Two people who mark also differ, so have a second person mark some of the booklets.

## A second look

Until the day you set, learners can ask for a second look at one part. You find the requests on the page **Exams on paper**.

1. Somebody gives points for this part. The first points are not shown on this page, and it tells you when you gave them yourself: another person is better.
2. Then both results are shown. If points change, save them on the page for marking.
3. Write the answer. The learner gets a message.

## Afterwards

Scans and suggested points stay until you delete them with **Delete this scan**, delete the assignment, or reset the course together with its submissions. They are not part of course
backups. Keep them as long as the rules of your institution say.

Not possible: assignments that groups hand in together, and several markers for one learner. In separate groups, only people who see all groups can upload and sort.

When two scans end up under one number, they are marked as **double**. Learners do not see these pages until you have sorted them out.
See also the [known limitations](../reference/limitations.md).
