<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Study buttons in activities

The plugin `aiplacement_privateai` puts the buttons **Summary**, **Explain**, **Flashcards** and **Practice questions** above pages, books, files and folders. It is a placement of Moodle, so it follows Moodle's own AI settings. It needs Moodle 5.0 or later and is off after the installation.

## Switch it on

1. Open **Site administration > General > AI > AI placements** and enable **Private AI study buttons**.
2. Open its **Settings** to choose the buttons. **Summarise text** stands for **Summary** and **Explain text** for **Explain**. **Flashcards** and **Practice questions** have a box of their own.
3. Open a page as a learner and try a button.

No AI provider of Moodle is needed. The buttons ask Private AI directly.

## Which settings apply

| Setting | Effect |
| :--- | :--- |
| AI usage policy of Moodle | Everybody accepts it once before the first result |
| AI tools in a course or an activity (Moodle 5.1 and later) | Switch the buttons off there. **Flashcards** and **Practice questions** follow **Explain** |
| Capability `aiplacement/privateai:use` | Who gets the buttons, also for a single activity |
| Study tools in the AI settings of a course | Off means no buttons |
| Limits, safety controls and the lock during a quiz | The same as for the assistant. Results count as questions |
| **Connected plugins** | Switch the plugin off, choose its AI server or set a daily limit |

Moodle shows the AI tools in the settings of a course and an activity only when a provider is enabled. To use them, add **Private AI (local)** as a provider.

## Together with other buttons

- **The assistant in the side panel** offers study tools too. Choose one of the two to keep pages calm: the panel can be switched off in the settings of Private AI.
- **Course assistance of Moodle** also has buttons for a summary and an explanation. It sends the text of the page from the browser to the provider. The study buttons use the search index of Private AI and name their sources. Switch off the one you do not want.

## Good to know

- An activity has to be in the search index first. Otherwise people read that no material was found.
- Long activities are not read in full: a result rests on up to ten passages.
- Results are not stored. X-ray and the usage page show the requests without their text.
