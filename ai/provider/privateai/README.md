<!--
This file is part of Moodle - https://moodle.org/
@package    aiprovider_privateai
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Private AI provider (`aiprovider_privateai`)

Part of the [Private AI suite](https://github.com/nexterday/moodle-privateai/blob/main/README.md). Registers Private AI as a provider in the Moodle AI
subsystem, so core AI features (course assistance, editor AI placements) and any plugin that uses
`\core_ai\manager` run on your local models.

- Requires Moodle 5.0 to 5.3 and `local_privateai`.
- Actions: generate text, summarise text, explain text. Each provider instance can set a system
  instruction per action.
- Enable it on **Site administration > General > AI > AI providers**, add an instance of
  **Private AI (local)**, then enable the placements you want.
- Requests go through the hub, so its connection routing, endpoint guard, quotas and usage dashboard
  apply. Set a route for `aiprovider_privateai` on the hub's **Connected plugins** page to use a
  different model for core AI features.

Author: [Nexterday](https://github.com/Nexterday). License: GNU GPL v3 or later. Use at your own risk.
