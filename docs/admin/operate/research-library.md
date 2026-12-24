<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Connect a research library

Many universities offer descriptions of their papers through OAI-PMH, a protocol for exactly this purpose. Private AI copies
the ones you choose, and teachers approve the papers that may answer questions in their course. Only your choices go to
the library: collection, date and, if you enter one, a contact address. Questions of learners stay on your servers.

1. Open **Connections** and choose **Add research library**. Pick EPFL, ETH Zurich or **Another library**, and allow the
   remote server.
2. Choose a collection. Start with a small one, and add topics, years or languages if you like.
3. Choose **Preview**. It shows the size of the collection, five papers, and how many are left out and why.
4. Switch the library on and choose **Save and import**. The import runs with cron, and in the Night-Shift window when
   that is on. The Connections page shows its progress.
5. Tell teachers about **Research papers** in the settings menu of their course. A course can have 200 papers.

**Rights.** Read the terms of use of a library before you connect it. As of December 2026:

| Library | Descriptions | Papers |
|---|---|---|
| EPFL Infoscience | Released under CC0 with all other metadata | Each has its own licence, which the records often do not name |
| ETH Zurich Research Collection | Under the licence of their paper; all other metadata is CC0 | Each has its own licence |

- The switch **Only use descriptions of papers with an allowed licence** is on for ETH Zurich and other libraries. Many
  records have no description, or a licence that is not on your list, so expect far fewer papers than the collection has.
- Licences with "non-commercial" are not on the list at first, because they may not fit a school that charges fees.
- Ask the library before you import large collections regularly. For EPFL, write to infoscience@epfl.ch.

**Good to know**

- One import reads at most 50,000 records, one request at a time. When the library is busy, the import waits as long as it
  asks. After five problems in a row it gives up for a day and says why on the Connections page.
- Later imports ask for changes only. Libraries that do not keep track of deleted papers are read completely every three
  months. A change of the selection also reads everything again and removes what does not fit any more.
- **Also read the full text** downloads the PDF of approved papers only, with an allowed licence and up to the file size
  limit of the Settings Studio. The library may send Moodle to its file storage on another server, so outbound rules of
  your firewall have to allow that too.
- `cli/index.php --sync` queues the imports. Cron does the work.
- When you switch a library off, its papers stop answering and the approvals stay. When you delete it, both are gone.
