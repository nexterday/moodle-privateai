<!--
This file is part of Moodle - https://moodle.org/
@package    local_privateai
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Private AI SDK for plugin developers

Private AI gives every plugin on a Moodle site one shared, local AI service: one set of models, one
index of course content, one place where admins decide who may use it and how much. Your plugin does
not ship its own AI client, API keys or vector store. It asks the hub.

There are four ways in. Pick the one that matches your plugin:

| Way in | Use it when | Code in your plugin |
|---|---|---|
| Moodle AI subsystem (`aiprovider_privateai`) | Your plugin already uses `\core_ai\manager` (Moodle 5.0+) | None |
| PHP API `\local_privateai\api` | Server-side features: grading help, generation, search, background jobs | A few lines |
| Hook `\local_privateai\hook\register_extensions` | You want the hub to index your activity, give the assistant a tool, or run your job type | One callback |
| Web services `local_privateai_*` | JavaScript, the Moodle App, external systems | AJAX or REST calls |

The API is versioned (`\local_privateai\api::VERSION`, semantic versioning). Anything documented on
this page stays compatible within a major version. Breaking changes are announced in
[UPGRADING.md](UPGRADING.md) one minor release ahead and marked with `\core\attribute\deprecated`.


## Choose the server and set limits

Since 1.18.0. Two hooks are dispatched for every request, also for those of the assistant.

```php
// db/hooks.php of your plugin.
$callbacks = [
    ['hook' => \local_privateai\hook\choose_backend::class, 'callback' => [\local_example\privateai::class, 'choose']],
    ['hook' => \local_privateai\hook\check_usage::class, 'callback' => [\local_example\privateai::class, 'check']],
];

// classes/privateai.php.
public static function choose(\local_privateai\hook\choose_backend $hook): void {
    if (self::is_of_faculty($hook->courseid, 'medicine')) {
        $hook->choose(7); // Id of an AI server on the Connections page, 0 for the built-in Ollama server.
    }
}

public static function check(\local_privateai\hook\check_usage $hook): void {
    if (self::used_today($hook->userid) > 100) {
        $hook->refuse(get_string('limitreached', 'local_example'));
    }
}
```

- `choose_backend` is for chat and pictures. The search model is the same for the whole site. A connection that is missing or switched off is ignored.
  **If it is outside your network, texts of learners go there.** The privacy filter and the warnings of the hub apply as always.
- `check_usage` comes after the checks of the hub, so it can be stricter and never looser. People read your reason, so say what they can do.
- Both run often. Keep them fast, and do not call the API in them.

## 1. Declare the dependency softly

Most plugins should work without Private AI and light up when it is present. Check at runtime instead
of adding a hard dependency:

```php
if (class_exists(\local_privateai\api::class) && \local_privateai\api::is_available()) {
    // Offer the AI feature.
}
```

If your plugin cannot work without it, add it to `version.php`:

```php
$plugin->dependencies = ['local_privateai' => 2026121400];
```

## 2. Register your plugin as a client

Register once in the hook so the admin sees your plugin on **Site administration > Plugins > Local
plugins > Private AI > Connected plugins**, can switch it off, give it its own AI connection and a
daily quota per user.

`db/hooks.php`:

```php
$callbacks = [
    [
        'hook' => \local_privateai\hook\register_extensions::class,
        'callback' => [\mod_example\local\privateai::class, 'register'],
    ],
];
```

`classes/local/privateai.php`:

```php
public static function register(\local_privateai\hook\register_extensions $hook): void {
    $hook->add_client('mod_example', 'Drafts feedback for submissions.');
}
```

Pass your component in every call (`'component' => 'mod_example'`). Calls are then checked against the
admin's policy for that component and counted in the usage dashboard. A disabled client or a used-up
quota throws `\moodle_exception` with error code `error:clientdisabled` or `error:clientquota`; show the
message to the user, it is written for them.

## 3. PHP API

All methods are static on `\local_privateai\api`. They throw `\moodle_exception` with a readable
message when the AI server is unreachable, blocked by Moodle's HTTP security settings or switched off.

