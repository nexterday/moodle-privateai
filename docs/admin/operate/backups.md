<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Backups

The index can always be rebuilt from Moodle content, so backing it up is optional. Course AI settings,
knowledge connections and client policies are in the Moodle database and covered by your normal
database backup. Course backups include the course and activity AI settings, scripts added to SCORM packages and external tools, transcripts and audio versions, and conversations when user data is included.

For an external pgvector database, a nightly dump is enough:

```bash
0 3 * * * postgres pg_dump -Fc -d moodle_vectors -f /var/backups/postgres/moodle_vectors_$(date +\%F).dump && find /var/backups/postgres/ -name "moodle_vectors_*.dump" -mtime +7 -delete
```

## Transcripts and audio in backups, imports and copies

Finished transcripts with their captions, chapters and questions, and audio versions, travel with the activity they belong to:
in course backups, imports, copies of activities and the recycle bin. They need no media worker at the other end.

- Transcripts of online classes are personal. They, and the switch that transcribes new classes, are only part of backups
  with user data. After a restore on another site they stay hidden unless its BigBlueButton server has the recording.
- Results that do not fit their recording or text any more are left out, and so are unfinished jobs.
- A copied Page gets a new name, which is read aloud too. Create a new audio version for it.
- Audio versions make backups larger, by up to 60 MB for an hour of sound.
