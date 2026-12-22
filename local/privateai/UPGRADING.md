<!--
This file is part of Moodle - https://moodle.org/
@package    local_privateai
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Upgrading notes for plugin developers

This file lists changes to the public API of `local_privateai`: the `\local_privateai\api` class, the
`register_extensions` hook and its interfaces, and the `local_privateai_*` web services. The API
follows semantic versioning through `\local_privateai\api::VERSION`.

Deprecations are announced here one minor release before removal and marked with
`\core\attribute\deprecated`, so calls show a debugging message on developer sites.

## 1.7.0

Released with 1.5.0-alpha8 and unchanged in 1.5.0.

- 1.5.0 adds the X-ray purpose `evaluate`, used by model tests, and the events `demo_course_changed`,
  `evaluation_question_changed` and `evaluation_run_changed`.

- New web services `local_privateai_settings_save` and `local_privateai_settings_review` (Settings Studio,
  permission `moodle/site:config`).
- `/admin/category.php?category=local_privateai` redirects administrators to `settings_studio.php`. Link to the
  new address, with `?section=` and `connect`, `knowledge`, `privacy`, `teachers`, `operations` or `storage`.
- A setting added to `settings.php` of the hub also needs an entry in
  `\local_privateai\local\settings_catalogue`.

## 1.6.0

Released with 1.5.0-alpha7.

- `api::enqueue_job()` takes the option `heavy` (`index`, `ocr`, `modelpull`, `grading` or `video`). Such
  jobs wait for Night-Shift when the site uses it. Mark batch grading and video work with it.
- `api::chat()`, `complete()` and `complete_structured()` pass the privacy filter: personal details are
  replaced before the model sees them and restored in the result. Do not rely on the model seeing names.
- `api::get_capabilities()` lists the features `scrub`, `nightshift` and, when set up, `ocr`.
- New X-ray stages `scrub` and `restore` with the counts `scrubbed` and `restored`.

## 1.5.0

Released with 1.5.0-alpha6.

- New web service `local_privateai_gap_action` (Mission Control gap radar, permission
  `local/privateai:manage`).
- `admin_stats.php` redirects to `missioncontrol.php`. Link to the new address, and use the admin page
  name `local_privateai_missioncontrol` instead of `local_privateai_dashboard`.

## 1.4.0

Released with 1.5.0-alpha5.

- New web services `local_privateai_model_action` and `local_privateai_model_status` (Model Manager,
  permission `local/privateai:manage`).
- `embed` can return vectors of another size from one request to the next, because the search model now
  changes without a break. If your plugin stores vectors, store the model or the vector size with them.

## 1.3.0

Released with 1.5.0-alpha4.

- New web services `local_privateai_stream_poll` (the user's own answer while it is written),
  `local_privateai_probe` and `local_privateai_setup_fix` (setup assistant, administrators only).
- `stream.php` takes the parameter `pollid`. The text then goes to `local_privateai_stream_poll`, and only
  the last event is sent in the response.

## 1.2.0

Released with 1.5.0-alpha3.

- `query`, `stream` and `chat` take the option `trace`. When it is true, the result has the extra key
  `traceid`. `get_capabilities()['features']` lists `trace`.
- `search` takes the option `component`, shown on the X-ray page.
- New web services `local_privateai_trace_get` and `local_privateai_replay`.

## 1.1.0

Released with 1.5.0-alpha2.

- New `\local_privateai\api::get_policy_state()`: whether the site-wide safety controls let AI answer a
  user, with a message to show instead of your AI controls. `get_capabilities()['features']` lists
  `policy`.
- `query`, `stream`, `search`, `embed`, `chat`, `complete`, `complete_structured` and `vision_analyze`
  throw `\local_privateai\policy_exception` (a `\moodle_exception`) while a control stops AI for the
  user. The message is written for learners, so existing error handling keeps working.
- Jobs from `enqueue_job` wait until the control is switched off.
- While *Grounded answers only* is on, `chat` and `complete` calls get an extra first system message.
- New web service `local_privateai_breaker_set`.

## 1.0.0

First public API.

- `\local_privateai\api`: `is_available`, `get_capabilities`, `is_enabled_for`, `get_settings`,
  `query`, `stream`, `search`, `embed`, `chat`, `complete`, `complete_structured`, `vision_analyze`,
  `enqueue_job`, `get_job`.
- Hook `\local_privateai\hook\register_extensions` with `add_client`, `add_source_provider`,
  `add_tool` and `add_job_handler`.
- Interfaces `\local_privateai\source\provider_interface`, `\local_privateai\tool\tool_interface`,
  `\local_privateai\job\handler_interface`, value class `\local_privateai\source\document`.
- Web services `local_privateai_ask`, `local_privateai_clear_conversation`,
  `local_privateai_study_tool`, `local_privateai_explain_attempt`, `local_privateai_generate_quiz_xml`,
  `local_privateai_get_job`, `local_privateai_admin_check`.
