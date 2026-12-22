<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Operations guide

This guide is for the people who run the servers. Teachers and course managers do not need it; the
setup wizard and the course AI settings page cover their side.

## 1. Choose a hardware profile

The setup wizard offers four profiles. Each sets the chat, embedding and vision models and sensible
limits. You can change any value afterwards.

| Profile | Typical server | Chat model | Embeddings | Vision |
|---|---|---|---|---|
| Tiny | 4 CPU cores, 8 GB RAM, shared with Moodle | `qwen2.5:1.5b` | `nomic-embed-text` | none |
| Small | 4 to 8 cores, 16 GB RAM | `qwen2.5:3b` | `nomic-embed-text` | `moondream` |
| Standard | 8 cores, 32 GB RAM | `qwen2.5:7b` | `nomic-embed-text` | `qwen2.5vl:7b` |
| GPU | Any server with an 8 GB+ GPU | `qwen2.5:14b` | `bge-m3` | `qwen2.5vl:7b` |

On CPU-only servers, answers take a few seconds to start and then stream word by word. Heavy work
(indexing, quiz generation, alt text for many images) runs in background tasks, so pages never wait
for it.

Vectors of different embedding models cannot be compared, so another embedding model needs a new index.
The plugin prepares it in the background while the assistant keeps using the current model and index, and
switches when the new index is complete. Until the old index is deleted a few minutes later, both need disk
space. If the AI server stops answering, the work pauses and tries again every five minutes.

### Model Manager

**Site administration > Plugins > Local plugins > Private AI > Model Manager** lists the models on the main AI
server and on every additional Ollama connection. You can download, remove and choose models there. Each
suggestion shows its size, the memory it needs and its licence. Check the licence before you use a model
commercially: `qwen2.5:3b` of the profile *Small*, for example, is licensed for research only.

Downloads need a running cron. They continue when you close the page, and a download that was stopped goes on
where it ended. The AI server downloads the models itself, so it needs access to the Ollama library.

## 2. Install the AI server (Ollama)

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

## 3. Let Moodle reach the AI server

Moodle blocks requests to local and private addresses by default. Private AI respects that setting
and the health check tells you when it is in the way.

The step **AI server** of the setup assistant shows the exact change that is needed, makes it after one
confirmation and can undo it. Only the address and port of the AI server are opened: `127.0.0.0/8`, for
example, is replaced by the ranges around `127.0.0.1`. The change appears in the report *Config changes*.
If `config.php` fixes these settings, change them there.

While it looks for AI servers, the assistant checks a fixed list of local addresses (ports 11434, 8000 and
8080 on this server, on `host.docker.internal`, `ollama` and `172.17.0.1`). At an address Moodle blocks it
only checks whether something accepts a connection and sends nothing.

To do it by hand, on **Site administration > General > Security > HTTP security**:

- remove the entry that covers your AI server from **cURL blocked hosts list** (for example
  `127.0.0.0/8` and `localhost`, or `10.0.0.0/8`), and
- add the AI server port (Ollama: `11434`) to **cURL allowed ports list**.

Private AI adds its own guard on top: connections may only use localhost, `host.docker.internal` and
private network ranges, unless the admin ticks **Allow a server outside this network** on that
connection. Remote connections are labelled as such everywhere they appear.

## 4. Install the plugins

See the README. After the upgrade, run the setup wizard on **Site administration > Plugins > Local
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

## 5. Streaming answers through the web server

Answers stream from `local/privateai/stream.php` as server-sent events. Proxies and compression
buffer them unless told otherwise. The last step of the setup assistant tests this. If something holds
the answer back, the browser asks for the text so far once per second instead, so answers still appear
while they are written. That costs one small request per second and reader; the settings below avoid it.
Run the test again after changing them.

With polling, the text of an answer stays in Moodle's application cache until the browser has read it, for
ten minutes at most. On a cluster this cache has to be shared by all web servers, as Moodle recommends.

Nginx:

```nginx
location = /local/privateai/stream.php {
    include snippets/fastcgi-php.conf;
    fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    fastcgi_buffering off;
    fastcgi_request_buffering off;
    gzip off;
    fastcgi_read_timeout 300s;
    fastcgi_send_timeout 300s;
}
```

Apache:

```apache
<Location "/local/privateai/stream.php">
    SetEnv no-gzip 1
    ProxyTimeout 300
</Location>
```

The setting **How answers arrive** in the Settings Studio (section **Connect**) shows the result and changes it by hand.

## 6. Where the index lives

| Store | When to use |
|---|---|
| Moodle database (default) | Any database, any size up to roughly 200,000 chunks. Nothing to install. |
| PostgreSQL with pgvector | Large sites. Vectors live in a separate database with an HNSW index; search is one SQL statement. |

pgvector setup:

```bash
sudo apt-get install -y postgresql-17-pgvector
sudo -u postgres psql <<'SQL'
CREATE USER moodle_vec WITH PASSWORD 'choose-a-strong-password';
CREATE DATABASE moodle_vectors OWNER moodle_vec ENCODING 'UTF8';
\c moodle_vectors
CREATE EXTENSION IF NOT EXISTS vector;
SQL
```

Then pick **PostgreSQL with pgvector** in the Settings Studio, section **Storage**, and enter the connection details.
The password is stored encrypted. The plugin creates its table and indexes on first use.

Maintenance:

```sql
-- Table and index names carry your Moodle table prefix (mdl_ by default). After the first change of the search
-- model they also end in _g and a number, for example mdl_local_privateai_chunks_g1.
VACUUM ANALYZE mdl_local_privateai_chunks;
REINDEX INDEX CONCURRENTLY mdl_privateai_vec_hnsw_idx;
```

## 7. Clusters

Indexing and background jobs can be pinned to dedicated worker nodes. Enter their host names in
**Worker servers** in the Settings Studio, section **Operations**. Tasks that start on another node hand themselves back
to the queue instead of running there, so front-end nodes stay free for users.

Every server that runs cron reports a heartbeat with the index task, every 30 minutes. Mission Control
lists them; a server that has not reported for 65 minutes is marked "Needs a look", and servers that
have been silent for 30 days are forgotten.

## 8. Backups

The index can always be rebuilt from Moodle content, so backing it up is optional. Course AI settings,
knowledge connections and client policies are in the Moodle database and covered by your normal
database backup. Course backups include the course and activity AI settings, and conversations when
user data is included.

For an external pgvector database, a nightly dump is enough:

```bash
0 3 * * * postgres pg_dump -Fc -d moodle_vectors -f /var/backups/postgres/moodle_vectors_$(date +\%F).dump && find /var/backups/postgres/ -name "moodle_vectors_*.dump" -mtime +7 -delete
```

## 9. Monitoring

- **Private AI > Mission Control** is the home of every Private AI admin page. It shows the next
  recommended action, a live topology (people, queue, AI servers with typical and slowest response times
  and error rates over the last hour, and the cron servers that reported in the last 30 days), the safety
  controls, the gap radar and the health checks. Each gap has a button: index missing or changed courses,
  read PDF files again, build a new index, download missing models or run a full index pass at 02:00.
  The old dashboard address leads here. Viewing needs `local/privateai:missioncontrol`; the gap radar,
  health checks and index need `local/privateai:manage`.
- Every Private AI admin page shows the same navigation, the work still running (index builds and model
  downloads) and a "Where to go next" block.
- **Private AI > Background jobs**: every queued, running, finished and failed job.
- **Private AI > X-ray**: the stages of every request, see section 11.
- `cli/check.php --json` for your monitoring system.
- All admin and teacher actions are in the standard Moodle logs.

## 10. Pause AI or lock it for exams

Open **Site administration > Plugins > Local plugins > Private AI > Safety controls**. Managers can use
the page (`local/privateai:breakers`). Changes apply from the next request; an answer that is already
being written finishes first.

| Control | Stops | Keeps running |
|---|---|---|
| **Pause all AI** | Every AI feature for everyone, indexing and background jobs | The tests in the setup assistant, so you can check a repair |
| **Exam lockdown** | Every AI feature for people | Indexing |
| **Grounded answers only** | Answers without a source in the course | Everything else |

- Set an end time, and nobody has to remember to switch the control off.
- **Exam lockdown** covers the whole site, or the course categories you choose between the start and
  end time. With categories, anyone who has an open quiz attempt in one of them is locked in all their
  courses until they submit, also before the start time.
- By default the lockdown includes teachers. Tick **Teachers keep AI** if they should go on preparing
  material in the courses they teach.
- Learners see why AI is resting and when it returns. Teachers and administrators see a notice with your
  reason above the content of every page.
- Jobs that people started wait and run afterwards.

## 11. Find out what happened to a request

Open **Site administration > Plugins > Local plugins > Private AI > X-ray**. Managers can use the page
(`local/privateai:missioncontrol`).

- **Requests** lists every AI request with its result and duration. *Refused* means a rule said no, as
  intended, for example a limit or the exam lockdown. *Failed* means something is broken. Open a request
  to see which stage took the time or stopped it, and what to do.
- **Replay sandbox** asks a question the way a chosen person would. Their courses, permissions and limits
  apply, and nothing is added to their conversation or usage. Testing as someone else also needs
  `moodle/user:loginas`, because the answer can contain anything that person may see. The Moodle log
  records who was tested, without the question.
- **Diagnostic file** creates a zip for a support request or a public issue. Private settings appear only
  as set or empty.

Traces never contain a question, a source or an answer. They are deleted together with the usage
statistics (**Keep usage statistics for**).