### Feature detection

```php
api::is_available(): bool
api::get_capabilities($component, $courseid): array      // version, available, local, features, models, media
api::is_enabled_for(\context $context, string $feature = ''): bool
api::get_settings(\context $context): array
api::get_policy_state(?\context $context = null, ?int $userid = null): array  // since 1.1.0
api::has_open_quiz_attempt(\context $context, ?int $userid = null): bool       // since 1.18.0
api::is_exam_lockdown(): bool                                                  // since 1.18.0
```

`is_enabled_for()` respects what the teacher set for the course, activity or block, so call it before
showing an AI button. Feature names: `chat`, `socratic`, `studytools`, `quizcoach`, `checkpoints`,
`editortools`, `teachertools`, `insights`.

`get_policy_state()` tells you whether a site-wide safety control (pause, exam lockdown) stops AI for
the user right now. It returns `resting`, `breaker`, `message`, `until` and `groundedonly`. When
`resting` is true, show `message` instead of your AI control. You do not have to enforce anything:
calls are refused with the same message, and queued jobs wait.

`has_open_quiz_attempt()` is different: **the hub does not check it for you.** The assistant is locked while a learner has a
quiz attempt open. If learners can write to a model freely in your plugin, ask this before you show the control and again before
each call, or your plugin becomes a way around the lock.

`is_exam_lockdown()` answers for the whole site and needs no user. Use it when your plugin serves programs or people without an account.

`get_capabilities('local_yourplugin')['local']` is true when every model your plugin uses runs on a private host. Name your plugin:
administrators can give it a server of its own. Use it if
your plugin must refuse to send data to a remote provider.

### Study material

```php
api::study(string $tool, \context $context, array $options = []): array   // since 1.18.0
```

`$tool` is `summary`, `explain`, `flashcards`, `practice` or `map` (`map` needs the Private AI Engine). `$context` is a course or
an activity. Options: `userid`, `topic`, `count`, `component`. The material comes from the search index, limited to what the user
may read. You get `tool`, `text`, `items`, `sources` and `html`. Start `init()` of the module `local_privateai/study_result` on the
region that shows the HTML, so that cards and questions react.

The hub refuses the call when the teacher switched study tools off, when a limit is reached, while AI is paused and during a quiz
attempt. Check your own capability before the call, and ask `is_enabled_for($context, 'studytools')` before you show a button. The plugin `aiplacement_privateai` is a small example.

### Grounded answers (retrieval included)

```php
$result = api::query('What is a confidence interval?', [
    'courseid' => $course->id,
    'cmid' => $cm->id,          // optional, narrows to one activity
    'mode' => 'tutor',          // tutor, socratic, checkpoint or coach
    'component' => 'mod_example',
]);
// $result: answer (Markdown), sources (label, url), messageid, mode. A label is plain text: escape it in HTML
```

Add `'trace' => true` (since 1.2.0) and the result also has `traceid`, the id of the request on the X-ray
page. Store it with your own log to find a slow or failed request later. `api::chat()` takes the same
option.

The hub checks the user's access to every source before using it. `api::stream()` takes the same
options plus a callback that receives `sources`, `cards`, `token`, `tool` and `done` events.

### Search the index

```php
$hits = api::search('normal distribution', ['courseid' => $course->id, 'limit' => 5]);
// Each hit: label (plain text: escape it in HTML), url, text, score, courseid, cmid, source, shared
```

Search is hybrid (vector and keyword ranks fused with reciprocal rank fusion) and filtered by what the
user can see. **That includes what only this user may see, such as own grades.** When other people will read what you
make from the hits, use only those where `shared` is true. `source` names the type, for example `page` or `forum_discussion`.

### Generation without retrieval

