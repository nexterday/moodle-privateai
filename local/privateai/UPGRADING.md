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

## Changes in 3.0.0-beta5

- New JavaScript module `local_privateai/session`. `await requireSession()` before a web service that sends what somebody typed throws an error with a message for people when
  the session has ended, so that the text can stay in its field. `isSignedOut()` only tells whether it has ended.
- The errors of an engine that cannot be reached have a neutral message. `server_exception::detail_of($e)` gives the cause for administrators and logs.
- `external\ask_teacher`, `improve_change`, `improve_try`, `study_tool` and `generate_quiz_xml` keep texts as typed, including "<". Escape them where you print them.

## Changes in 3.0.0-beta4

- **The `label` of a source is plain text, no longer escaped.** This concerns `api::ask()`, `api::search()` and the web services that return `sources` or a
  passage. Escape it when you print it as HTML: `{{label}}` in a template, `s($label)` in PHP, `textContent` in JavaScript. It may contain "<" and "&".
- A source provider should pass its `label` as plain text too: `format_string($name, true, ['escape' => false])`. Older, escaped labels are still shown correctly.

## 1.18.0

Released with 3.0.0-beta1.

- `api::get_capabilities()` takes your component and a course. Without them, `local` and `models` describe the server of the site, which is the
  wrong answer when administrators gave your plugin a server of its own.
- New method `api::run_task(string $task, array $input, array $options)` has the Private AI Engine lead a task. The hub puts its questions
  to the model, with the privacy filter, the safety controls, limits and X-ray. See *Tasks of the engine* in [SDK.md](SDK.md).
- New method `api::get_engine_state(string $task)` says whether a feature that needs the engine can be used, and what to tell the user when
  it cannot.
- `api::get_capabilities()` has the feature `engine` when one is connected, and the key `engine` with `tasks`.
- `api::search()` also returns `source` (type of the source) and `shared`. Hits that are not shared belong to the user or a group. Do
  not show them to others.
- New method `api::study(string $tool, \context $context, array $options)` prepares a summary, an explanation, flashcards or practice
  questions from an activity or a course, with sources and as HTML. The web service `local_privateai_study_tool` has the tool `explain` too.
  The module `local_privateai/study_result` makes the cards and questions work.
- New method `api::check_url(string $url)` says whether a public web page still exists. It needs no AI.
- New hook `\local_privateai\hook\choose_backend` lets a plugin choose the AI server for one request, by course and plugin that asks.
- New hook `\local_privateai\hook\check_usage` lets a plugin refuse a request, for example because of a limit for a course or a person.
- New method `api::render_pdf(\stored_file $file, int $first, int $count)` makes pictures of the pages of a PDF, and `api::can_render_pdf()` tells whether the server has a program for it.
- New method `api::has_open_quiz_attempt(\context $context, ?int $userid)` says whether a person has a quiz attempt open. Ask it before learners
  can talk to a model freely in your plugin.
- `api::chat()` takes the option `ontoken`, a function that gets the text piece by piece, and returns `finishreason`.
- The privacy filter also covers descriptions and given values in `tools` and `format`. Names of tools and fields stay as they are.
- New method `api::is_exam_lockdown()` says whether an exam lockdown is on anywhere. Ask it when you serve programs or people without an account.
- New web service `local_privateai_ask_teacher` sends a question to the teachers of a course.
- X-ray knows the stage `engine`, and X-ray and the usage log know the purpose `task`.

## 1.17.0

Released with 2.4.0.

- `api::chat()`, `api::complete()` and `api::complete_structured()` take the option `longtext`. Ollama reads about 4,000 tokens
  unless told otherwise and drops the beginning of longer prompts without a word. With `longtext` it is asked for a window that
  holds the prompt, up to 16,384 tokens. That needs more memory, so set it only when you send long texts. Other servers have a
  fixed window and ignore the option.
- `api::read_file()` also reads program code, see `api::get_capabilities()['documents']['code']`. The index does not.

## 1.16.0

Released with 2.3.0.

- `local_privateai_study_tool` knows the tool `map`. `html` holds the drawing, `items` stays empty. Load
  `local_privateai/concept_map` to make it interactive.
