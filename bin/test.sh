#!/usr/bin/env bash
# This file is part of Moodle - https://moodle.org/
#
# Runs the automatic tests of the suite, one word for each kind:
#
#   bin/test.sh js                                JavaScript. Needs only Node 20 or newer.
#   bin/test.sh licences                          Licence of every file.
#   bin/test.sh docs                              Builds the guides and checks their links. Needs npm.
#   bin/test.sh copy    <moodle>                  Puts the plugins of this folder into a test site.
#   bin/test.sh unit    <moodle> [component ...]  PHPUnit.
#   bin/test.sh browser <moodle> [component ...]  Behat.
#
# <moodle> is the folder with config.php, or the one above public/. Without a component, all plugins are tested. Whatever else
# is needed goes behind two dashes: bin/test.sh unit ~/moodle local_privateai -- --filter roles_test
#
# @copyright  2026 Nexterday {@link https://github.com/Nexterday}
# @author     Nexterday
# @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later

set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
php="${PHP:-php}"

# Say what is wrong and stop.
stop() {
    echo "$1" >&2
    exit 1
}

# Paths of all plugins, one per line.
paths() {
    (cd "$root" && find . -name version.php -not -path './docs/*' -not -path './dist/*' -exec dirname {} \; | sed 's|^\./||' | sort)
}

# Name of the plugin in a folder, such as local_privateai.
component() {
    sed -n "s/^\$plugin->component *= *'\([a-z0-9_]*\)'.*/\1/p" "$root/$1/version.php"
}

# Set "site" to the root of Moodle and "code" to the folder that holds the plugins. They differ since Moodle 5.1.
find_moodle() {
    [ -n "${1:-}" ] || stop "Which Moodle? For example: bin/test.sh $kind ~/moodle"
    site="$(cd "$1" 2>/dev/null && pwd)" || stop "There is no folder $1."
    [ "$(basename "$site")" != public ] || site="$(dirname "$site")"
    code="$site"
    [ ! -f "$site/public/version.php" ] || code="$site/public"
    [ -f "$code/lib/moodlelib.php" ] || stop "$site is not a Moodle folder."
}

# Fill "names" with the plugins to test and "extra" with what stands behind the two dashes.
choose() {
    names=()
    extra=()
    while [ $# -gt 0 ]; do
        if [ "$1" = "--" ]; then
            shift
            extra=("$@")
            break
        fi
        names+=("$1")
        shift
    done
    local path name known=" "
    for path in $(paths); do
        name="$(component "$path")"
        known="$known$name "
        if [ -f "$code/$path/version.php" ]; then
            installed="${installed:-} $name"
        fi
    done
    [ -n "${installed:-}" ] || stop "No plugin of the suite is in $code. Put them there with: bin/test.sh copy $site"
    if [ ${#names[@]} -eq 0 ]; then
        read -r -a names <<< "$installed"
    fi
    for name in "${names[@]}"; do
        case "$known" in *" $name "*) ;; *) stop "The suite has no plugin $name. It has:$known";; esac
        case "$installed " in *" $name "*) ;; *) stop "$name is not in $code. Put it there with: bin/test.sh copy $site";; esac
    done
}

kind="${1:-}"
[ $# -eq 0 ] || shift

case "$kind" in
    js)
        cd "$root"
        exec node --test "$@" tests/js/*.test.js
        ;;
    licences)
        exec "$root/bin/check-licences.sh"
        ;;
    docs)
        cd "$root/docs"
        npm ci --ignore-scripts
        exec npm run build
        ;;
    copy)
        find_moodle "${1:-}"
        for path in $(paths); do
            # A link leads to a folder somebody works in, perhaps this one.
            if [ -L "$code/$path" ]; then
                echo "$path is a link and stays as it is."
                continue
            fi
            mkdir -p "$code/$path"
            # Nothing is deleted there. Files that a newer version no longer has stay until somebody removes them.
            cp -R "$root/$path/." "$code/$path/"
        done
        echo "The plugins are in $code. Set up the tests again, because the versions may have changed:"
        echo "  php $code/admin/tool/phpunit/cli/init.php"
        echo "  php $code/admin/tool/behat/cli/init.php"
        ;;
    unit)
        find_moodle "${1:-}"
        shift
        choose "$@"
        suites="$(printf ',%s_testsuite' "${names[@]}")"
        cd "$site"
        exec "$php" vendor/bin/phpunit --testsuite "${suites#,}" ${extra[@]+"${extra[@]}"}
        ;;
    browser)
        find_moodle "${1:-}"
        shift
        choose "$@"
        tags="$(printf ',@%s' "${names[@]}")"
        cd "$code"
        exec "$php" admin/tool/behat/cli/run.php --tags="${tags#,}" ${extra[@]+"${extra[@]}"}
        ;;
    *)
        sed -n 's/^#   \(bin.*\)/\1/p' "${BASH_SOURCE[0]}" >&2
        exit 1
        ;;
esac
