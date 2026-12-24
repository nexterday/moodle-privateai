<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Where the index lives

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
The password is stored encrypted and never shown again. **Versions before 3.0.0 stored it as plain text, so change it once after the update:** older backups still hold it. Give this database user no other rights. The plugin creates its table and indexes on first use.

Maintenance:

```sql
-- Table and index names carry your Moodle table prefix (mdl_ by default). After the first change of the search
-- model they also end in _g and a number, for example mdl_local_privateai_chunks_g1.
VACUUM ANALYZE mdl_local_privateai_chunks;
REINDEX INDEX CONCURRENTLY mdl_privateai_vec_hnsw_idx;
```
