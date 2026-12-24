<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Security and privacy

* **Network Endpoint Guard:** Connections are strictly restricted to `localhost`, `127.x`, `::1`, `host.docker.internal`, and RFC 1918 private networks by default. Any external host requires an explicit, clearly labeled admin opt-in, and servers for AI, recordings and the engine need an address with `https`.
* **Query-Time Access Verification:** Every retrieved document chunk is verified against the asking user's current enrolment, group membership, activity visibility, and `readprivate` capabilities *at the exact moment of the query*. Hidden sections, assignment texts before their time and discussions that are not open yet are left out.
* **Privacy Filter and Its Limits:** The filter lowers the risk; it does not make a text anonymous. It does not catch first names on their own, people who are not in the course, unusual spellings, or anything shown or said in pictures and recordings. Text for the search index is filtered only when the search model runs outside your network.
* **Encrypted Secrets:** Keys and passwords of connections are encrypted with Moodle's core encryption API. When you change the server of a connection, its stored key is removed, so that it never reaches another server. So is the password of an external pgvector database, since this version. **Change that password after the update, because older backups of Moodle hold it as plain text.** The key for the encryption is in the data folder of Moodle, so somebody with the database and that folder can still read them. Extra headers of a REST source are not encrypted, so keys belong in the key field.
* **Exam Protection:** The student assistant, the study tools and Moodle's AI buttons that use Private AI automatically lock during active Moodle quiz attempts, extra time included. So do simulations, speaking practice and hints on drafts in the same course. The assistant respects teacher-defined availability windows; the exam lockdown covers the whole site or chosen course categories.
* **Logs, Conversations & Privacy API:** Events, usage figures and traces never hold the text of a question. The conversations of learners with the assistant are stored in Moodle, for 90 days unless you change it. The same time counts for questions they sent to their teachers, who see their names. Full GDPR/Privacy API data export and deletion are built in. Learners find drafts and suggestions about their work in an export only once a teacher has released the result. In insights, groups of fewer than three learners are hidden, and teachers with separate groups see figures of their own groups only.
* **Limits:** Questions and study tools together count towards the limit per hour and per day. Spoken conversations have a limit of their own, far above what somebody can say in an hour.
