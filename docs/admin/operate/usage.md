<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# See how much AI is used

**Site administration > Plugins > Local plugins > Private AI > Usage** shows requests, failures, people, tokens and time for the last 7 to 365 days, by course, plugin or model. You need `local/privateai:manage`. **Download (CSV)** gives you the same numbers for a spreadsheet, with all rows.

- **No names and no questions.** The table counts people but does not say who they are. In a course with one or two people you may still guess.
- **Tokens** are pieces of words. Models count them differently, so compare only numbers of the same model. Some servers report none, and the numbers are then too low.
- Answers written piece by piece by an OpenAI-compatible server are counted since this version. Older ones have 0 tokens.
- Requests outside of a course, such as model tests, are in the row **Outside of courses**. So are those of deleted activities.
- The figures go back as far as **Keep usage statistics for** in the Settings Studio.

To limit requests, see **Connected plugins** and the settings of the assistant.
