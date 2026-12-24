<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Supporting the course check-up

With `tool_privateai_checkup`, teachers find **Course check-up** in the menu of a course. It looks for old dates, dead links, missing files,
empty sections and texts that are hard to use with a screen reader. It changes nothing by itself. Only a description of a picture is written into the text when a teacher saves it.

- **It needs no AI server.** Only the search for contradicting rules needs a model and the [Private AI Engine](../engine.md). It also works when Private AI is
  switched off.
- **Your server opens the web pages teachers link to.** The other websites see the address of your server and nothing about teachers or courses. Each
  check-up asks one website at most 30 times, with half a second between two requests, and all websites together at most 300 times. A
  clear answer counts for a day in all courses. To stop this, switch off **Check links to other websites** under
  **Site administration > Plugins > Admin tools > Private AI course check-up**.
- Addresses in your own network are never opened, also not after a redirect. They count as links without a clear answer.
- If the server cannot look up names, for example behind a proxy, names of websites cannot be checked and no link is called dead for that reason.
- For the AI hints the engine gets the texts and documents of the course before the privacy filter replaces names. Run it in your own network. A
  course needs up to 12 requests to the model.
- Links and hints run in the background with cron.
- For a suggested description of a picture, the picture goes to the image model of your site and never to the engine. The engine gets the text around it. You need an
  image model, for example `qwen2.5vl:7b`, and an engine with the task `write_alt_text`.
- After an update of the engine, check it once under **Connections**, so that Private AI sees its new tasks.
- `tool/privateai_checkup:check` decides who may check a course. Links to the settings appear only for people who may change them, and findings
  in activities somebody cannot see are left out.
- Only the last check-up of a course is kept. It is not part of course backups and is deleted with the course. The only personal data are who started it
  and who dismissed a finding.