- New web service `local_privateai_save_course_plan` and new job type `plan_course`. Both belong to the course builder and are
  not meant for other plugins.
- New events `course_plan_created`, `course_plan_deleted` and `course_built`.
- New source type `companion` for files added to SCORM packages and external tools. `api::read_activity()` returns them, too.
- `api::read_file()` reads `.vtt` and `.srt` files, without numbers and times.

## 1.15.0

Released with 2.2.0.

- New method `api::make_clip(string $prompt, array $options)` has ComfyUI film a short silent clip. Look for `clip` in
  `api::get_capabilities()['features']`. `api::get_video()`, `api::fetch_video()` and `api::remove_video()` take its id, too.
- `api::render_video()` takes scenes of the type `clip`, when the video worker has version 1.1.0 or later.
- `api::get_capabilities()['media']` has the new key `clip` with `timeout`.
- X-ray and the usage log know the purpose `clip`.

## 1.14.0

Released with 2.1.0.

- New methods `api::render_video()`, `api::get_video()`, `api::fetch_video()` and `api::remove_video()` have a video worker turn a
  storyboard into an MP4 file. Look for `render` in `api::get_capabilities()['features']`. The format is in
  [SDK.md](SDK.md), under *Videos from storyboards*.
- `api::get_capabilities()['media']` has the new key `video` with `timeout`.
- A site can now have a media connection that neither transcribes nor speaks. Keep checking the features before you call.
- X-ray and the usage log know the purpose `render`.

## 1.13.0

Released with 2.1.0-alpha2.

- New method `api::read_activity(\context_module $context, int $userid)` returns the teaching material of an activity as a
  list of `label`, `text` and `url`. It is read by the source providers, so an activity type you support is included.
- New method `api::read_file(\stored_file $file)` returns the text of a document, or null while text recognition is still
  working on a scan. `api::get_capabilities()['documents']['extensions']` lists what can be read.
- New method `api::read_url(string $url)` returns `label`, `text` and `url` of a public web page or PDF. Addresses in the
  network of the site are refused, also after a redirect.

## 1.12.0

Released with 2.0.0-alpha6 and unchanged in 2.0.0.

- New method `api::speak(string $text, array $options)` returns `audio` (MP3 without tags, so pieces can be joined) and
  `duration`. It needs a media worker with a voice: look for `speak` in `api::get_capabilities()['features']`.
- `api::get_capabilities()['media']` has the new key `speech` with `maxchars` and `timeout`.
- A media worker may now only read aloud. `transcribe` is missing in the features then, so keep checking for it.
- X-ray and the usage log know the purpose `speak`.

## 1.11.0

Released with 2.0.0-alpha4.

- New method `api::refresh_index(\context $context)` has an activity, or the course level content, read again in the
  background. Use it instead of `\local_privateai\task\reindex_item::queue()`, which is internal.
- New method `api::is_client_enabled(string $component)` tells whether administrators let your plugin use Private AI.
- A source provider for activities can also return course level documents from `get_course_documents()`. They now stay
  in the index when only the course level content is read again.

## 1.10.0

Released with 2.0.0-alpha3.

- `api::get_capabilities()` has the new key `media` with `extensions` (file extensions the hub can listen to) and
  `timeout` (seconds one recording may take). Use the timeout to plan the lease of your own background work.

## 1.9.0

Released with 2.0.0-alpha2.

- New method `api::may_run(\core\task\adhoc_task $task, array $options)` for plugins with their own background
  tasks. It respects the worker nodes, the safety controls and Night-Shift, and queues the task again when it has
  to wait.
- A task that is queued again keeps the component of the plugin it belongs to.

## 1.8.0

Released with 2.0.0-alpha1.

- New method `api::transcribe(\stored_file $file, array $options)` returns `text`, `language`, `duration` and
  `segments` with times. It needs a media worker: look for `transcribe` in `api::get_capabilities()['features']`.
  Call it from a background task.
- `api::get_capabilities()['local']` is also false when the media worker is a remote server.
- X-ray and the usage log know the purpose `transcribe`.
- `\local_privateai\backend\base::guarded_request()` also accepts a stream as the request body.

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