## 12. Privacy filter

Open **Site administration > Plugins > Local plugins > Private AI > Settings Studio** and
choose **Privacy and safety**.

The filter is on by default and in every preset. Before a question, its course material, the conversation
and the results of live tools reach a model, it replaces e-mail addresses, phone numbers, ids and the full
and family names of the asker and of the people enrolled in the course with placeholders such as
`[PERSON_1]`. The answer shows the real details again, only to the person who asked. First names on their
own are kept, because many are also ordinary words.

- **Id formats** take examples, not patterns: `S1234567` means one capital letter and seven digits,
  `AB-12-345` two capital letters, a dash, two digits, a dash and three digits. Use made-up examples.
- X-ray shows a *Privacy filter* stage with the number of details replaced, never the details themselves.
  Mission Control shows the same in the *Scrubber* box.

## 13. Night-Shift

Switch on **Night-Shift** in the Settings Studio, section **Operations**, and choose a window in the site's time zone (22:00 to 06:00 by
default; the window may run past midnight). Full index passes, new search indexes after a model change,
text recognition and jobs that other Private AI plugins mark as heavy then wait for the window. The regular
index run every 30 minutes and model downloads you start yourself are not held back.

Mission Control shows how much work waits in the *Queue* box, and the gap radar has a **Run now** button.
It lets heavy work run until the window opens again.

## 14. Text recognition for scans

Scanned PDFs and photos of worksheets have no text layer, so they cannot be searched. Add a text
recognition connection under **Connections > Text recognition (OCR)**. Each file is read once, also when
it is used in several courses, and indexed with the next run of its activity.

**Tesseract worker (recommended).** A small HTTP service next to the AI server. Moodle sends the file as
the request body with its mime type and the languages in the query string (`?lang=eng+deu`), with an
optional `Authorization: Bearer` key. The worker answers with JSON `{"text": "...", "pages": 3}` or plain
text. Any service that does this works; it must be on your own network unless you allow a remote host for
the connection. A minimal worker needs `tesseract-ocr`, the language packs and `poppler-utils` (to turn
PDF pages into pictures).

**Image model of Private AI.** Needs no extra server: every page goes to the vision model of the hub. It
is much slower and is limited to a number of pages per file. PDFs need `pdftoppm` (from
`poppler-utils`, found next to `pdftotext`) or the PHP Imagick extension.

The gap radar lists PDFs without readable text and offers to have them read. The Connections page shows
how many files were read, are waiting or could not be read.

## 15. Change settings safely

**Private AI > Settings Studio** holds every setting of the hub. It needs `moodle/site:config`.

- The sections follow the way of a request, from the AI server to the storage of the index.
- Change as much as you like, also across sections, then choose **Review and save**. The list shows every
  change with its old and new value, serious ones first. If one value is not valid, nothing is saved.
- **Serious** settings touch privacy, stored data or the connection everything depends on. Switching the
  privacy filter off, indexing hidden material or grades, and changing the place or database server of the
  search index also need a tick at **I understand**.
- Allowing a server outside your network is not a setting of the site but of each connection, on the page
  **Connections**.
- Choose **I have looked through this section** when you are done with one. The mark counts for the whole
  site. When an update adds a setting to the section, it is marked as new, and Mission Control points to it
  once nothing more urgent is open.
- Values fixed in `config.php` are shown but cannot be changed. Every change is in the Moodle config log
  (**Site administration > Reports > Config changes**).

## 16. Try everything and compare models

Open **Site administration > Plugins > Local plugins > Private AI > Model tests**.

**Demo course.** *Create the demo course* makes a hidden course about the water cycle in your language, as far as the
plugin is translated. Learners cannot see it. The assistant can answer from it after the next background run. *Remove
the demo course* deletes it with everything in it, like any other course. You need permission to create courses.

**Test questions.** Teachers open *Test questions for AI* in the settings menu of their course. Five to ten questions
that the material answers clearly are a good start. If one activity holds the answer, name it: a good answer then has
to cite it. A course can have at most 50 questions.

**Test runs.** Choose a course and a model, and start a run. It asks every question in the background and never changes
the model learners use. Download a model in the Model Manager first if you want to compare it.

| Column | Meaning |
|---|---|
| Grounded | Share of sentences whose words mostly appear in the material the model received |
| Citations | Share of citations that exist and fit their sentence; 0 if the named activity was not cited |
| Seconds per answer | Average time, including the time to load the model |

- Only runs with the same questions are compared. If you change a question, start new runs.
- The scores compare words, not meaning. An answer that only repeats the question can score high, and an answer in
  another language than the material scores low.
- Material that is personal or belongs to a group is never used in a run.
- Runs wait while all AI is paused. The exam lockdown does not stop them.
- Runs are deleted together with the usage records, after the time set in the Settings Studio.
