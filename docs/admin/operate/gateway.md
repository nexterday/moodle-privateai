<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Let other programs use the AI server

The plugin `tool_privateai_gateway` gives other programs of your institution, such as a library search or a research script, an address
that works like the one of OpenAI. The privacy filter, a pause of all AI, the choice of the AI server and the usage report of Private AI
apply to them too. The gateway is off after the installation.

**Whoever has a key can ask the model anything.** Moodle sees the program and never the person: limits per person, course settings and
the lock during a quiz do not apply. Give keys to programs with a responsible person, never to learners.

**The privacy filter does not recognise names of people here.** It knows names only from courses, and a program belongs to none. It
replaces e-mail addresses, phone numbers and the id formats you have set. So be careful when your AI server is outside your network.

## Switch it on

1. Set up HTTPS for the site, if it has none. Without it, anybody on the way can read keys and texts.
2. Open **Site administration > Plugins > Admin tools > Campus gateway** and choose **Switch on the gateway**. Only administrators can.
3. Choose **Add a key**, name the program and the responsible person, and set the limits.
4. Copy the key now. It is shown only once, and the site keeps no copy.

One key for each program lets you see and stop each one alone.

## What a program needs

The page shows the address, which ends in `/admin/tool/privateai_gateway/api.php/v1`. The models are called `campus-chat` and
`campus-embed`. Which model answers is your choice in Private AI, so programs need no change when you
[change the model](model-change.md).

```bash
curl https://moodle.example.org/admin/tool/privateai_gateway/api.php/v1/chat/completions \
  -H "Authorization: Bearer YOUR-KEY" -H "Content-Type: application/json" \
  -d '{"model": "campus-chat", "messages": [{"role": "user", "content": "Explain tides in two sentences."}]}'
```

| Request | Purpose |
| :--- | :--- |
| `GET /v1/models` | The models the key may use |
| `POST /v1/chat/completions` | Texts, also in pieces (`"stream": true`), with tools and structured answers |
| `POST /v1/embeddings` | Vectors for a search by meaning |

Pictures, sound and files are not accepted.

## Limits of a key

| Setting | Effect |
| :--- | :--- |
| **Requests per day**, **Tokens per day** | The program waits until midnight after that. Tokens are counted after an answer, so the last requests can go a little over |
| **Requests at the same time** | Each one keeps a process of the web server busy that people using Moodle then lack. Choose a low number |
| **Valid until** | One year if you change nothing |
| **Allowed addresses** | A leaked key is useless elsewhere when this is set |
| **Rest during an exam lockdown** | On by default. If you switch it off, learners could reach the model through that program during an exam |

A program over a limit gets the status 429, one with a wrong key 401.

## What is stored

A hash of each key, its settings, and numbers for each day: requests, refusals and tokens. No text and no person. X-ray and the usage page
show the requests as those of the gateway.

## If it does not work

- **401 although the key is right:** some web servers do not pass on the header `Authorization`. With Apache and PHP-FPM, set
  `CGIPassAuth On` for the Moodle folder.
- **404 for every address:** the web server must allow a path after `.php`. Moodle needs the same setting for its files (*slash
  arguments*).
