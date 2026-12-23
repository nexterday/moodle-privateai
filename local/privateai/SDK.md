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
api::get_capabilities(): array      // version, available, local, features, models
api::is_enabled_for(\context $context, string $feature = ''): bool
api::get_settings(\context $context): array
api::get_policy_state(?\context $context = null, ?int $userid = null): array  // since 1.1.0
```

`is_enabled_for()` respects what the teacher set for the course, activity or block, so call it before
showing an AI button. Feature names: `chat`, `socratic`, `studytools`, `quizcoach`, `checkpoints`,
`editortools`, `teachertools`, `insights`.

`get_policy_state()` tells you whether a site-wide safety control (pause, exam lockdown) stops AI for
the user right now. It returns `resting`, `breaker`, `message`, `until` and `groundedonly`. When
`resting` is true, show `message` instead of your AI control. You do not have to enforce anything:
calls are refused with the same message, and queued jobs wait.

`get_capabilities()['local']` is true when every configured model runs on a private host. Use it if
your plugin must refuse to send data to a remote provider.

### Grounded answers (retrieval included)

```php
$result = api::query('What is a confidence interval?', [
    'courseid' => $course->id,
    'cmid' => $cm->id,          // optional, narrows to one activity
    'mode' => 'tutor',          // tutor, socratic, checkpoint or coach
    'component' => 'mod_example',
]);
// $result: answer (Markdown), sources (label, url), messageid, mode
```

Add `'trace' => true` (since 1.2.0) and the result also has `traceid`, the id of the request on the X-ray
page. Store it with your own log to find a slow or failed request later. `api::chat()` takes the same
option.

The hub checks the user's access to every source before using it. `api::stream()` takes the same
options plus a callback that receives `sources`, `token`, `tool` and `done` events.

### Search the index

```php
$hits = api::search('normal distribution', ['courseid' => $course->id, 'limit' => 5]);
// Each hit: label, url, text, score, courseid, cmid
```

Search is hybrid (vector and keyword ranks fused with reciprocal rank fusion) and filtered by what the
user can see.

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

Embeddings always come from the site embedding model, so vectors from different plugins are
comparable. When that model runs outside the network of the site, the privacy filter replaces personal details in the texts first.
Pass the option `context`, so it also knows the names of the people in the course.

`complete()` and `chat()` return the text of a model. Show it with `\local_privateai\local\answer_html::render($text, $context)`
instead of `format_text()`: it keeps pictures and players from other websites out.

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

Built-in job types: `complete`, `complete_structured`, `vision_analyze`, `reindex_course`. With
`notify`, the user gets a Moodle notification when the job finishes. JavaScript can poll
`local_privateai_get_job`. Admins see every job in a report on **Private AI > Background jobs**.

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
            label: format_string($record->name),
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
\local_privateai\task\reindex_item::queue((int)$cm->course, (int)$cm->id);
```

### Give the assistant a tool

Tools let the assistant answer live questions ("What is due this week?"). Implement
`\local_privateai\tool\tool_interface` (`get_name`, `get_description`, `get_parameters` as a JSON
schema, `is_available($userid, $courseid)`, `execute($arguments, $userid, $courseid)`) and register
it with `$hook->add_tool()`. `execute()` runs as the asking user: check capabilities there. Return
small arrays; they are sent back to the model.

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
| `local_privateai_study_tool` (app) | Summary, flashcards or practice questions | `tool`, `courseid`, `cmid`, `topic`, `count` |
| `local_privateai_explain_attempt` | Explain the mistakes of a quiz attempt | `attemptid` |
| `local_privateai_generate_quiz_xml` | Moodle XML questions from course content | `courseid`, `cmid`, `topic`, `count`, `difficulty`, `category` |
| `local_privateai_get_job` | State and result of a background job | `jobid` |
| `local_privateai_breaker_set` | Switch a site-wide safety control on or off (`local/privateai:breakers`) | `breaker`, `active`, `reason`, `until`, `from`, `scope`, `categories`, `teachers` |
| `local_privateai_trace_get` | Stages and timings of a request (`local/privateai:missioncontrol`) | `traceid` |
| `local_privateai_replay` | Ask as a test user, nothing stored for them (`local/privateai:missioncontrol`, and `moodle/user:loginas` for other people) | `question`, `userid`, `courseid`, `cmid`, `mode` |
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
