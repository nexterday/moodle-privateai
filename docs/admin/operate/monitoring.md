<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Monitoring

- **Private AI > Mission Control** is the home of every Private AI admin page. It shows the next
  recommended action, a live topology (people, queue, AI servers with typical and slowest response times
  and error rates over the last hour, and the cron servers that reported in the last 30 days), the safety
  controls, the gap radar and the health checks. Each gap has a button: index missing or changed courses,
  read PDF files again, build a new index, download missing models or run a full index pass at 02:00.
  The old dashboard address leads here. Viewing needs `local/privateai:missioncontrol`; the gap radar,
  health checks and index need `local/privateai:manage`.
- Every Private AI admin page shows the same navigation, the work still running (index builds and model
  downloads) and a "Where to go next" block.
- **Private AI > Background jobs**: every queued, running, finished and failed job.
- **Private AI > X-ray**: the stages of every request, see [Trace a request](x-ray.md).
- **Health checks warn about choices and conditions too:** cron has not run for an hour, a server outside your network without https, the privacy filter is off,
  conversations are kept for good, or answers took more than 45 seconds on average in the last 7 days.
- **Private AI > Usage**: requests and tokens by course, see [Usage](usage.md).
- `cli/check.php --json` for your monitoring system.
- All admin and teacher actions are in the standard Moodle logs.
