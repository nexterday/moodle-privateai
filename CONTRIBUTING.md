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
for p in local/privateai filter/privateai lib/editor/tiny/plugins/privateai ai/provider/privateai local/aivideo \
    lib/editor/tiny/plugins/aivideo; do
    ln -s "$PWD/$p" "/path/to/moodle/public/$p"
done
```

Code from outside can only be merged after its author has made a contributor agreement with
[Nexterday](https://github.com/Nexterday). Please open an issue before you start on something larger, so we can settle this first.
Send only work that you may give away. If somebody else may have rights in it, get their written permission first. Please do not send internal documents, data or code of any institution.
The plugins are under the GNU GPL v3 or later. The [Private AI Engine](https://github.com/nexterday/privateai-engine) is a separate program
with its own repository and licence, so never copy code from here into it.

Before opening a pull request:

- Follow the Moodle coding style. `moodle-plugin-ci phpcs --max-warnings 0` and `phpdoc` must pass.
- Add or update PHPUnit tests. Run them with
  `vendor/bin/phpunit --testsuite local_privateai_testsuite` (and the other plugins' suites).
- What to try by hand is in the [test plan](docs/TEST_PLAN.md). Every fixed bug adds or changes a case there.
- Tests of features that use the engine run with the stand-in `local_privateai\local\mock_engine`, never with a real engine.
- Rebuild JavaScript with `npx grunt amd --root=public/local/privateai` (and so on) and commit the
  `amd/build` files.
- Put every user-facing text in the English language file, sorted alphabetically. Add it to `lang/de` and `lang/fr` when you know the
  language; otherwise Moodle shows the English text. When you change the meaning of a text, change or remove its translations.
- Bump `version.php` of each plugin you change, and keep the nine plugins on the same release.
- Changes to the public API in `\local_privateai\api`, the hook or the web services need an entry in
  [UPGRADING.md](local/privateai/UPGRADING.md).

## Releases

Update [CHANGELOG.md](CHANGELOG.md) and bump `version.php` of every plugin in the same pull
request. When it is merged into `main`, the release workflow tags `vX.Y.Z`, builds one zip per plugin
plus the all-in-one suite zip, and publishes the GitHub release. `bin/build-release.sh` builds the
same zips locally.

The script stops while the page of the Private AI Engine cannot be opened, because Moodle sends administrators there. So the
engine is always published first. For a test build of your own, use `LINK_CHECK=no bin/build-release.sh`.

## Documentation

A change to the public API updates [local/privateai/UPGRADING.md](local/privateai/UPGRADING.md) and
[local/privateai/SDK.md](local/privateai/SDK.md); every other change that people notice
updates its page in [docs](docs/README.md), in the same pull request.

The guides are plain Markdown and also become a website. Menu and search build themselves from the folders and the first
heading of each page. The links in the `README.md` of a folder set the order. Pages without a link there come last. To look at the site, with Node 22 or later:

```bash
cd docs
npm ci --ignore-scripts
npm run build
npm run preview
```

The build stops at links that lead nowhere, and so does the CI.
Keep every user-facing
text warm and plain, and give every switch its *What it does*, *Why turn it on or off* and *Server
impact* lines.
