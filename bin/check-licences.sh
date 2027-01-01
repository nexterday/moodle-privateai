#!/usr/bin/env bash
# This file is part of Moodle - https://moodle.org/
#
# Checks that every source file of the plugins names the GNU GPL, and that nothing of the Private AI Engine, a separate
# program with another licence, got into this repository. Each plugin folder also needs the text of the licence.
#
# Usage: bin/check-licences.sh
#
# @copyright  2026 Nexterday {@link https://github.com/Nexterday}
# @author     Nexterday
# @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later

set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."
failed=0

# Built JavaScript, pictures and Behat features have no headers of their own.
while IFS= read -r file; do
    if ! head -n 40 "$file" | grep -Eq 'GNU General Public License|GNU GPL v3|gnu\.org/copyleft/gpl'; then
        echo "$file does not name the GNU GPL." >&2
        failed=1
    fi
done < <(git ls-files '*.php' '*.js' '*.mjs' '*.mustache' '*.scss' '*.css' '*.sh' ':!*/amd/build/*')

# Guides and change logs may speak of the licence of the engine, code may not carry it.
if git grep -Iil 'PolyForm' -- ':!*.md' ':!bin/check-licences.sh' >&2; then
    echo "These files carry the licence of the engine." >&2
    failed=1
fi
if git ls-files '*.py' '*Dockerfile*' | grep . >&2; then
    echo "These files belong in the repository of the engine." >&2
    failed=1
fi
head -n 1 LICENSE | grep -q 'GNU GENERAL PUBLIC LICENSE' || { echo "LICENSE is not the GNU GPL." >&2; failed=1; }

# Each plugin is also installed on its own, from a zip of its folder, so the text of the licence has to be in there.
while IFS= read -r file; do
    folder="$(dirname "$file")"
    if ! cmp -s LICENSE "$folder/LICENSE"; then
        echo "$folder/LICENSE is missing or differs from LICENSE in the root." >&2
        failed=1
    fi
done < <(git ls-files '*version.php')

[ "$failed" = 0 ] && echo "All licences are in order."
exit "$failed"
