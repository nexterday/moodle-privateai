<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Let Moodle reach the server

Moodle blocks requests to local and private addresses by default. Private AI respects that setting
and the health check tells you when it is in the way.

The step **AI server** of the setup assistant shows the exact change that is needed, makes it after one
confirmation and can undo it. Only the address and port of the AI server are opened: `127.0.0.0/8`, for
example, is replaced by the ranges around `127.0.0.1`. The change appears in the report *Config changes*.
If `config.php` fixes these settings, change them there.

While it looks for AI servers, the assistant checks a fixed list of local addresses (ports 11434, 8000 and
8080 on this server, on `host.docker.internal`, `ollama` and `172.17.0.1`). At an address Moodle blocks it
only checks whether something accepts a connection and sends nothing.

To do it by hand, on **Site administration > General > Security > HTTP security**:

- remove the entry that covers your AI server from **cURL blocked hosts list** (for example
  `127.0.0.0/8` and `localhost`, or `10.0.0.0/8`), and
- add the AI server port (Ollama: `11434`) to **cURL allowed ports list**. The [Private AI Engine](../engine.md) needs the same for its
  address and port `8090`.

Private AI adds its own guard on top: connections may only use localhost, `host.docker.internal` and
private network ranges, unless the admin ticks **Allow a server outside this network** on that
connection. Remote connections are labelled as such everywhere they appear.
