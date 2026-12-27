# Merlin – Installation Guide

Merlin is a read-it-later app: save articles, read them in a clean interface, optionally have them read aloud via Piper TTS. It runs as a Nextcloud app or as a standalone server without Nextcloud ([below](#standalone-server)).

## Requirements

- **Nextcloud**: version 33–35
- **PHP**: 8.5–8.6 (extensions: `php-xml`, `php-mbstring`, `php-curl`, `php-json`)
- **Database**: MySQL/MariaDB, PostgreSQL, or SQLite

## Installation

Merlin is distributed via the Nextcloud App Store as a ready-built release package –
no Composer or npm steps required, the package already contains all dependencies and
the built frontend assets.

1. Open **Administration settings → Apps**
2. Search for **Merlin**
3. Click **Download and enable**

Alternatively via the command line, if the package has already been manually
extracted to `/path/to/nextcloud/apps/merlin`:

```bash
cd /path/to/nextcloud
php occ app:enable merlin
```

### Verify the installation

1. Reload the Nextcloud page
2. A **Merlin** icon should appear in the app menu
3. Open the app and add a first article

## Content filters (recommended)

Content filters clean up saved articles per website: they strip ads and navigation
before the article is extracted, and correct title, author, or date. About 60 filters
are bundled; administrators can add more under
**Administration settings → Merlin → Content filters**.

### Custom filters (admin and personal)

Custom filters live in the Nextcloud database (table `merlin_cfilter`), not in a
filesystem path – a `merlin.custom_filters_dir` entry in `config.php` is no longer
needed and can be removed if it's still present from an older version. There are two
levels:

* **Admin custom** (instance-wide, under Administration settings → Merlin →
  Content filters): applies to all users who don't have their own override.
* **Personal override** (under Settings → Merlin, for each logged-in user): private,
  visible only to that account, takes precedence over both the bundled and the admin
  filter.

Because both levels are part of the database, they're automatically included in
regular Nextcloud database backups – no separate directory backup needed. Each filter
can also be downloaded as XML in the admin UI and imported on another instance.

### Testing the merge logic

After changes to filter processing, a standalone script verifies the merging of
bundled and custom filters (needs neither Composer nor a running Nextcloud
environment, just PHP). It is not part of the App Store package; run it from a
checkout of the repository:

```bash
cd merlin-nextcloud
php core/tests/test-content-filter-merge.php
```

Exit code 0 means all checks passed.

## Standalone server

The same reader without Nextcloud: own accounts, login flow for the apps, API
tokens, admin settings, SQLite, and Merlin files (uploads from the iOS share
extension, stored in the data directory). Every release (tag `vX.Y.Z`) publishes a
Docker image and a tarball with the same version as the Nextcloud app.

### Docker (recommended)

```bash
docker run -d --name merlin -p 8080:8080 -v merlin-data:/data \
  -e MERLIN_BASE_URL=https://merlin.example.com \
  -e MERLIN_ADMIN_USER=admin -e MERLIN_ADMIN_EMAIL=admin@example.org \
  -e MERLIN_ADMIN_PASSWORD=change-me \
  ghcr.io/dexxes/merlin-standalone:latest
```

or with [`standalone/docker-compose.yml`](standalone/docker-compose.yml): copy
`standalone/.env.example` to `standalone/.env`, enter the admin password and the
SMTP account there, then run
`docker compose -f standalone/docker-compose.yml up -d`. The Compose file
publishes the port on `127.0.0.1` only. The
image (amd64 and arm64) contains nginx and PHP-FPM; database, log, uploaded
files (`/data/files`) and the instance secret live in the `/data` volume. Migrations run on every start, the
admin account is created on the first start, and the daily cleanup runs inside
the container. Put a reverse proxy with HTTPS in front and set
`MERLIN_BASE_URL` to the public address. Uploads of large videos go to
`/remote.php/dav/…`: allow large request bodies there in the proxy (nginx:
`client_max_body_size 0;` or a large limit). All variables are listed in
[standalone/README.md](standalone/README.md#docker).

To let only invited people sign up, set `MERLIN_INVITE_PASSWORDS`
(comma-separated, at least 8 characters each; with Compose in `standalone/.env`,
see `.env.example`). Registration then requires one of these passwords, an email
address and the confirmation link, so SMTP must be configured.

Updating: `docker pull` the new tag and recreate the container; the volume
stays.

### Tarball

`merlin-standalone-X.Y.Z.tar.gz` from the GitHub release contains the server
with all PHP dependencies and the built web interface:

```bash
tar -xzf merlin-standalone-X.Y.Z.tar.gz        # → merlin-standalone/
cd merlin-standalone
cp config/config.sample.php config/config.php  # set base_url and secret
bin/merlin migrate
bin/merlin create-admin --username=admin --email=admin@example.org
```

Point the web server's document root to `public/` (Apache uses
`public/.htaccess`; nginx needs `try_files $uri /index.php$is_args$args;` and
`.mjs` as `text/javascript`, see `standalone/docker/nginx.conf`). Use PHP-FPM,
so saving an article answers before the extraction. `data/` must be writable
by the web server; uploaded files go to `data/files/` (`files_path` in
`config.php`, keep it outside the document root). The apps upload over
`/remote.php/dav/…` like to Nextcloud: route those paths to `index.php` too,
without a body size limit (see the `^~ /remote.php/dav/` location in
`standalone/docker/nginx.conf`; Apache: `LimitRequestBody 0`). Thumbnails need
the PHP extension `gd` (`exif` for photo orientation). For the daily cleanup either keep
`'background_jobs' => 'web'` or set `'cron'` and add
`0 * * * * php /path/to/merlin-standalone/bin/merlin cron`.

### TTS in the standalone server

Same [TTS daemon](#tts-read-aloud-feature-optional) as below. Without Docker it is
used on `127.0.0.1:5051` of the machine that runs PHP (`tts_url` in
`config.php`). In Docker `127.0.0.1` is the merlin container itself: start
merlin-tts first, then add `standalone/docker-compose.tts.yml`, which joins its
network and sets `MERLIN_TTS_URL`:

```bash
docker compose -f standalone/docker-compose.yml -f standalone/docker-compose.tts.yml up -d
```

## TTS read-aloud feature (optional)

The audio read-aloud feature (used by the web app and by iOS/iPad) requires the TTS daemon from [Dexxes/merlin-tts](https://github.com/Dexxes/merlin-tts). It runs as a Docker container **on the same host as the Nextcloud server** and is not part of the App Store package, so it has to be set up separately.

```
iOS → GET /index.php/apps/merlin/api/articles/{id}/tts?lang=de
       → TtsController.php (load article, HTML→plaintext, expand German abbreviations)
       → POST http://127.0.0.1:5051/synthesize  (merlin-tts)
       → GET  http://127.0.0.1:5051/stream/{session_id}  (MP3 stream, relayed to iOS)
```

### Setting up the daemon

```bash
git clone https://github.com/Dexxes/merlin-tts
cd merlin-tts
docker compose up -d --build
curl http://127.0.0.1:5051/health
```

The port is published on `127.0.0.1:5051` only, because the daemon has no authentication. If Nextcloud itself runs in a container, `127.0.0.1` points to that container, so it needs host networking or a shared network namespace. Languages, voices and the Apache setting against buffered streams are described in the [merlin-tts README](https://github.com/Dexxes/merlin-tts#readme).

### Important: PHP-FPM timeout

If `request_terminate_timeout` is set in the PHP-FPM pool (Synology default: 30 s), the TTS stream will cut off after 30 seconds. This **cannot** be worked around in PHP code – set `request_terminate_timeout` to `0` in the FPM pool configuration and restart PHP-FPM.

### Important: request body size limit (HTTP 413 when saving an article)

The browser extensions send the rendered page HTML along with a page save,
which can be several MB. Merlin itself sets no limit, but the web server or a
reverse proxy in front of it may refuse the request with `413 Payload Too
Large` (nginx allows only 1 MB by default). The extensions then save the URL
only, so paywalled or JavaScript pages may arrive incomplete. To remove the
limit, set this in every layer and reload it:

| Layer | Setting |
|---|---|
| nginx (also as reverse proxy) | `client_max_body_size 0;` |
| Apache | `LimitRequestBody 0` |
| ModSecurity, if active | raise `SecRequestBodyLimit` and `SecRequestBodyNoFilesLimit` |
| PHP (`php.ini`) | `post_max_size = 0`, and a generous `memory_limit` |
| Nextcloud Docker image | `APACHE_BODY_LIMIT=0` |

## Next steps

1. **Add your first article**: click "Add article" and paste a URL
2. **Configure RSS feeds**: set up feeds for automatic article import
3. **Adjust settings**: customize reading settings in the settings panel
4. **Set up the browser extension**: use the Pocket-compatible API for the Firefox/Chrome extension

## Troubleshooting

### App doesn't appear after activation
- Clear the browser cache
- Run `php occ maintenance:repair`
- Check the Nextcloud log: `tail -f /path/to/nextcloud/data/nextcloud.log`

### PHP errors
- Check the PHP version (8.5–8.6): `php --version`
- Check required extensions: `php-xml`, `php-mbstring`, `php-curl`, `php-json`

### Database errors
- Run migrations manually: `php occ migrations:execute merlin`
- Check database permissions

### TTS doesn't work / cuts off after 30 s
- Is the daemon running? `docker compose ps` in the merlin-tts folder, logs with `docker compose logs merlin-tts`
- Is it reachable from the host? `curl http://127.0.0.1:5051/health`
- Set `request_terminate_timeout` to `0` in the PHP-FPM pool config (see above)

---

**Need more help?** See [README.md](README.md) and `Structure.md` in this directory.
