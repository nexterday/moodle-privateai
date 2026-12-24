<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Install the plugins

1. **Start Your Local AI Engine:**
   Install Ollama from [ollama.com](https://ollama.com) on the Moodle server and start it. The setup assistant looks for it and offers to download the models. For another machine, another AI server or fine tuning, see [Install Ollama](../admin/server/ollama.md).
2. **Allow Local Connection in Moodle HTTP Security:**
   Nothing to do by hand: the setup assistant shows the exact change to Moodle's HTTP security settings and makes it after you confirm. To do it yourself, see [Let Moodle reach the server](../admin/server/connection.md).
3. **Install the Plugins:**
   With the [install script](#install-all-plugins-at-once) in one step, with [Composer](#install-with-composer), or by hand: copy the plugin folders into your Moodle directory (or upload the release `.zip` files via the Moodle Plugin Installer, `local_privateai` first) and run **Site administration > Notifications** (or `php admin/cli/upgrade.php`).
4. **Run the Setup Assistant:**
   Open **Site administration > Plugins > Local plugins > Private AI > Setup assistant** and follow the six guided steps.
5. **Build Your First Course Index:**
   The setup assistant's last step starts indexing in the background. Sysadmins who prefer a terminal can run `php local/privateai/cli/index.php --all`.

Optional: enable the provider on **Site administration > General > AI > AI providers**, the [study buttons](../admin/operate/study-buttons.md) on **AI placements** next to it, the filter on **Manage filters**, the editor buttons on **Manage TinyMCE editor plugins**, the [welcome block](../admin/operate/welcome-block.md) on the default dashboard, the [Moodle App](../admin/operate/moodle-app.md), and the [campus gateway](../admin/operate/gateway.md) for other programs.

## Requirements

* Moodle 4.5 LTS to 5.3. The AI provider, the study buttons, `local_aivideo` and `tiny_aivideo` need Moodle 5.0 or later.
* PHP and database as required by your Moodle version (PostgreSQL, MariaDB or MySQL).
* An AI server on your own machine or network: [Ollama](https://ollama.com), or any OpenAI-compatible server (vLLM, LocalAI, llama.cpp server, an institutional AI centre).
* Optional: a media worker with the OpenAI audio API for transcripts and voices, the [Private AI Engine](https://github.com/nexterday/privateai-engine) for exam questions, feedback drafts, simulations, videos, chapters, speaking practice, course plans and new concept maps, and ComfyUI for film clips, see [Audio and video](../admin/media/README.md).
* Optional: `pdftotext` (poppler-utils) for better PDF extraction.

## Install all plugins at once

For administrators with access to the command line of the server. The script puts every plugin into its folder and starts Moodle's upgrade.

1. **Back up the database and the code.** The script makes no backup of the database.
2. Download `privateai-install.php` of the newest [release](https://github.com/nexterday/moodle-privateai/releases) to the server, into a folder **outside** of Moodle.
3. Look at what it would do. This changes nothing:

```bash
sudo php privateai-install.php --moodle=/var/www/moodle --dry-run
```

4. Run it. It asks which plugins you want, shows the plan and asks again before it changes something:

```bash
sudo php privateai-install.php --moodle=/var/www/moodle
```

What it does:

* It finds the right folders, also `public/` of Moodle 5.1 and later, and leaves out plugins that need a newer Moodle. On Moodle 4.5 these are four.
* It downloads the zip of its own release and compares the checksum. This finds a damaged or wrong file. It is no protection if somebody takes over the page of the project.
* It moves replaced plugin folders to `privateai-backup` in the home folder of the user who runs it. When copying fails, it puts everything back.
* It starts Moodle's upgrade as the user of the web server. **The upgrade also installs everything else that waits for one.**
* It stops at folders that are links or Git checkouts, and when a plugin on the site is newer.

| Option | Use |
| --- | --- |
| `--plugins=all` or `--plugins=mod_aisimulator,tiny_privateai` | Choose without questions. Plugins they need, and those already installed, are included |
| `--zip=FILE` | For a server without internet: the suite zip of the same release |
| `--user=NAME` | User of the web server, if the script does not find it |
| `--backup=DIR` | Another folder for replaced plugins |
| `--no-upgrade` | Only copy the files |
| `--yes` | Do not ask, for automation |

**To update,** download the script of the new release and run it the same way. If PHP does not look for changed files (`opcache.validate_timestamps=0`), restart it afterwards. With several web servers, run the script with `--no-upgrade` on each of them and the upgrade once.

## Install with Composer

For sites that are managed with Composer, such as a project made from [`moodle/seed`](https://github.com/moodle/seed) (Moodle 5.1 and later). [Moodle's own installer](https://github.com/moodle/composer-installer) puts the plugins into their folders. In the folder of the project:

```bash
composer require moodle/composer-installer
composer config repositories.privateai '{"type": "composer", "url": "https://nexterday.github.io/moodle-privateai", "only": ["nexterday/*"]}'
composer config minimum-stability beta
composer config prefer-stable true
composer require nexterday/moodle-privateai-suite
```

Then run Moodle's upgrade. The two settings about stability are needed as long as the releases are previews.

* `nexterday/moodle-privateai-suite` holds all plugins and needs Moodle 5.0 or later. To choose, or on Moodle 4.5, require single plugins, for example `nexterday/moodle-mod_aisimulator`. The names are `nexterday/moodle-` and the component. The main plugin comes by itself.
* To update, run `composer update "nexterday/*"` and Moodle's upgrade.
* Use either Composer or the install script on a site, not both.

## Finish the setup

After the upgrade, run the setup wizard on **Site administration > Plugins > Local
plugins > Private AI > Setup assistant**. It checks the connection, the models, the index and the permissions,
and ends with a health check.

Command line equivalents:

```bash
sudo -u www-data php admin/cli/upgrade.php --non-interactive
sudo -u www-data php local/privateai/cli/check.php            # exit code 0 ok, 1 warnings, 2 errors
sudo -u www-data php local/privateai/cli/check.php --json     # for monitoring
sudo -u www-data php local/privateai/cli/index.php --all      # build the whole index now
sudo -u www-data php local/privateai/cli/index.php --course=42
sudo -u www-data php local/privateai/cli/index.php --sync     # pull knowledge connections now
```

On Moodle 5.1 and later the scripts of the plugin are under `public/`, for example `public/local/privateai/cli/check.php`. `admin/cli/upgrade.php` stays where it is.

## Uninstall

Uninstall the optional plugins first, then `local_privateai`, on **Site administration > Plugins > Plugins overview**. All tables, settings, files and the index are removed. An external pgvector database is left untouched.
