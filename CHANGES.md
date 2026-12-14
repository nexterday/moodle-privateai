<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Changes

All plugins of the suite share one version number and are released together.

## 1.0.0 (2026121400)

First release.

- `local_privateai`: local models through Ollama or OpenAI-compatible servers, hybrid search index in
  the Moodle database or pgvector, course assistant with sources, guided learning, study tools, quiz
  coach, quiz question generator, course insights, course, activity and block AI settings with
  guardrails, knowledge connections with field mapping, connected plugin policies, setup assistant
  with hardware profiles, health checks, usage dashboard, background jobs, privacy API, backup and
  restore, events, CLI scripts, SDK.
- `aiprovider_privateai`: provider for the Moodle AI subsystem (generate, summarise, explain text).
- `filter_privateai`: checkpoints in course text.
- `tiny_privateai`: improve, simplify, shorten, translate, rubric and alt text in TinyMCE.
