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
   Copy the plugin folders into your Moodle directory (or upload the release `.zip` files via the Moodle Plugin Installer) and run **Site administration > Notifications** (or `php admin/cli/upgrade.php`).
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

On Moodle 5.1 and later the scripts live under `public/`.

## Uninstall

Uninstall the optional plugins first, then `local_privateai`, on **Site administration > Plugins > Plugins overview**. All tables, settings, files and the index are removed. An external pgvector database is left untouched.
