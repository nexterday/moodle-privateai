<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Contributing

Bug reports, ideas and pull requests are welcome.

## Reporting a problem

Open an issue with your Moodle version, the plugin versions, your AI server (Ollama version, model
names) and the output of `php local/privateai/cli/check.php`. Remove host names and keys before
posting. Security problems go by private message, see [SECURITY.md](SECURITY.md).

## Working on the code

The repository mirrors the Moodle code tree, so each folder can be copied or symlinked into a Moodle
checkout (`public/` on Moodle 5.1 and later):

```bash
for p in local/privateai filter/privateai lib/editor/tiny/plugins/privateai ai/provider/privateai; do
    ln -s "$PWD/$p" "/path/to/moodle/public/$p"
done
```

Before opening a pull request:

- Follow the Moodle coding style. `moodle-plugin-ci phpcs --max-warnings 0` and `phpdoc` must pass.
- Add or update PHPUnit tests. Run them with
  `vendor/bin/phpunit --testsuite local_privateai_testsuite` (and the other plugins' suites).
- Rebuild JavaScript with `npx grunt amd --root=public/local/privateai` (and so on) and commit the
  `amd/build` files.
- Put every user-facing text in the language file, sorted alphabetically.
- Bump `version.php` of each plugin you change, and keep the four plugins on the same release.
- Changes to the public API in `\local_privateai\api`, the hook or the web services need an entry in
  [UPGRADING.md](local/privateai/UPGRADING.md).

## Releases

Update [CHANGELOG.md](CHANGELOG.md) and bump `version.php` of every plugin in the same pull
request. When it is merged into `main`, the release workflow tags `vX.Y.Z`, builds one zip per plugin
plus the all-in-one suite zip, and publishes the GitHub release. `bin/build-release.sh` builds the
same zips locally.

## Documentation

A change to the public API updates [local/privateai/UPGRADING.md](local/privateai/UPGRADING.md) and
[local/privateai/SDK.md](local/privateai/SDK.md); a change to what administrators set up updates
[docs/OPERATIONS.md](docs/OPERATIONS.md), in the same pull request. Keep every user-facing
text warm and plain, and give every switch its *What it does*, *Why turn it on or off* and *Server
impact* lines.
