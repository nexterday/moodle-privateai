#!/usr/bin/env bash
# This file is part of Moodle - https://moodle.org/
#
# Builds one installable zip per plugin of the Private AI suite, one zip with the whole suite, and the install script for that zip.
# Each plugin zip has the plugin folder at its top, as the Moodle plugin installer expects. The suite zip
# mirrors the Moodle code tree, ready to unpack into a Moodle checkout (into public/ on Moodle 5.1 and later).
#
# Usage: bin/build-release.sh [output directory, default: dist]
#
# The build stops when the page of the Private AI Engine cannot be opened, because the plugins send administrators there.
# For a test build that nobody else gets: LINK_CHECK=no bin/build-release.sh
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

"$root/bin/check-licences.sh"

# Component, path in the suite.
plugins=(
    "local_privateai local/privateai"
    "aiprovider_privateai ai/provider/privateai"
    "aiplacement_privateai ai/placement/privateai"
    "local_aivideo local/aivideo"
    "local_aitranslate local/aitranslate"
    "filter_privateai filter/privateai"
    "tiny_privateai lib/editor/tiny/plugins/privateai"
    "tiny_aivideo lib/editor/tiny/plugins/aivideo"
    "assignfeedback_privateai mod/assign/feedback/privateai"
    "qbank_privateai question/bank/privateai"
    "quiz_privateai mod/quiz/report/privateai"
    "tool_privateai_checkup admin/tool/privateai_checkup"
    "tool_privateai_workflows admin/tool/privateai_workflows"
    "tool_privateai_gateway admin/tool/privateai_gateway"
    "tool_privateai_tune admin/tool/privateai_tune"
    "block_privateai blocks/privateai"
    "block_privateai_welcome blocks/privateai_welcome"
    "local_privateai_mobile local/privateai_mobile"
    "local_paperexams local/paperexams"
    "mod_aisimulator mod/aisimulator"
)

# A new, moved or renamed plugin has to be changed in the list above. The install script and the package list for Composer read
# the zips, so they follow by themselves.
listed="$(printf '%s\n' "${plugins[@]}" | cut -d' ' -f2 | sort)"
found="$(cd "$root" && git ls-files '*version.php' | xargs -n 1 dirname | sort)"
if [ "$listed" != "$found" ]; then
    echo "The list of plugins in bin/build-release.sh does not match the repository:" >&2
    diff <(echo "$listed") <(echo "$found") >&2 || true
    exit 1
fi

# The engine has to be public before the plugins that link to it.
engine="$(grep -Eo 'https://github\.com/[^/"]+/privateai-engine' "$root/local/privateai/lang/en/local_privateai.php" | head -n 1 || true)"
[ -n "$engine" ] || { echo "No link to the Private AI Engine found in the language file." >&2; exit 1; }
if [ "${LINK_CHECK:-yes}" = no ]; then
    echo "Test build, do not publish: the link to $engine was not checked." >&2
elif [ "$(curl --silent --location --retry 2 --max-time 20 --output /dev/null --write-out '%{http_code}' "$engine")" != 200 ]; then
    echo "$engine cannot be opened without signing in. Publish the engine first, then build the plugins." >&2
    exit 1
fi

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
cp "$root/LICENSE" "$work/suite/"
# The guides are not in the zip, so relative links lead to the files of this release on GitHub, and pictures to their source.
repository="nexterday/moodle-privateai"
for page in README.md CHANGELOG.md UPGRADING.md; do
    sed -E \
        -e "s#(!\[[^]]*\]\()(docs/)#\1https://raw.githubusercontent.com/$repository/v$release/\2#g" \
        -e "s#\]\(([A-Za-z.][A-Za-z0-9_./-]*)(\#[^)]*)?\)#](https://github.com/$repository/blob/v$release/\1\2)#g" \
        "$root/$page" > "$work/suite/$page"
done
(cd "$work/suite" && zip -qr -X "$zipfile" .)
echo "Built $(basename "$zipfile")"

# The install script knows its release and the checksum of the suite zip.
checksum="$(php -r 'echo hash_file("sha256", $argv[1]);' "$zipfile")"
[ "${#checksum}" = 64 ] || { echo "No checksum for $(basename "$zipfile")." >&2; exit 1; }
sed -e "s/'@RELEASE@'/'$release'/" -e "s/'@ZIP@'/'$(basename "$zipfile")'/" -e "s/'@SHA256@'/'$checksum'/" \
    "$root/bin/install.php" > "$out/privateai-install.php"
echo "Built privateai-install.php"