```php
$text = api::complete('Write three discussion questions about photosynthesis.', [
    'component' => 'mod_example',
    'context' => $context,      // adds the teacher's tone, language and guardrails
]);

$data = api::complete_structured($prompt, [
    'type' => 'object',
    'properties' => [
        'strengths' => ['type' => 'array', 'items' => ['type' => 'string']],
        'missing' => ['type' => 'array', 'items' => ['type' => 'string']],
        'feedback' => ['type' => 'string'],
    ],
    'required' => ['strengths', 'missing', 'feedback'],
], ['component' => 'mod_example', 'context' => $context]);

$reply = api::chat([
    ['role' => 'system', 'content' => 'You are a careful marker.'],
    ['role' => 'user', 'content' => $submissiontext],
], ['component' => 'mod_example']);

$alt = api::vision_analyze($imagebytes, 'Describe this diagram for a screen reader user.', [
    'component' => 'mod_example',
]);

$vectors = api::embed(['first text', 'second text'], ['component' => 'mod_example']);
```

Set `'longtext' => true` for `chat()`, `complete()` and `complete_structured()` when a prompt holds more than about 2,500 words,
for example the work of a learner. Without it Ollama drops the beginning of long prompts without an error. It takes more memory
on the AI server, so leave it out for short prompts.

Embeddings always come from the site embedding model, so vectors from different plugins are
comparable. When that model runs outside the network of the site, the privacy filter replaces personal details in the texts first.
Pass the option `context`, so it also knows the names of the people in the course.

`complete()` and `chat()` return the text of a model. Show it with `\local_privateai\local\answer_html::render($text, $context)`
instead of `format_text()`: it keeps pictures and players from other websites out.

### Text from audio and video

```php
// Since 1.8.0, and only when the site has a media worker.
if (in_array('transcribe', api::get_capabilities()['features'], true)) {
    $result = api::transcribe($storedfile, [
        'component' => 'mod_example',
        'context' => $context,
        'language' => 'en',     // optional; the worker finds out by itself
    ]);
    // $result: text, language, duration (seconds), segments (start, end, text)
}
```

Reads MP3, M4A, WAV, OGG, FLAC, MP4, WebM and MOV files. A long recording takes minutes or more, so call
it from an ad hoc task, never from a page. The hub does not know who may hear a recording: check access
before you call and before you show the result.

### Text read aloud

```php
// Since 1.12.0, and only when the site has a media worker with a voice.
if (in_array('speak', api::get_capabilities()['features'], true)) {
    $result = api::speak('Water evaporates. Then it rains.', [
        'component' => 'mod_example',
        'context' => $context,
        'language' => 'en',     // decides about the voice
    ]);
    // $result: audio (MP3), duration (seconds)
}
```

One call takes at most `api::get_capabilities()['media']['speech']['maxchars']` characters. Cut longer texts at the end of
a sentence and append the sound of the pieces: it comes without tags for that purpose. Call it from an ad hoc task, and
tell people that they hear a computer voice.

### Tasks of the engine

