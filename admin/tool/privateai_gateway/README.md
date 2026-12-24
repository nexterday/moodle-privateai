<!--
This file is part of Moodle - https://moodle.org/
@package    tool_privateai_gateway
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Private AI campus gateway (`tool_privateai_gateway`)

Part of the [Private AI suite](https://github.com/nexterday/moodle-privateai/blob/main/README.md). Lets other programs of an institution use the AI server
that Moodle already uses, for example a library search or a research script.

**What it does**

- Programs use the interface they know from OpenAI: `GET /v1/models`, `POST /v1/chat/completions` (also streamed, with tools and structured answers) and
  `POST /v1/embeddings`.
- Each program gets its own key. An administrator limits requests and tokens per day, requests at the same time and the allowed addresses.
- The privacy filter, the pause of all AI, the choice of the AI server and the usage report of Private AI apply to programs as well.
  **The filter does not recognise names of people here,** because it knows them only from courses.
- A key rests during an exam lockdown, unless an administrator allows it.

**How to use it**

- Copy the folder to `admin/tool/privateai_gateway`, and install `local_privateai` first.
- Open **Site administration > Plugins > Admin tools > Campus gateway**, switch the gateway on and add a key. The key is shown once.
- Enter the address and the key in the program. See the
  [guide](https://github.com/nexterday/moodle-privateai/blob/main/docs/admin/operate/gateway.md).

**Good to know**

- **Whoever has a key can ask the model anything.** Moodle sees the program and never the person. Limits per person, course settings and the lock during a quiz
  do not apply. Give keys to programs with a responsible person, never to learners.
- The gateway is off after the installation, and only administrators can switch it on. Use it with HTTPS only.
- Every request keeps a process of the web server busy until the answer is complete. This suits a few programs, not hundreds of users at once.
- Texts of requests are not stored by this plugin. X-ray of Private AI keeps the steps of a request as set there.
- Pictures, sound and files are refused. The wish for a maximum length (`max_tokens`) is ignored.
- The gateway does not search in courses and gives no access to any content of Moodle.

Requires Moodle 4.5 to 5.3 and `local_privateai`.

Author: [Nexterday](https://github.com/Nexterday). License: GNU GPL v3 or later. Use at your own risk.
