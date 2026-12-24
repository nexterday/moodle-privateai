<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Ways to build on the hub

Other Moodle plugins can leverage Private AI's models, vector index, and admin policies instead of building their own AI infrastructure:

* **Moodle AI Subsystem (Moodle 5.0+):** Works automatically via `aiprovider_privateai`.
* **Versioned PHP API (`\local_privateai\api`):** Call `query()`, `stream()`, `study()`, `search()`, `embed()`, `chat()`, `complete_structured()`, `vision_analyze()`, `transcribe()`, `speak()`, or `enqueue_job()`.
* **Extension Hook (`register_extensions`):** Index custom activity modules, register new assistant tools, or add background job workers.
* **Choice of the Server and Limits (`choose_backend`, `check_usage`):** Send the requests of a course to another AI server, or refuse a request when a limit is reached.
* **Web Services (`local_privateai_*`):** External functions ready for AJAX, external integrations, and the Moodle App.

See [the SDK](../../local/privateai/SDK.md) for code examples and [API changes](../../local/privateai/UPGRADING.md) for API changes.
