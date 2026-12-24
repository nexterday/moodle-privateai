<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Install Ollama

```bash
sudo apt-get update && sudo apt-get install -y poppler-utils curl
curl -fsSL https://ollama.com/install.sh | sh

sudo mkdir -p /etc/systemd/system/ollama.service.d
sudo tee /etc/systemd/system/ollama.service.d/override.conf > /dev/null <<'EOF'
[Service]
Environment="OLLAMA_HOST=127.0.0.1:11434"
Environment="OLLAMA_NUM_THREADS=6"
Environment="OLLAMA_MAX_LOADED_MODELS=2"
Environment="OLLAMA_KEEP_ALIVE=30m"
Environment="OLLAMA_NUM_PARALLEL=2"
EOF

sudo systemctl daemon-reload && sudo systemctl enable --now ollama
```

Set `OLLAMA_NUM_THREADS` to the number of physical cores you can spare, leaving at least two for the
web server and database. You do not need to pull models by hand: the wizard's model step shows what
is installed and can download the models of the chosen profile, and the Model Manager offers more.

If Ollama runs on another machine in your network, bind it to that machine's private address
(`OLLAMA_HOST=10.0.0.20:11434`) and firewall the port so only the Moodle servers can reach it.
