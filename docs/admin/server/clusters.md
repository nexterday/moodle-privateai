<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Clusters

Indexing and background jobs can be pinned to dedicated worker nodes. Enter their host names in
**Worker servers** in the Settings Studio, section **Operations**. Tasks that start on another node hand themselves back
to the queue instead of running there, so front-end nodes stay free for users.

Every server that runs cron reports a heartbeat with the index task, every 30 minutes. Mission Control
lists them; a server that has not reported for 65 minutes is marked "Needs a look", and servers that
have been silent for 30 days are forgotten.
