<!--
This file is part of Moodle - https://moodle.org/
@package    tiny_privateai
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Private AI writing tools (`tiny_privateai`)

Part of the [Private AI suite](https://github.com/nexterday/moodle-privateai/blob/main/README.md). Adds a Private AI menu and toolbar button to
the TinyMCE editor.

- Improve, simplify or shorten the selected text, or translate it into an installed language.
- Adapt a text for learners with different needs: a step-by-step checklist, clear and literal wording, easy to read (A2)
  or plain language (B1). The original stays above it unless you choose to replace it.
- Draw a concept map from a text. This needs `filter_privateai`.
- Draft a marking rubric from an assignment description.
- Draft alt text for an image in the editor, using the local vision model.
- Every result is shown in a preview first; nothing changes until the author accepts it.

- Requires Moodle 4.5 to 5.3 and `local_privateai`.
- Capability `tiny/privateai:use` (teachers and managers by default). Teachers can switch the editor
  tools off per course.
- Enable it on **Site administration > Plugins > Text editors > TinyMCE editor > General settings**.

Author: [Nexterday](https://github.com/Nexterday). License: GNU GPL v3 or later. Use at your own risk.
