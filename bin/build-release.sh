#!/usr/bin/env bash
# This file is part of Moodle - https://moodle.org/
#
# Builds one installable zip per plugin of the Private AI suite, and one zip with the whole suite.
# Each plugin zip has the plugin folder at its top, as the Moodle plugin installer expects. The suite zip
# mirrors the Moodle code tree, ready to unpack into a Moodle checkout (into public/ on Moodle 5.1 and later).
#
# Usage: bin/build-release.sh [output directory, default: dist]
#
# @copyright  2026 Nexterday {@link https://github.com/Nexterday}
# @author     Nexterday
# @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later

set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
out="${1:-dist}"
case "$out" in
    /*) ;;
    *) out="$root/$out" ;;
esac

# Component, path in the suite.
plugins=(
    "local_privateai local/privateai"
    "aiprovider_privateai ai/provider/privateai"
    "filter_privateai filter/privateai"
    "tiny_privateai lib/editor/tiny/plugins/privateai"
)

command -v zip >/dev/null || { echo "zip is not installed." >&2; exit 1; }
mkdir -p "$out"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT

for entry in "${plugins[@]}"; do
    read -r component path <<< "$entry"
    src="$root/$path"
    [ -f "$src/version.php" ] || { echo "Missing $path/version.php" >&2; exit 1; }

    release="$(sed -n "s/^\$plugin->release *= *'\([^']*\)'.*/\1/p" "$src/version.php")"
    version="$(sed -n 's/^\$plugin->version *= *\([0-9]*\).*/\1/p' "$src/version.php")"
    folder="$(basename "$path")"

    # Built JavaScript must be committed and match the sources.
    if [ -d "$src/amd/src" ]; then
        for js in "$src"/amd/src/*.js; do
            name="$(basename "$js" .js)"
            [ -f "$src/amd/build/$name.min.js" ] || { echo "$path: run grunt amd, $name.min.js is missing." >&2; exit 1; }
        done
    fi

    rm -rf "${work:?}/$folder"
    mkdir -p "$work/$folder"
    (cd "$src" && tar --exclude='./node_modules' --exclude='./.git' --exclude='*.swp' --exclude='.DS_Store' -cf - .) | (cd "$work/$folder" && tar -xf -)

    zipfile="$out/${component}_${release}_${version}.zip"
    rm -f "$zipfile"
    (cd "$work" && zip -qr -X "$zipfile" "$folder")
    echo "Built $(basename "$zipfile")"

    mkdir -p "$work/suite/$(dirname "$path")"
    mv "$work/$folder" "$work/suite/$path"
done

# All plugins share one release number, so the last one read names the suite.
zipfile="$out/moodle-privateai-suite_${release}_${version}.zip"
rm -f "$zipfile"
cp "$root/LICENSE" "$root/README.md" "$root/CHANGELOG.md" "$work/suite/"
(cd "$work/suite" && zip -qr -X "$zipfile" .)
echo "Built $(basename "$zipfile")"
