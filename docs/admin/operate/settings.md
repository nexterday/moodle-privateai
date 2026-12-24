<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Change settings safely

**Private AI > Settings Studio** holds every setting of the hub. It needs `moodle/site:config`.

- The sections follow the way of a request, from the AI server to the storage of the index.
- Change as much as you like, also across sections, then choose **Review and save**. The list shows every
  change with its old and new value, serious ones first. If one value is not valid, nothing is saved.
- **Serious** settings touch privacy, stored data or the connection everything depends on. Switching the
  privacy filter off, indexing hidden material or grades, and changing the place or database server of the
  search index also need a tick at **I understand**.
- Allowing a server outside your network is not a setting of the site but of each connection, on the page
  **Connections**.
- Choose **I have looked through this section** when you are done with one. The mark counts for the whole
  site. When an update adds a setting to the section, it is marked as new, and Mission Control points to it
  once nothing more urgent is open.
- Values fixed in `config.php` are shown but cannot be changed. Every change is in the Moodle config log
  (**Site administration > Reports > Config changes**).
