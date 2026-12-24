<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Night-Shift and background work

## People go first

An AI server with one model answers one request after the other. A teacher who has questions written would therefore keep learners waiting. With
**People go before background work** (Settings Studio, section **Operations**, on by default), background work starts no new request to the model while somebody
waits for an answer. A request that is already running is given up and asked again later.

Tried once on 24 December 2026 with `qwen2.5:7b` on one computer, while a background request wrote a long text: the first word of an answer came after 0.5 seconds, and
after 26 seconds with the setting off. The background request took 55 instead of 34 seconds.

- It cannot stop a request before the model has written its first word. After that, the person's turn comes within about a second.
- Background work never stands still: each request waits two minutes at most before it starts and is given up three times at most. On a busy site, writing
  questions or drafting feedback takes longer.
- It covers texts and pictures the model reads. Reading the search index, listening to recordings and making videos are not held back.
- Requests of other programs through the [campus gateway](../operate/gateway.md) neither wait nor make others wait.
- Switch it off when your server answers many requests at the same time, such as vLLM on several GPUs.

## Night-Shift

Switch on **Night-Shift** in the Settings Studio, section **Operations**, and choose a window in the site's time zone (22:00 to 06:00 by
default; the window may run past midnight). Full index passes, new search indexes after a model change,
text recognition, course translations and jobs that other Private AI plugins mark as heavy then wait for the window. The regular
index run every 30 minutes and model downloads you start yourself are not held back.

Mission Control shows how much work waits in the *Queue* box, and the gap radar has a **Run now** button.
It lets heavy work run until the window opens again.
