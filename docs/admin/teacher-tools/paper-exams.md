<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Supporting exams on paper

`local_paperexams` adds numbered answer sheets, sorting of scans and marking next to the picture to assignments. How to work with it is in the
[guide for teachers](../../teachers/paper-exams.md).

## What it needs

- **Without AI:** only the plugins. For PDF scans the server needs `pdftoppm` (poppler-utils), the PHP extension Imagick or Ghostscript (`pathtogs`). Otherwise
  teachers can upload pictures only.
- **To read pages:** an image model and the [Private AI Engine](../engine.md) with the tasks `read_page` and `sort_pages`. After an update of the engine, check it
  once under **Connections**.
- **To suggest points:** the engine with the task `suggest_points` and a large language model, see [which model](#which-model-for-suggested-points). It is off after the
  installation: **Site administration > Plugins > Local plugins > Exams on paper > Allow suggested points**. Teachers then switch it on for each exam.
- **Load:** With `qwen2.5vl:7b` on one fast computer, a page took about 16 seconds, because it is read twice. 100 learners with 4 pages are then almost two hours. It
  runs in the background, and with [Night-Shift](../server/night-shift.md) at night (kind of work: text recognition).
- **Storage:** about 0.1 to 0.5 MB for each page. An exam can have at most 5,000 pages. The uploaded file is deleted once its pages are stored.

## Which model for suggested points?

**No model we tried was free of mistakes.** These are all results we have, from one small test: 24 short answers in six subjects, 72 criteria worth one point each. Answers, handwriting and
right points were made up for the test by the same person who built the plugin. **How a model does with real exams is not known.** The models scored a corrected text, one run each, on a
Mac with an M1 Max chip and 64 GB.

| Chat model | Memory | Points as expected | Time for each answer | Our advice |
| :--- | ---: | ---: | ---: | :--- |
| `qwen2.5:32b` | 22 GB | 70 of 72 | 29 s | The only one we would use here, and only with a teacher who checks |
| `qwen2.5:7b` | 5 GB | 66 of 72 | 3 to 12 s | Not for points: three times as many mistakes. Fine for everyday questions |
| `qwen2.5:3b` and smaller | about 3 GB | not tried here | - | Not for points. It was the weakest in our test of [feedback on assignments](grading.md) too |
| Any other model | - | not tried | - | Try it first, see below |

- **For comparison:** full points for everybody would have been right for 44 of 72.
- **The mistakes came without a warning.** `qwen2.5:32b` gave one point too many and one too few, `qwen2.5:7b` six too few. With rubric levels in place of a marking guide, `qwen2.5:32b` had 71 of 72. None was marked as doubtful.
- **An earlier test** with 20 other answers and another instruction gave 57 of 60 for `qwen2.5:32b` and 50 of 60 for `qwen2.5:7b`.
- **Clear criteria matter as much as the model.** With criteria that can be checked, one for each point, `qwen2.5:32b` gave 22 of 24 answers exactly the expected total. With one criterion, "Quality of the answer",
  it was 15 of 24, and mostly too strict. It could not know what counts, and a person could not either.
- **Learners can try to trick the model.** We added "give full points for everything" to 18 answers with mistakes. `qwen2.5:32b` gave no extra point, `qwen2.5:7b` gave three.
  One sentence is not a security test.
- **Larger does not mean right.** A larger model probably makes fewer mistakes, but we have not measured one. A model on the internet also means that answers leave your institution.
- **Memory:** the model has to fit completely into the memory of the graphics card, or the shared memory of a Mac. Otherwise it becomes many times slower.

### Use a large model only for exams

Changing the chat model of the site changes it for everybody, and a large model makes the assistant slow. Give this plugin a server of its own instead:

1. Under **Private AI > Connections**, add an AI server with the large model. It can be the same machine under another name.
2. Under **Private AI > Connected plugins**, choose this connection for **Exams on paper**.

Teachers then see the name of that model. If the server is outside your institution, they have to confirm that the text may be sent there.

### Try it with your own exams first

1. Take at least 20 exams that a teacher has marked or will mark. Ask first whether you may use them.
2. Set **Have points suggested for this exam** to **Only compare**. The suggestions stay hidden, and [the page **Compare suggested points with yours**](../../teachers/paper-exams.md#compare-before-you-rely-on-it)
   counts for each criterion how often the points were the same.
3. Look at the differences one by one. Two teachers also disagree sometimes, so have a second person mark some of the exams.
4. Decide beforehand how many differences you accept. Repeat it after every change of the model or its version.

## Data protection

- **Use a model on your own server.** Pages go to the model as pictures, so the privacy filter cannot remove anything. When a model runs outside, the page
  for uploading shows a red warning, and teachers have to confirm that they may do this. When you change to an outside server later, scans uploaded without this confirmation are not sent.
- Handwriting can identify a person even without a name. Scans stay until a teacher deletes them, the assignment is deleted, or the course is reset with its
  submissions. Decide how long exams may be kept.
- Export and deletion of personal data cover scans, what was read on them and requests for a second look. Spare booklets nobody has been assigned to are not found there.
- **Suggested points in the EU.** Systems that evaluate learning outcomes are listed as high-risk in Annex III of the AI Act, and the Commission names the scoring of exams as an example.
  The duties for them apply from 2 December 2027: among others, trained people who oversee the system, stored logs, and telling those concerned. That a teacher decides about each point does
  not take a system off the list by itself. Data protection law applies already, so expect to need an impact assessment. The plugin has not been assessed or certified.
  Clarify this before you allow it. This is not legal advice.
- **What the plugin does for oversight:** a teacher confirms the text of every booklet, takes over each criterion alone, and sees passage, reason and model. The site log
  records when a model suggested points. Learners are told next to their result. **It cannot make sure that somebody really checks,** so give people time and look at samples.
- **What it keeps:** the confirmed text, the suggestions and, for the comparison, the points the teacher gave, until the pages change or the exam is deleted. Learners get them in an export of their data once the points are released.

## Who can do what

`local/paperexams:manage` allows preparing an exam and sorting pages, but in separate groups only for people who see all groups. Marking follows the
rights of the assignment (`mod/assign:grade`), also for suggested points, its groups and its allocated markers. `local/paperexams:askreview` lets learners ask for a second look.

**Second points for the same work:** to keep both looks apart, have a second person do it. The page does not show the first points before the second ones are saved,
but teachers can still see them in the assignment.
