# Private AI welcome

A block for the dashboard and the front page of Moodle. It shows what a person can do next with Private AI:

- **Learners:** the next deadline, the assistant of their courses, and three first steps for new people. The steps can be hidden.
- **Teachers:** the tools for each course they teach, with the number of open questions of learners.
- **Administrators:** whether anything failed in the last hour, with a link to Mission Control.

The block never asks an AI server, so it does not slow a dashboard down. Deadlines and teacher tools work without a model being
reachable. The state for administrators comes from the records of the last hour. It says nothing about a server that nobody has used.

## Requirements

Moodle 4.5 to 5.3 and the plugin `local_privateai` of the same release.

## Installation

Copy the folder to `blocks/privateai_welcome` (Moodle 5.1 and later: `public/blocks/privateai_welcome`) and open the administration
page. Add the block on the dashboard, on the front page, or for everybody under
*Site administration > Appearance > Default Dashboard page*.

## Privacy

The block stores one user preference: whether the first steps are hidden.

## License

GNU GPL v3 or later. Use at your own risk.
