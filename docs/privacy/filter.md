<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Privacy filter

Open **Site administration > Plugins > Local plugins > Private AI > Settings Studio** and
choose **Privacy and safety**.

The filter is on by default and in every preset. Before a question, its course material, the conversation
and the results of live tools reach a model, it replaces e-mail addresses, phone numbers, ids and the full
and family names of the asker and of the people enrolled in the course with placeholders such as
`[PERSON_1]`. The answer shows the real details again, only to the person who asked. First names on their
own are kept, because many are also ordinary words.

- Names such as O'Connor, van der Berg, García López or Παπαδοπούλου and phone numbers in the usual European spellings are tested. Family names without any capital letter
  are only replaced together with the first name.
- **Id formats** take examples, not patterns: `S1234567` means one capital letter and seven digits,
  `AB-12-345` two capital letters, a dash, two digits, a dash and three digits. Use made-up examples.
- **Images are not filtered.** A name on a photo or a scanned page reaches the image model as it is. Only the text of the question is.
- X-ray shows a *Privacy filter* stage with the number of details replaced, never the details themselves.
  Mission Control shows the same in the *Scrubber* box.
