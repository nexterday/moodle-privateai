<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Streaming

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
