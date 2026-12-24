<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Choose your hardware

The Setup Assistant recommends a profile for your hardware. These profiles are estimates.

**The size of the chat model decides what you can use it for.** In a first small test, `qwen2.5:3b` answered simple questions about a course well, but it is **not suitable for grading or for checking quizzes**. `qwen2.5:7b` was clearly better at everything, and it still needs a person who checks. For suggesting points on exams even that was too small, see [which model for suggested points](../teacher-tools/paper-exams.md#which-model-for-suggested-points). See also [Known limitations](../../reference/limitations.md).

## How large should the server be?

**Only the first row was measured.** The others are estimates from it and from general experience. Try your own server with your own model before you buy anything.

| Size | Example | What to expect |
| :--- | :--- | :--- |
| **Trial:** you and a few colleagues | A fast desktop computer. Measured on an Apple M1 Max with 64 GB, with the default settings of Ollama | See below |
| **School:** up to about 1,000 people, a few of them asking at the same time | A server with one GPU of 16 to 24 GB, `qwen2.5:7b` or `14b`. *Estimate* | Answers begin after a few seconds as long as fewer than about 5 people ask at the same moment |
| **University:** many thousand people | Several GPU servers behind one address, or an OpenAI-compatible server such as vLLM that answers many requests at once, and pgvector. *Estimate* | Depends on how many ask at the same time. Do a load test |

Measured on 24 December 2026 with 2,000 tokens to read, about as much as a question with its passages, and an answer of up to 200 tokens:

| Model | People asking at once | Answer begins after (average) | Longest wait for the whole answer |
| :--- | ---: | ---: | ---: |
| `qwen2.5:3b` | 1 | 2 s | 4 s |
| `qwen2.5:3b` | 4 | 10 s | 19 s |
| `qwen2.5:3b` | 8 | 21 s | 43 s |
| `qwen2.5:7b` | 1 | 6 s | 12 s |
| `qwen2.5:7b` | 4 | 21 s | 43 s |

One run each, directly at the AI server and without Moodle. People had to wait for each other. A server without a GPU is much slower, and we have not measured one. It suits a trial with a small model, not a class that starts at the same time.

- What counts is **how many people ask in the same minute**, not how many accounts you have. A class that starts an exercise together is the hardest case.
- Heavy work such as writing questions or reading the index uses the same server. Most of it [lets people go first](night-shift.md). Move the rest to the night.
- Mission Control shows typical and slowest response times and warns when answers are slow.

The setup wizard offers four profiles. Each sets the chat, embedding and vision models and sensible
limits. You can change any value afterwards.

| Profile | Typical server | Chat model | Embeddings | Vision |
|---|---|---|---|---|
| Tiny | 4 CPU cores, 8 GB RAM, shared with Moodle | `qwen2.5:1.5b` | `nomic-embed-text` | none |
| Small | 4 to 8 cores, 16 GB RAM | `qwen2.5:3b` | `nomic-embed-text` | `moondream` |
| Standard | 8 cores, 32 GB RAM | `qwen2.5:7b` | `nomic-embed-text` | `qwen2.5vl:7b` |
| GPU | Any server with an 8 GB+ GPU | `qwen2.5:14b` | `bge-m3` | `qwen2.5vl:7b` |

On CPU-only servers, answers take a few seconds to start and then stream word by word. Heavy work
(indexing, quiz generation, alt text for many images) runs in background tasks, so pages never wait
for it.

**A model larger than the profile needs more time.** The profiles set a time limit for each request, 90 seconds for *GPU*. In a try with
`qwen2.5:32b` on a computer that was busy, requests of teacher tools ran into this limit and were reported as failed. Raise
**Time limit per request** in the settings, for example to 300 seconds, and try the tools before others use them.

Vectors of different embedding models cannot be compared, so another embedding model needs a new index.
The plugin prepares it in the background while the assistant keeps using the current model and index, and
switches when the new index is complete. Until the old index is deleted a few minutes later, both need disk
space. If the AI server stops answering, the work pauses and tries again every five minutes.

**Check the licence of a model before you use it.** `qwen2.5:3b` in the *Small* profile is licensed for non-commercial use only. Companies should choose another model, such as `phi4-mini` (MIT). The model manager shows the licence of each model it suggests.

## Model Manager

**Site administration > Plugins > Local plugins > Private AI > Model Manager** lists the models on the main AI
server and on every additional Ollama connection. You can download, remove and choose models there. Each
suggestion shows its size, the memory it needs and its licence. Check the licence before you use a model
commercially: `qwen2.5:3b` of the profile *Small*, for example, is licensed for research only.

Downloads need a running cron. They continue when you close the page, and a download that was stopped goes on
where it ended. The AI server downloads the models itself, so it needs access to the Ollama library.
