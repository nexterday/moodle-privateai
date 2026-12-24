<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Command line

| Command | Description |
| :--- | :--- |
| `php local/privateai/cli/check.php` | Run system health check (`0` = OK, `1` = Warning, `2` = Error) |
| `php local/privateai/cli/check.php --json` | Output machine-readable health status for monitoring tools |
| `php local/privateai/cli/index.php --all` | Index all eligible courses immediately |
| `php local/privateai/cli/index.php --course=42` | Index a single course by ID |
| `php local/privateai/cli/index.php --sync` | Sync external REST/database knowledge connections and queue imports from research libraries |

Every command has a button in the admin interface. For monitoring, see [Monitoring](../admin/operate/monitoring.md).