The [Private AI Engine](https://github.com/nexterday/privateai-engine) is a separate program. It decides what a model is asked and checks the answers, and
the hub calls the model. A site may have none, so ask first and show the message as it is:

```php
// Since 1.18.0.
$state = api::get_engine_state('demo');   // ready; message for the current user; url for administrators, or null
if (!$state['ready']) {
    echo $OUTPUT->notification($state['message'], 'info');
}
// In a background task, because a task can put several questions to the model:
$result = api::run_task('demo', ['text' => $text], [
    'component' => 'mod_example',
    'userid' => $userid,
    'context' => $context,
    'images' => [$scan1, $scan2],         // stored_file or bytes, if the task takes images
]);
```

- Send texts, numbers and lists, never ids, class names or HTML of Moodle. The engine describes the input of each task.
- The engine gets the input **before** the privacy filter. Each question to the model passes the filter, and the engine gets the
  answer with the real names.
- Images are not sent to the engine. It names them by number, starting with 1, and the hub accepts only numbers of the images in this call.
- **The privacy filter cannot remove a name from an image.** Keep names off the pages or cover them, and warn the user when that is not
  certain.
- Check the result again before you store it, and escape it on output. A model wrote it.
- `maxsteps` limits the questions to the model. The hub stops at 40 in any case.
- In tests, `local_privateai\local\mock_engine` stands in for the engine: set `$mock->engine->tasks` and `->results`; a
  result can be a function that gets the input. In Behat, use
  `Given the Private AI Engine answers the task "..." with:` and the result as JSON.

### Videos from storyboards

```php
// Since 1.14.0, and only when the site has a video worker.
if (in_array('render', api::get_capabilities()['features'], true)) {
    $id = api::render_video($storyboard, ['sound0' => $mp3, 'image1' => $storedfile], [
        'component' => 'mod_example',
        'context' => $context,
    ])['id'];
}
// Later, from an ad hoc task that runs again after a while:
$state = api::get_video($id);      // status: queued, working, done, failed or gone; progress (0 to 100); error
$path = api::fetch_video($id);     // MP4 file in the temporary folder of this request
api::remove_video($id);            // always do this, also when you do not need the video any more
```

`gone` means that the worker does not know the video any more, for example after a restart: hand it in again. `error` is a
technical text for administrators. Files are MP3 sound as a string, or pictures and clips as `stored_file`. The names are yours: small
letters followed by a number. The storyboard is an array:

| Key | Content |
|---|---|
| `version` | `1` |
| `title`, `language` | Title, and language code (ISO 639-1) for the font and the decimal sign |
| `direction` | `ltr` or `rtl` |
| `scenes` | List of 1 to 60 scenes, in order |

| Key of a scene | Content |
|---|---|
| `type` | `slide`, `diagram`, `image` or `clip` (since 1.15.0, for a video worker from version 1.1.0) |
| `title` | Heading |
| `points` | Texts on a slide, at most 10. They appear one after another |
| `drawing` | For `diagram`: `kind` (`flow`, `cycle`, `timeline`, `compare`, `bars`, `plot`, `formula`), `items` (each with `label`, `text`, `value`), `points` (pairs of x and y, for `plot`), `xlabel`, `ylabel` |
| `image` | For `image`: name of the file |
| `clip` | For `clip`: name of an MP4 file. It is shown without its sound and starts again when the scene is longer |
| `label` | For `clip`: short note in the corner, for example that the clip was made by AI |
| `sound` | Name of the file, or null for a silent scene |
| `lead` | Seconds before the sound starts |
| `duration` | Seconds the scene lasts, in whole frames at 25 per second. The worker keeps to it exactly, so you can write captions before |

### Film clips

```php
// Since 1.15.0, and only when the site has ComfyUI connected.
if (in_array('clip', api::get_capabilities()['features'], true)) {
    $clip = api::make_clip('Rain falls on a calm lake, wide shot, soft morning light', [
        'component' => 'mod_example',
        'context' => $context,
    ]);
    // $clip: id, seconds (length of the clip)
}
// Later, as for videos: api::get_video($clip['id']), api::fetch_video($clip['id']), api::remove_video($clip['id'])
```

A clip is a silent MP4 file of a few seconds. Describe one scene in English, with the light and the movement of the camera.
Models draw letters badly, so do not ask for text in the picture. Never put names of people of the site into a description, and
tell people who watch the clip that it was made by AI.

### Limits of media workers

`api::get_capabilities()['media']` (since 1.10.0) holds the `extensions` that can be read and the `timeout` in seconds
for one recording. `speech` (since 1.12.0) holds `maxchars` and `timeout` for one text to read aloud. `video` (since 1.14.0)
holds `timeout`, the seconds after which you should give up on one video, and `clip` (since 1.15.0) the same for one clip.

### Teaching material as text

```php
// Since 1.13.0.
foreach (api::read_activity($modulecontext, $userid) as $part) {
    // $part: label, text, url
}
$text = api::read_file($storedfile);   // null: text recognition is still working on it, ask again later
$page = api::read_url('https://example.org/rain');   // label, text, url
$state = api::check_url('https://example.org/rain'); // Since 1.18.0: ok, gone, nohost or unknown
```

`read_activity()` throws an exception when the user cannot open the activity or AI is switched off in it. Hidden chapters,
quiz questions and what participants wrote are left out. `read_file()` does not know who may read the file: check that
before you call. `read_url()` opens addresses on the public internet only, and can take half a minute, so call it from an ad hoc
task. Its exceptions have a message you can show. `check_url()` only asks whether an address still leads somewhere. It needs no AI and works
while Private AI is switched off. `nohost` can also mean that your server cannot look up names, so do not call one link dead when no
other link works.

### Background jobs

Local models on CPU-only servers take seconds to minutes. Do not make a page wait: queue a job.

```php
$jobid = api::enqueue_job('mod_example', 'complete_structured', [
    'prompt' => $prompt,
    'schema' => $schema,
], $context, ['notify' => true]);

$job = api::get_job($jobid);
// status: api::JOB_QUEUED, JOB_RUNNING, JOB_DONE or JOB_FAILED; result; error
```

Built-in job types: `complete`, `complete_structured`, `vision_analyze`, `reindex_course`. The type `plan_course` is
reserved for the course builder. With
`notify`, the user gets a Moodle notification when the job finishes. JavaScript can poll
`local_privateai_get_job`. Admins see every job in a report on **Private AI > Background jobs**.

If your plugin has its own ad hoc task, ask the hub first whether AI work may run now (since 1.9.0):

```php
public function execute(): void {
    if (!api::may_run($this, ['userid' => $userid, 'context' => $context, 'heavy' => 'video'])) {
        return; // Queued again for later: other worker node, safety control or Night-Shift.
    }
    // ...
}
```

A safety control can also be switched on while your task runs. Catch `\local_privateai\policy_exception` and
try again later. Register your plugin as a client (section 2), or *Run now* on Mission Control does not reach
your waiting tasks.

## 4. Extend the hub

All extensions are registered in the `register_extensions` hook.

### Index your activity's content

Implement `\local_privateai\source\provider_interface`:

```php
class example_provider implements \local_privateai\source\provider_interface {
    public function get_sourcetype(): string {
        return 'mod_example';
    }
    public function is_enabled(): bool {
        return true;
    }
    public function get_modnames(): array {
        return ['example'];
    }
    public function get_course_documents(\stdClass $course): iterable {
        return [];
    }
    public function get_cm_documents(\cm_info $cm, bool $isprivate): iterable {
        $record = $GLOBALS['DB']->get_record('example', ['id' => $cm->instance]);
        yield new \local_privateai\source\document(
            sourcetype: 'mod_example',
            sourceid: (int)$record->id,
            courseid: (int)$cm->course,
            cmid: (int)$cm->id,
            label: format_string($record->name, true, ['escape' => false]),
            text: html_to_text(format_text($record->content, $record->contentformat)),
            url: $cm->url->out(false),
        );
    }
}
```

Register it with `$hook->add_source_provider(new example_provider());`. Documents with
`userid`, `groupid` or `isprivate` set are only shown to that user, group, or to users with
`local/privateai:readprivate`.

Queue a reindex when your content changes, so answers stay current:

```php
\local_privateai\api::refresh_index(\context_module::instance($cm->id));    // Since 1.11.0.
```

Return `api::is_client_enabled('mod_example')` from `is_enabled()`, so your content leaves the index when an
administrator switches your plugin off. The hub checks access to the activity, not to parts of it: leave out what only
some of its visitors may see. To cite a place inside long content, return one document per passage, each with its own
`sourceid`, `label` and `url`, as `local_aivideo` does for the times in a transcript.

### Give the assistant a tool

Tools let the assistant answer live questions ("What is due this week?"). Implement
`\local_privateai\tool\tool_interface` (`get_name`, `get_description`, `get_parameters` as a JSON
schema, `is_available($userid, $courseid)`, `execute($arguments, $userid, $courseid)`) and register
it with `$hook->add_tool()`. `execute()` runs as the asking user: check capabilities there. Return
small arrays; they are sent back to the model.

A tool that calculates can implement `\local_privateai\tool\calculation_interface` instead, or extend
`\local_privateai\tool\calculation_base`. Its `calculate()` also gets a `\local_privateai\local\stated_facts` object: use
`has_number()` and `has_moment()` to refuse figures that are neither in the question nor in the course material, because models make
them up. Return a `\local_privateai\local\calculation`. Learners see it in a box above the answer, and web services return it in
`cards`. A calculation is not a source, so it does not open the Grounded-Only Lock.

### Add a job type

Implement `\local_privateai\job\handler_interface::handle(\stdClass $job): array` and register it with
`$hook->add_job_handler('mod_example_grade', new grade_handler())`. Prefix job types with your
component.

## 5. Web services

All functions validate the context, check capabilities and the teacher's course settings, and are
available to AJAX (`core/ajax`). Functions marked "app" are in the Moodle App service.

| Function | Purpose | Main parameters |
|---|---|---|
| `local_privateai_ask` (app) | Grounded answer with sources | `question`, `courseid`, `cmid`, `mode`, `prompt` |
| `local_privateai_clear_conversation` (app) | Forget the conversation | `courseid` |
| `local_privateai_study_tool` (app) | Summary, flashcards, practice questions or, since 1.16.0, a concept map | `tool`, `courseid`, `cmid`, `topic`, `count` |
| `local_privateai_explain_attempt` | Explain the mistakes of a quiz attempt | `attemptid` |
| `local_privateai_generate_quiz_xml` | Moodle XML questions from course content | `courseid`, `cmid`, `topic`, `count`, `difficulty`, `category` |
| `local_privateai_get_job` | State and result of a background job | `jobid` |
| `local_privateai_breaker_set` | Switch a site-wide safety control on or off (`local/privateai:breakers`) | `breaker`, `active`, `reason`, `until`, `from`, `scope`, `categories`, `teachers` |
| `local_privateai_trace_get` | Stages and timings of a request (`local/privateai:missioncontrol`) | `traceid` |
| `local_privateai_replay` | Ask as a test user, nothing stored for them (`local/privateai:missioncontrol`, and `moodle/user:loginas` for other people) | `question`, `userid`, `courseid`, `cmid`, `mode` |
| `local_privateai_get_passage` (app) | The passage behind a source of an answer, if the user may still see it. Plain text: escape it | `type`, `id`, `hash` of the source |
| `local_privateai_stream_poll` | The user's own answer while it is written | `pollid` |
| `local_privateai_probe` | Hardware and AI servers nearby (`moodle/site:config`) | none |
| `local_privateai_setup_fix` | Preview, make or undo a fix of the setup assistant (`moodle/site:config`) | `action`, `value` |
| `local_privateai_admin_check` | Setup checks (admins only) | `action`, `connectionid`, `value` |

Example request:

```js
import Ajax from 'core/ajax';

const result = await Promise.resolve(Ajax.call([{
    methodname: 'local_privateai_ask',
    args: {question: 'Explain standard deviation', courseid: 12, cmid: 0, mode: 'tutor', prompt: ''},
}])[0]);
// {answer, answerhtml, mode, messageid, sources: [{index, label, url}]}
```

Errors come back as standard Moodle exceptions with a translated message.

## 6. Moodle AI subsystem

On Moodle 5.0 and later, `aiprovider_privateai` registers Private AI as a provider for the core actions
*Generate text*, *Summarise text* and *Explain text*. Core features (the course assistance and editor
AI placements) and any plugin using `\core_ai\manager` then run on your local models with no code
change. Each provider instance can carry its own system instruction per action.

## 7. Rules for well-behaved clients

- Pass `component` in every call.
- Check `is_enabled_for()` before showing an AI control, so teachers stay in charge of their courses.
- Never put personal data into prompts that you would not show to the user, and never log prompts.
- Queue anything that takes more than a few seconds.
- Catch `\moodle_exception` and show its message; do not show stack traces.
- Do not call model servers directly. Going through the hub keeps the admin's endpoint guard, quotas,
  audit trail and privacy export working for your plugin too.
