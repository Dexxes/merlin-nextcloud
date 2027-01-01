# Changelog

All notable changes to Merlin are documented here. Format based on
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), versioning based on
[SemVer](https://semver.org/).

## [Unreleased]

### Added
- Reading statistics: places are shown on an OpenStreetMap map (Leaflet).
- Reading statistics (web app and `/api/stats`): websites, times of day, waiting times,
  measured reading time and, optionally per device, precise places. Recording can be
  switched off; statistics survive the deletion of an article without its title and address.

### Fixed
- The search bars for articles and tags look the same and no longer get a second
  box inside them in Nextcloud.
- The web app follows the chosen reading mode everywhere (card list, settings,
  dialogs, menus, comments), also in Nextcloud. Sepia counts as light. With
  "System" the reader follows the Nextcloud theme instead of the operating system.
- When an image and the first paragraph share one `<p>` (WordPress), saving an
  article no longer drops the paragraph.
- Embedded TikTok videos inside articles are kept.
- Emphasised text (often quotes) is no longer grey in the Nextcloud reader.
- Videos and audio with a cover no longer show the cover a second time below
  the player (web app).
- Content filter for aol.com (no share bar, byline block, ads or related-link
  list in the text).
- Content filters for bbc.com (caption, credit, authors, no page clutter) and
  raptastisch.net (teaser).
- Content filter for dietagespresse.com (no reading-time line or fake video
  player in the text).

### Changed
- Image credits in the web reader are set apart from the caption (italic and
  faded, like in the apps); the caption itself is now upright.

### Added
- Import and export for Matter (experimental), Readwise Reader, Raindrop.io and Pinboard.
- Import from Wallabag (JSON, with highlights and notes) and Instapaper (CSV) and
  export to both, in the web settings under “Import/Export”. Each service is one
  class in `core/src/Transfer/Format/`.
- New menu entry “Merlin apps and extensions” in the article list with links to the other Merlin platforms.
- Print view for the reader and public share links: the whole article on white
  paper, without toolbars, plus a “Print” entry in the reader’s share menu. Before,
  only the first page was printed.

### Changed
- Revised German and English UI texts: typos, clearer wording and consistent
  terms (“URL”, “Log in”, “Markierung”). The paywall heading in the settings is
  now translated.
- The public link dialog, the public article page and a few further texts of
  the web app are now available in German.

### Added
- Paywall subscriptions can be shared with other accounts of the same server, by
  username or email address. Recipients use the login when saving articles but
  never see username or password. Administrators can turn sharing off.
  Session cookies are now only sent over HTTPS, and a failed login is retried
  automatically only after 30 minutes.
- [standalone] On the account page users can change their password (other
  browser sessions end, app tokens on request) and delete their account with
  everything in it. The last active administrator cannot delete themselves.
- `GET /api/articles/{id}/tts?download=1` streams the audio of the whole article
  for offline listening in the apps and ends with a marker, so the app can tell
  that it is complete. The server does not keep any audio.
- [standalone] The address of the TTS daemon is configurable (`MERLIN_TTS_URL`,
  `tts_url`); optional lines in `standalone/docker-compose.yml` connect the
  container to merlin-tts.

### Security
- [standalone] Parallel requests no longer get past the brute-force delay, and
  a login name is limited to 10 failed passwords per hour across all addresses.
  Failed logins answer with status 401. IPv6 addresses are counted per /64.
- [standalone] Without a login, requests are limited to 1 MB (report inbox:
  30 MB, also with a trailing slash), and protected routes no longer read the
  body before checking the login.
- [standalone] A password reset invalidates all other reset links.
- [standalone] Other websites can no longer sign the browser in (login CSRF).
- [standalone] The login flow page shows which address started the connection
  and how long ago (migration `013_login_flow_client_address.sql`).
- The report inbox accepts at most 40 reports per day and address instead of
  30 per hour, so new instance IDs no longer get around the limit.

### Fixed
- [standalone] IDs of deleted accounts are no longer given to new accounts
  (migration `012_user_ids.sql`); a browser session of a deleted account could
  end up in the new one. Deleting an account now removes its files at once.
- [standalone] A deactivated administrator no longer counts when protecting the
  last administrator.
- [standalone] Without a language choice of their own, visitors whose browser
  asks for neither German nor English now get English instead of German.
  Confirmation, sign-up notice and password reset e-mails follow the browser
  language (they were always German), and so do the texts of file entries.
- Tagesspiegel Plus login works again (the login page moved and the CSRF header
  was rejected with HTTP 419).
- [standalone] PHP warnings are no longer written into API responses. A failed
  paywall login was reported as "Connected", or blocked by ModSecurity with 403.

### Changed
- [standalone] New user names allow up to 64 letters, digits, spaces and
  `. _ - @` (a colon broke the sign-in of the apps) and must differ in more than
  upper and lower case. Existing accounts are unchanged.
- [nextcloud] New monochrome icon (dog above an open book) in the app menu.
- [standalone] The Docker image no longer limits the request body size (page
  HTML sent by the browser extensions, previously 64 MB). INSTALLATION.md
  explains how to remove the limit in nginx, Apache, ModSecurity and PHP.
- Sidebar: the media type tabs use the underline style of the settings tabs,
  with icons and the name on the active tab only; "Add article" is a flat
  button; lines separate the views from the tags and
  the tags from the footer; the current entry is marked
  by the theme colour instead of a filled row, and counters have no bubble. Tag
  buttons only show on hover (always on touch screens). The same
  spacing everywhere in the sidebar, in Nextcloud and standalone. The
  sidebar takes the colours of the reading mode (light, dark, sepia), in
  standalone the card view too.
- The settings are grouped in tabs (reading, library, reminders, paywall, about).
- [nextcloud] The administration settings are one page with tabs for retention,
  reporting and content filters, like on the standalone server.
- Reports are handled by Merlin itself; the external merlin-reports backend and
  its URL are gone. Each instance has a random ID; forwarded reports are queued
  (at most 10 per hour), and the receiving admin can delete all reports of an
  instance or block it. By default they go to the Merlin developers (only address
  and comment, no account, no token); an admin can handle them locally instead,
  in Administration → Reporting, and on merlin.dexxes.de also accept reports from
  other instances. The report dialog says who gets the report and what is sent. A read
  token gives scripts read-only access (`GET /api/reports`). Old reports are
  not taken over. iOS and Android need new builds.
- Sidebar menu at the bottom: reminders, content filters, administration
  (admins only), settings, account (standalone only), log out. The Nextcloud app
  now shows content filters, administration and log out there too.
- [standalone] New sign-in pages with the Merlin logo (sign-in, registration,
  password reset, app sign-in), light and dark, with a button to show the
  password.
- [standalone] Administration is one view of the web app with the tabs users,
  retention and content filters. `/admin` and `/settings/admin` both open it.
- [standalone] The account page is now part of the web app, in the same design
  as the settings: profile, one entry per app token with copy buttons for new
  tokens, sign-in details for the apps and the language switch. It needs the
  built frontend (`npm run build:standalone`), like the reading list.
- [standalone] `docker-compose.yml`: passwords and SMTP settings come from
  `standalone/.env` (template `.env.example`), mail variables are no longer
  commented out, and the port is published on `127.0.0.1` only. Existing
  setups that use the new file need a `.env` and, without a reverse proxy on the
  same host, their own port mapping.

### Fixed
- kuketz-blog.de: new content filter with donation link, author box, image
  captions and info boxes.
- [standalone] Signing in no longer needs a hard reload: the service worker turned
  form posts into GET requests, so sign-in did nothing and no error message showed.
- [standalone] Revoked API tokens no longer stay in the list on the account
  page.
- `POST /api/articles` uses `title`, `html` and `author` when they are sent, so
  pages saved by the browser extensions on the standalone server are taken
  from the browser instead of being fetched again.

### Added
- [standalone] An optional line in `standalone/docker-compose.yml` mounts the
  content filters of the checkout into the container, so `git pull` updates them
  without a new image.
- monde-diplomatique.de: new content filter with title, author, date, lead
  image with caption and credit, read-aloud audio and subscription link; page
  header, player label and subscription banner are removed.
- [standalone] Invitation passwords (`invite_passwords`, Docker:
  `MERLIN_INVITE_PASSWORDS`, e.g. from `standalone/.env`): when set, only people
  who know one of them can register, whether or not open self-registration is
  allowed. The email confirmation link stays mandatory.
- Unsupported sites are reported while adding: `GET /api/unsupported-sites`
  lists the domains of `content-filters/$unsupported.xml`, and clients no
  longer send an add request for them unless they send the page's HTML.
- The web app reads articles aloud (Nextcloud and standalone): "Read aloud" in
  the reader menu, with a player for pause, progress and stop that stays while
  you browse the list. Uses the same merlin-tts service as the iOS app.
- Read aloud from a chosen place: the TTS endpoint accepts `from` (article
  text starting there) and `pos` (rough position, 0 to 1). The apps use it for
  "Read from here" on a selected word.
- Reminders can be dismissed: `DELETE /api/articles/{id}/reminder?remindAt=…`
  removes exactly that reminder for all devices. Due reminders stay on the
  "Reminders" page for one hour with "Open" and "Dismiss"; after that hour the
  server no longer lists them.
- Article reminders are stored on the server and shared by all devices:
  `GET /api/reminders`, `PUT` and `DELETE /api/articles/{id}/reminder`,
  capability `reminders`. The web app sets and removes them, lists them on a
  "Reminders" page in the sidebar (it does not
  notify itself), and the times of the quick choices are settings. Needs the
  database migration.
- Substack publications on their own domain are recognised from the page itself
  (`content-filters/$platforms.xml`) and get the Substack filter, on top of the
  domain's own rules. The filter now removes subscribe boxes and subscribe and
  share buttons, takes the subtitle as teaser and adds photo and bio of every
  author.
- WordPress sites are recognised the same way. Captions of the classic editor
  stay with their image, and Jetpack share bars, related posts and subscribe
  boxes are removed.
- Medium, beehiiv and Ghost publications on their own domain are recognised
  too. New filter for Ghost: signup boxes, subscribe and share buttons and the
  player controls are removed.
- The support box links to the subscribe page of Substack, beehiiv and Ghost
  publications, also on their own domain. Articles saved earlier need to be
  fetched again. Needs the database migration.
- ARD Sounds players embedded in ard.de articles are replaced by Merlin's own
  player, with the episode cover as poster and the episode title as caption.
- Every player in the middle of an article remembers its own playback position,
  synced across devices: `PUT …/media-position` accepts `media` (the file's
  URL), articles carry `inlineMediaPositions`. Needs the database migration.
- Content filter for articles from the GENIOS eBib (`*.genios.de`), saved with the
  browser extension or app: headline, author, date and paragraphs instead of one
  typewriter block, without the result list around it.
- Web player: before playback starts, a "Resume at …" label shows where audio
  or video continues, as in the iOS app.
- The playback position of an article's audio or video (including YouTube) is
  remembered and synced across devices. It follows the "save reading progress"
  setting. New endpoint `PUT /api/articles/{id}/media-position`; articles carry
  `mediaPosition` and `mediaUpdatedAt`.
- "Search on Genios" button on articles that are behind a paywall, for newspapers
  and magazines that public libraries offer through GENIOS. It appears once you tick a library you
  have a card for (in the settings, or in the one-time dialog) and opens that
  library's search in the browser with the author and the publication week; you
  sign in yourself. Not shown for sites where your own subscription login works.
  The button sits in the paywall notice. New endpoint
  `GET /api/genios-libraries` and settings `geniosLibraries` / `geniosAsked`.

### Fixed
- Long links and other text without spaces wrap in the reader and on share
  pages instead of running out of the visible area.
 Umlauts in saved emails no longer turn into "Ã¼": HTML sent along by
- Read aloud no longer speaks the "Zum Video" / "Zum Audio" fallback link of
  an article's media.
- The read-aloud stream sends an estimated audio length
  (`X-Merlin-Audio-Duration`, seconds, from the text length).
- Umlauts in saved emails no longer turn into "Ã¼": HTML sent along by
  clients is read as UTF-8, even if it still declares another charset (Outlook
  mails declare windows-1252).
- heise.de: the YouTube video in the article header (e.g. c't uplink) is recognised and
  played on the lead image.
- morgenpost.de: "Lesen Sie auch" boxes are removed from the article text.
- ndr.de: the lists of further videos below a programme page no longer end up
  in the article text.
- beehiiv: the filter removed the whole article text on current pages.
- ARD Mediathek season pages now play video and list every episode of the season.
- Notices in the reader (paywall, unsupported site) are dark in the reader's
  dark mode.
- steady.page posts no longer contain the screen-reader text "(Öffnet in neuem
  Fenster)" after every link, the sponsor ad or the membership button (new
  content filter).
- kika.de videos and srf.ch audio and video are recognised and can be played.
- ARD broadcasters: audio and video are recognised and can be played on
  pages of BR, HR, MDR, NDR, Radio Bremen, RBB, SR, SWR, WDR, Sportschau and
  Deutsche Welle, including their radio sites.
- Standalone server: HLS streams of the broadcasters are no longer blocked by
  the Content Security Policy.
- reuters.com: saving by URL now says that the site is not supported instead of
  failing silently. Its bot protection blocks every server fetch; saving from
  the browser extension, which sends the page along, is not affected.
- archive.today snapshots: the lead photo of the article is used as preview
  image instead of the screenshot of the page.
- archive.today snapshots: image credits are recognised again and captions
  stay with their image.
- archive.today snapshots: highlighted quotes (large text in quotation marks,
  such as on spiegel.de) are shown as quotes with their source again.
- The TikTok and X logos used as preview images are white instead of black in
  the dark theme.

### Changed
- Card view: preview images fade in softly once loaded instead of popping up.
- New articles slide into the list after a refresh instead of just appearing.
- The web app's reminder dialog starts "Pick date and time" with the current
  date and time.
- `npm ci` in `frontend/` no longer warns about the deprecated `axios-retry`
  and `node-domexception`: both are replaced by local stubs
  (`frontend/stubs`), neither is part of the built web interface.

### Added
- [standalone] Merlin files: uploads from the iOS share extension work with the
  standalone server too. Files are stored in the data directory (`files_path`,
  `/data/files` in Docker) and uploaded over the same WebDAV paths as in
  Nextcloud (`PUT /remote.php/dav/files/…` and chunked upload v2 under
  `/remote.php/dav/uploads/…`), so the apps need no changes. Thumbnails for
  JPEG, PNG, GIF and WebP via GD. `/api/capabilities` now lists `files`.
  Unlike Nextcloud, where files stay in Files, the daily job deletes files
  whose entry is gone after one day, as well as abandoned uploads.

- [standalone] Sending mail over SMTP (`'mail' => ['transport' => 'smtp',
  'smtp' => […]]`, Docker: `MERLIN_SMTP_HOST`, `MERLIN_SMTP_PORT`,
  `MERLIN_SMTP_ENCRYPTION`, `MERLIN_SMTP_USER`, `MERLIN_SMTP_PASSWORD` or
  `MERLIN_SMTP_PASSWORD_FILE`) with STARTTLS or TLS and AUTH PLAIN/LOGIN.
  Without a way to send mail (`'transport' => 'none'`, Docker without
  `MERLIN_SMTP_HOST`) open registration cannot be enabled and "forgot
  password" asks users to contact the admin. Existing configurations keep
  using `mail()`.

### Changed
- [server] Article extraction uses readability.php 4.1 (was 3.3), a port of the
  current Mozilla Readability.js on PHP's own HTML5 parser. Extracted text can
  differ slightly from before, mostly for the better (hidden content is left
  out, more images and videos are kept). Already saved articles do not change.
- Requires PHP 8.5 or newer (was 8.4), for the Nextcloud app and the standalone
  server. The Docker setup needs Nextcloud 34 or newer, because the official
  Nextcloud 33 images ship PHP 8.4.
- The file API (`/api/files/target`, `/api/files`, `/api/articles/{id}/file`,
  `/api/articles/{id}/file-name`) now runs on the shared core in the Nextcloud
  app too; paths and responses are unchanged.

### Fixed
- archive.today snapshots (archive.ph, archive.is, …): paragraphs are no longer
  missing and links no longer break lines.
- entwicklungsstadt.de: skip link, date line, title, ads and share block no longer appear in the article text.
- Article titles no longer end with the site's domain ("… - Golem.de").
- heise.de: podcast episodes (Podigee player in the article header) are
  recognised as audio and can be played.
- spiegel.de: SPIEGEL+ articles without the plus badge in the header (such as
  columns) are recognised as paywalled again, by the paywall box in the text.
- rbb24.de: boxes listing other articles at the end of a text ("Alle … -Beiträge")
  are removed. Other info boxes stay.
- radioeins.de: video and audio of a show page are recognised and can be played; page header and related teasers are removed.
- radioeins.de: the show video is played on the hero image instead of appearing as the first element of the text.
- heise.de: the author name links to the author's profile again.
- tagesspiegel.de: images stay inside info boxes, and image credits below captions are marked as such.
- Embedded Datawrapper graphics are shown as images instead of being dropped.
- tagesspiegel.de: videos inside the article can be played.
- faz.net: the lead image shows its caption and credit again, and articles behind the registration wall are recognised as paywalled.
- djv.de: the image credit is shown below the lead image.
- spiegel.de: short paragraphs between ads, often the first one, are no longer
  missing from the article.
- djv.de: position papers keep their introduction, and the cover image and
  teaser are picked up.
- Newsletter pages in e-mail layout (nested `role="presentation"` tables) are
  no longer cut down to a single block: all text blocks are kept in order.
- finanztip.de: newsletter issues without ads, teasers and interest rate
  tables, with the issue's cover image.
- uebermedien.de: the author box no longer ends up in the article text; photo
  and short biography now appear in Merlin's author box. "Mehr über …" teasers
  and glossary tooltip explanations are removed from the text. The support box
  links to https://uebermedien.de/abo/.
- freitag.de: the author's name links to their profile page.
- rbb24.de: no stray "Podcast …" heading where the page embeds a podcast
  player.
- nd-aktuell.de: the author box shows the whole short biography from the
  author's page.
- smithsonianmag.com: image credits are shown as the source of the image.
- YouTube videos that a page only puts in as a preview image (e.g. on
  smithsonianmag.com) are shown as videos.
- hackshackers.com: tag link and a second copy of the lead image no longer
  appear in the article text.
- smithsonianmag.com: teaser, byline, date and the boxes below the article no
  longer appear in the text, and the lead image keeps its caption.
- taz.de: the name below a pull quote is shown as the quote's source instead
  of as part of the quoted text.
- morgenpost.de: the lead image keeps its caption and credit, and is no longer
  missing them because `og:image` uses another width of the same photo.
- A stray closing parenthesis at the end of an image credit is removed.
- morgenpost.de: "Lesen Sie auch" links between paragraphs are removed.
- morgenpost.de: newsletter sign-up boxes inside the article text are removed.
- Frontend build: no more warnings about blocked install scripts, the missing
  app name or large chunks; `cross-spawn` updated (critical advisory). The
  Docker images build with Node 24, which the `@nextcloud` packages support.
- The sidebar counters (unread, favorites, archived) showed 0 after loading
  until you switched the media tab. `@nextcloud/vue` 9.15.0 stopped updating
  navigation entries; the build replaces the broken component until the
  library fixes it.
- golem.de: articles are imported again instead of the cookie banner. Golem
  raised its consent version, so the consent cookie in the content filter
  (`golem_consent20=cmp|261101`) is updated. New test
  `core/tests/test-golem-consent.php` checks the cookie; with
  `MERLIN_LIVE_TESTS=1` it compares it against the live consent page.

### Security
- The SSRF guard for article fetching, PDF proxy, media, social and login
  requests now also rejects IPv6 addresses that embed an internal IPv4
  address (`::ffff:127.0.0.1`, NAT64, 6to4, Teredo) as well as
  carrier-grade NAT (`100.64.0.0/10`), `192.0.0.0/24` and `198.18.0.0/15`.
- [standalone] Failed logins (web login and Login Flow v2) slow down further
  attempts from the same IP, like Nextcloud's brute-force protection;
  unknown usernames take as long as wrong passwords. Registration, "forgot
  password" and starting a Login Flow are rate limited per IP.
- [standalone] A successful share-link unlock or login no longer clears the
  failed attempts of that IP, which allowed resetting the brute-force delay
  with a link or account of one's own.
- [standalone] Login, registration, account, admin and Login Flow pages
  cannot be framed (clickjacking) and send no referrer.
- [standalone] The Docker image refuses to create the admin account with the
  example password from `docker-compose.yml` or one shorter than 8 characters.
- [standalone] New setting `trusted_proxies` (Docker: `MERLIN_TRUSTED_PROXIES`):
  behind a reverse proxy, rate limits and the brute-force delay count per
  client (from `X-Forwarded-For`) instead of for everyone together. With the
  setting, `X-Forwarded-Proto` is only honoured from those proxies.
- [standalone] Merlin files: storage quota per account `user_quota`
  (Docker: `MERLIN_USER_QUOTA`, default 100 MB, `0` = unlimited), counting all
  of the account's files and running chunked uploads; uploads beyond it get
  507 Insufficient Storage like in Nextcloud.
- [standalone] Resetting the password signs out all existing browser
  sessions of the account, not only its API tokens (migration
  `004_session_version.sql`, run `bin/merlin migrate`).
- [standalone] Open self-registration needs a confirmed e-mail address: the
  account stays inactive until the link in the confirmation mail (valid 24
  hours) is opened, unconfirmed accounts are removed by the daily job.
  Registering with an address that is already in use no longer says so; the
  owner gets a notice mail instead. E-mail lookups ignore case (migration
  `005_login_flow_client_email_confirmation.sql`). New option
  `'mail' => ['file' => …]` writes mails to a file for development.
- [standalone] The Login Flow page names the requesting client (from its
  User-Agent) and warns to grant access only to one's own apps; the token
  name contains the client. The app password waiting to be picked up is
  stored encrypted, and expired flows are removed by the daily job.
- [standalone] Logging out needs the session's token (links in the
  interface carry it); a bare `/logout` link from elsewhere shows a
  confirmation page instead. Sessions end after `session_idle_timeout`
  seconds without a request (Docker: `MERLIN_SESSION_IDLE_TIMEOUT`, default
  8 hours) and use strict session mode.
- [standalone] The Docker image removes `MERLIN_SECRET` and the
  `MERLIN_ADMIN_*` variables from the environment of PHP-FPM, nginx and the
  cron loop after startup; a secret given via `MERLIN_SECRET` is written to
  `/data/secret`.
- Too many failed share-link passwords (and, in the standalone server,
  logins) are answered at once with 429 and `Retry-After` instead of keeping
  a PHP worker asleep for up to 25 seconds. In Nextcloud this uses
  `sleepDelayOrThrowOnMax()`.
- [nextcloud] Merlin's Content Security Policy additions (video embeds,
  widget scripts, media and HLS hosts, service worker) only apply to Merlin's
  own pages instead of every Nextcloud page.
- The sanitizer drops `poster` URLs of videos with `javascript:`, `vbscript:`
  or `data:` like it already did for `src` and `href`.
- Builds are reproducible: `frontend/package-lock.json` is committed and
  CI, release and Docker builds use `npm ci`; GitHub Actions are pinned to
  commit SHAs, Docker base images and `tonistiigi/binfmt` to digests
  (Dependabot keeps them current).

## [1.1.0] - 2026-11-23

First release of both variants from one repository: the Nextcloud app and
the new standalone server (Docker image `ghcr.io/dexxes/merlin-standalone`
and tarball) share one core, one API and one web interface. Includes all
changes since 1.0.11.

### Added
- PHP 8.6 allowed in `appinfo/info.xml` (8.4–8.6). The Nextcloud tests pick it
  up as soon as a supported Nextcloud release accepts it; until then CI checks
  8.6 with PHP lint, the core and standalone harnesses and the nightly run
  against Nextcloud master.
- `GET /api/capabilities` now also in the Nextcloud app (no login needed):
  `backend`, the shared `version`, `apiVersion` and `features`, so clients can
  switch features on by capability instead of by `backendKind`.
- [standalone] Article and tag API from the shared core: `/api/articles…`,
  `/api/tags…` and `/api/events` with the same paths (without
  `/index.php/apps/merlin`), parameters and responses as the Nextcloud app.
- [standalone] Highlights, comments with the push channel, share links and
  the public share API (`/s/{token}/data`, unlock, guest comments and
  highlights) from the shared core. Wrong share passwords slow down per IP
  address, guest writes are limited to 20 per 5 minutes, like in Nextcloud.
- [standalone] Read aloud (`/api/articles/{id}/tts`, needs the Piper daemon),
  PDF pass-through, media sources (`/media`, `/video-stream`) and the
  YouTube page for the native readers, also behind a share link.
- [standalone] Reader settings (`/api/settings`), deletion period (notice,
  admin maximum and preview), storage usage (`/api/storage`), content filters
  (admin and personal, with test run), paywall subscription logins, the report
  backend and the browser extension API (`/api/v1/add`, `/get`, `/send`)
  from the shared core. Test runs, login attempts and reports are limited per
  user like in Nextcloud.
- [standalone] The reader web app: after login `/` opens the same Vue app as
  in Nextcloud (library, reader, settings), and share links `/s/{token}` show
  the public article view. Built with `npm run build:standalone` into
  `standalone/public/app/`; German texts come from the app's translations,
  light or dark theme follows the system setting.
- [standalone] Settings pages: `/settings` for your own content filters and
  `/settings/admin` for the retention period and the instance's content
  filters (admins only), the same screens as in Nextcloud's settings. The
  sidebar links to account, content filters, administration and log out.
- [standalone] Daily cleanup: archived articles past the retention period
  and long expired share links are deleted once a day, like Nextcloud's
  background job. Runs from `bin/merlin cron` (system cron) or, without one,
  after the reader is opened.
- [standalone] Installable as an app (PWA): the reader page links the web
  app manifest (`/manifest.webmanifest`) and registers the service worker
  (`/sw.js`), like in Nextcloud. No offline cache yet.
- [standalone] Docker image (`standalone/Dockerfile`, nginx and PHP-FPM on
  Alpine): data in the `/data` volume, settings from `MERLIN_*` environment
  variables, migrations on start, optional admin account on first start and
  the daily cleanup inside the container. `standalone/tools/assemble.sh`
  builds the same package as a tarball; CI builds both and smoke-tests the
  image.
- Release workflow: a tag `vX.Y.Z` (same version as `info.xml`, with a
  CHANGELOG section) builds the app store tarball, the standalone tarball and
  the standalone image `ghcr.io/dexxes/merlin-standalone` (amd64 and arm64),
  and opens a draft GitHub release with the notes from this file. Signing for
  the app store stays manual.
- [standalone] CSRF protection: requests that change data and are signed in
  with the browser session now need the `X-Requested-With: XMLHttpRequest`
  header. API tokens (native apps, browser extension) are not affected.
- spiegel.de: author box at the end of the article with name and profile link
  for every author in the byline (`/impressum/autor-…`). Columns take photo
  and bio from the byline and the "Zum Autor" box in the text (which no longer
  shows up inside the article); other articles load them from the author page.
  Agency reports without an author link get no box. SPIEGEL avatars are
  requested at 144 px instead of the embedded 56–96 px.
- medium.com: author box at the end of the article with name, profile link
  (`medium.com/@handle`, from `article:author`/JSON-LD), photo and short bio
  from the "Written by" box below the article (photo falls back to the byline
  avatar). Medium avatars are requested in a larger size than the 64 px the
  page embeds.
- swr.de: new content filter with a `<media>` source, so SWR articles and
  podcast pages (e.g. SWR1 "Meilensteine") get their audio as a player above
  the text. The mp3 comes from the schema.org microdata of the page's
  `figure.asset-audio` or the `twitter:player:stream` meta tag when it is
  declared as audio, limited to `ard-mcdn.de`/`swr.de`.
- Copy highlighted text: the menu of a highlight (click or right-click, in
  articles, PDFs and on public share pages) has a new "Copy text" entry that
  puts the highlighted passage into the clipboard and confirms it with a
  toast.
- Resize highlights: `PUT /api/highlights/{id}` changes an existing highlight
  in place (passage and optionally colour), for the owner's own colour
  highlights in articles and PDFs. The id stays, so comment threads stay
  attached, and their quoted text follows the new passage. Other highlights
  (also guest ones and comment anchors) may be re-anchored with unchanged
  text, because resizing one shifts the XPaths of newer highlights in the
  same paragraph. The iOS app uses it when a highlight is dragged longer or
  shorter with the selection handles. A new `revision` counter feeds the
  push signature, so other devices and the web reader redraw the changed
  highlight; the comment payload announces the route as
  `highlightUpdate: true` (database migration 35, app 1.0.21).
- PDF placeholder: saved PDFs (links and files from "Merlin files") without
  a preview image now show an orange PDF icon in the article list instead of
  the generic no-image placeholder, like Bluesky or Instagram posts show their
  platform icon (`img/pdf-preview.png`, rendered from the Font Awesome Free
  "file-pdf" icon in `img/pdf-preview.svg`). It is set when the API returns
  the article, so already saved PDFs get it too, also in the apps.
- Highlighting in PDFs: text in a saved PDF (link or file from "Merlin
  files") can now be selected in the web reader and highlighted in the five
  colours or commented on, like in articles. The PDF viewer gets the pdf.js
  text layer for this. A PDF highlight is stored with its page and the
  rectangles it covers on that page (`pdfPage`, `pdfRects`, normalised to the
  unrotated page), not in the file, so it shows up identically in the iOS app.
  `POST /api/articles/{id}/highlights` and comment anchors accept
  `pdfPage`/`pdfRects`; older clients skip such highlights. Visitors of a
  share link see PDF highlights but cannot add their own there (database
  migration 34, app 1.0.20).
- Files from the phone: images, videos, audio, PDFs and other files shared
  to Merlin on iOS are stored in the Nextcloud folder "Merlin files" (named
  in the user's Nextcloud language), sorted into sub-folders by type, and
  appear in the reading list like articles, with tags. The folders are
  remembered by ID, so renaming or moving them does not create new ones.
  New endpoints `POST /api/files/target`, `POST /api/files` and
  `GET /api/articles/{id}/file` (signed link, supports Range); the upload
  itself goes over WebDAV. Deleting an entry keeps the file in Nextcloud
  (database migration 32, app 1.0.18). The sidebar has a new "Files" tab
  next to Text/Video/Audio; file entries are listed only there
  (`contentType=file`, counts under `files`). Below each file the reader
  shows all embedded metadata: file details, EXIF and GPS (with a map link),
  IPTC, XMP, ID3v2/ID3v1, QuickTime/MP4 tags (incl. location) and the PDF
  info dictionary. "Reload" on a file entry rebuilds preview, content and
  metadata from the file.
  File entries can be renamed ("Rename…" in the card menu and the reader's
  menu); the file in Nextcloud is renamed with them and keeps its extension
  (`PUT /api/articles/{id}/file-name`, 409 if the name is taken). A file
  renamed in Nextcloud shows its new name the next time the entry is opened.
  Text that the iOS app recognises in an uploaded image (`text` on
  `POST /api/files`) is shown under "Recognized text" and found by the
  search (database migration 33, app 1.0.19).
- Tags can be nested: a tag can have sub-tags, any number of levels deep.
  The sidebar shows tags as a tree whose branches fold open and closed
  (remembered in the browser); "Move to…" in a tag's menu puts it below
  another tag or back on the top level, and a new tag can be created below
  an existing one in the tag picker. Filtering by a tag also lists the
  articles of its sub-tags, hiding a tag also hides its sub-tags, and tag
  chips show the full path on hover. Tag names stay unique. The API adds
  `parentId` to tags (`POST`/`PUT /api/tags`, `0` = top level), so older
  apps keep showing a flat list (database migration 31, app 1.0.17).
- Tags: deleting asks for confirmation first. Deleting a tag also deletes
  all its sub-tags, which the dialog lists; the articles are kept.
- Comments: under "All comments" the threads can be sorted by their newest
  reply, newest or oldest first, besides the order in the text. The choice is
  remembered in the browser.
- Comments: web addresses (http, https and "www.") in comments are clickable
  links that open in a new tab.
- Article list: archived articles in mixed lists (a tag, Favorites) carry an
  "Archived" badge on the image and are slightly faded, so it is clear at a
  glance what has already been archived. The Archived view itself shows no
  badge.

### Fixed
- newsletter.berlin.de: the content filter was never applied because the
  file started with a blank line before `<?xml …?>`, so it could not be parsed.
  The rule for the main image works now.
- Content filters for wildcard domains (`_.substack.com.xml`, `_.beehiiv.com.xml`,
  `_.repubblica.it.xml`): the filter validator now accepts the readable
  `name="*.domain"` for the key `_.domain` (the form all three bundled files
  use), instead of rejecting it as not matching the domain. `_.beehiiv.com.xml`
  named `*.beehiv.com` (typo) inside; it is `*.beehiiv.com` now.
- Report backend status in Settings: a backend that answers but has no `ping`
  action (HTTP 200 without `{"ok": true}`) is no longer shown as a red,
  seemingly broken badge but as an amber "Reachable, but no ping response".
  The red and green badge text uses the theme's text colours so it stays
  readable in every theme.
- Report backend: the connection test in Settings and "Report faulty rendered
  article" no longer call the merlin-reports backend from the browser, which
  failed with a CORS error when the backend sits on another domain (e.g.
  `merlin.example.com` → `example.com/tools/merlin-reports/`). Both now go
  through Merlin's server (`/api/report-backend/ping` and `/report`, with the
  same SSRF guard as article fetching). Credentials in the URL
  (`https://user:password@…`) are sent as HTTP Basic Auth, and Settings shows
  "Login required" instead of "Not reachable" when the backend answers 401/403.
- Adding an article from a site Merlin does not support (listed in
  `content-filters/$unsupported.xml`, e.g. zeit.de) now shows a clear error
  in the "Add article" dialog right away ("This site (…) is not supported by
  Merlin …"), instead of reporting success and leaving an empty article.
  `POST /api/articles` accepts an optional `rejectUnsupported` flag for this
  (HTTP 422, `error: "unsupported_site"`, `domain`); iOS/Android keep the
  previous behaviour. The content filter test run shows the same translated
  message instead of the raw German server text.
- Medium articles keep all their images, not only the hero image. Medium
  puts the image URLs only on the `<source>` elements of a `<picture>`; the
  fallback `<img>` has no `src`, and Readability removed it as a lazy-load
  placeholder. Such an `<img>` now gets the widest `srcset` candidate as its
  `src` before Readability runs. The hero image's caption is also matched
  again across Medium's size and format variants.
- Quotes wrapped in a `<figure>` (`<figure><blockquote>…</blockquote>
  <figcaption><cite>Source</cite></figcaption></figure>`, e.g. swr.de's
  `figure.quote`) are now recognised as one quote: the figcaption becomes the
  quote's source and the figure wrapper is dropped.
- Tiny images in the reader: responsive images (`srcset` with width
  descriptors) lose their `width`/`height` attributes during sanitizing.
  Those only describe the smallest variant (swr.de sets `width="160"` on a
  720 px image), and since `srcset` itself is dropped, the reader showed the
  image at 160 px. Images with `x` density descriptors keep their size.
  Already saved articles are fixed when they are fetched again.
- Teaser no longer repeated in the article text: when one of the first three
  paragraphs duplicates the excerpt (og:description or `<metadata><excerpt>`),
  it is removed from the content, since the clients already show the excerpt
  above the article. Paragraph and excerpt must cover each other almost fully
  (85 % of the words in both directions, soft hyphens ignored), so a real first
  paragraph that only starts like the excerpt is kept. The comparison uses the
  untruncated excerpt. taz.de additionally drops the teaser in its new layout
  (`typo-subline-detail`) via a pre-filter (e.g. https://taz.de/!vn6218101/).
- Highlighting a selection that was extended after letting go (selection
  handles on touch devices, Shift+arrow keys) now colours and saves the whole
  selection instead of only the part selected at first.
- Image credits after "/ ©": a credit like "… eingestellt wurde. / © Foto:
  Wikimedia Commons, Willy Pragher, CC BY 3.0" (entwicklungsstadt.de) is now
  recognised as the image source. A "/" or "|" between the sentence end and
  the signal word no longer blocks it, the "©" stays part of the credit, and
  a licence link after the credit text moves into the credit instead of
  hiding it.
- Article list API: articles with the same timestamp are now always returned
  in the same order (newest id first), so paging with `limit`/`offset` (the
  iOS app loads older articles while scrolling down) neither repeats nor
  skips an article between pages.
- Lead image caption: typographic characters no longer turn into mojibake
  ("life’s" became "lifeâs") on pages where non-ASCII text comes before
  `<meta charset>`, e.g. the `<title>` on theguardian.com.
- Long metadata values below files (for example a browser user agent as a
  PDF's creator) now wrap inside the table instead of running out of it.
- Comments: several threads on the same passage now sit together under a
  single quote instead of repeating the quote above each thread.

### Changed
- [standalone] Log messages fill in their `{placeholders}` like Nextcloud's
  log does.
- PWA manifest and service worker now come from the shared core. The
  manifest no longer needs a login, uses relative `start_url`/`scope` (`./`,
  same address as before) and `pwa` is listed with the core features in
  `/api/capabilities`.
- Requires PHP 8.4 or newer (was 8.1) and Nextcloud 33 or newer (was 30).
  Tests run on PHPUnit 13.
- Highlights, comments, share links and the public share/comment API now run
  on the shared core and its SQL stores; responses are unchanged.
- Read aloud, PDF, media sources and the YouTube page now run on the shared
  core too. The YouTube page sends its own, stricter Content-Security-Policy.
- Article and tag API (`/api/articles…`, `/api/tags…`, `/api/events`) now
  run on the shared core (`core/src/Api/`, one route table for both
  variants) and its SQL stores; responses are unchanged. Small differences:
  `POST /api/articles` without `url` answers 400 instead of 500, `tagIds`
  only links the user's own tags, and article lists load the tags of all
  listed articles in one query.
- Repository layout: the Nextcloud app now lives in `nextcloud/`, the Vue
  sources in `frontend/` (first step towards one repository for the Nextcloud
  app and the standalone server). `make dist` is run from `nextcloud/`. The
  release tarball now also contains the built stylesheets (`css/merlin-*.css`),
  which `make dist` did not copy before. A GitHub Actions workflow checks PHP
  syntax, runs the test harnesses and builds the frontend and the tarball.
- Repository layout: the content-filter classes (schema, merger, validator,
  serializer, trace) moved into a framework-free core package (`core/`,
  `Merlin\Core\`) that the standalone server will share, and the bundled
  content filters into `content-filters/` at the repository root. The app
  pulls the core in via Composer; the release tarball contains both as
  before. The article extraction (with media providers, paywall logins and
  the Bluesky, Mastodon and TikTok resolvers) followed into the core; what it
  needs from Nextcloud (URLs, content filters, stored logins) goes through
  small interfaces. So did the services without own database access
  (export, PDF pass-through, read-aloud stream, report backend, support box
  and the rule classes for comments, tags, retention and files), and then
  the retention run, the paywall logins, comments and highlights and the
  access check of public share links, the content-filter storage and the
  article deletion, with their storage, settings, session and encryption
  behind interfaces as well. Last came the links, content and download of
  file entries ("Merlin files"); folders, upload target and registration
  stay in the app because they are Nextcloud Files and WebDAV. No change
  in behaviour. The minimum PHP version is now 8.1, which
  Nextcloud 30 already required.
- Captions: the signal words that mark the image credit in a caption
  ("Foto:", "Quelle:", "Photo:", "Source:", …) are now a list in
  `content-filters/$caption-credits.xml` that can be edited like the content
  filters, instead of coming from merlin-translations
  (`resources/caption-credit-prefixes.json` is gone). A word added there is
  recognized for every site and every language. A credit written as its own
  sentence at the end ("… in September. Photograph: Steffen Roth/The
  Guardian", as on theguardian.com) is now split off as well, and
  "Photograph" and "Composite" are on the list.
- Sidebar: clicking the Text, Video, Audio or Files tab now opens that
  type's first view right away (Unread, Unwatched, Not listened or Not
  opened) instead of only switching the listed views.
- tagesspiegel.de: the author box at the end of an article now shows each
  author's photo and short biography from their Tagesspiegel author page.
- morgenpost.de: the author box at the end of an article now shows the
  author's photo from the byline and the short biography from their
  Morgenpost author page.
- rbb24.de: the author box at the end of an article now shows each
  author's photo and short biography from their rbb24 author page; the
  generic placeholder photo for authors without a picture is left out.
- netzpolitik.org: the author box at the end of an article now shows each
  author's photo and short biography, taken from the article's own
  "Über die Autor:innen" box.
- Author boxes at the end of an article now have two rows: photo and name
  (or author link) centred on top, the biography left-aligned and slightly
  smaller below, separated by a subtle centred line in the accent colour.
  The photo is smaller (5em instead of 8em), the author link is in the
  accent colour and the coloured bar on the left is gone.
- Reader: the subscription/donation box is never placed directly before or
  after a quote (block quote, pull quote, or a paragraph that is entirely a
  quotation).
- nd-aktuell.de: the author box at the end of an article now shows the
  author's photo, short biography (read from the author page behind the
  byline link) and profile link. A role label before the name
  ("Interview: …") is no longer taken as part of the author's name, on any
  site.
- Reader: quotes look like in the iOS app: centered, italic serif text in
  the reader accent color, with the source below in small sans-serif, no
  side bar or background. Only a paragraph consisting solely of a `<cite>`
  right after a quote is styled as its attribution.
- Reader: the subscription/donation box is never placed directly after a
  heading or a fully bold paragraph (an inline sub-heading); it moves to the
  next fitting paragraph instead.
- Sidebar: like the iOS app, tabs "Text", "Video" and "Audio" sit at the top;
  below them only the Unread/Favorites/Archived views of the selected type
  are listed instead of all three groups at once. The tab follows the active
  view; switching tabs loads nothing until a view is clicked.
- Sidebar: one consistent look. Tags are now regular navigation rows like
  the views above (colored dot, counter bubble) instead of pills, each with
  an eye button to hide or show the tag (same setting as "Excluded tags" in
  Settings; hidden tags are dimmed) and a trash button to delete it. The
  Text/Video/Audio tabs use the Nextcloud theme color, "Add article" and the
  article search span the full width, the tag filter uses the standard Nextcloud text
  field and only appears once there are more tags than fit collapsed, and
  "Settings" is pinned to the bottom. Button, tabs and rows share the same
  edges, heights and corner radius.
- Reader and public share links: the outlet's domain (e.g. "taz.de") now sits
  as a kicker above the headline, styled like the topline in the iOS reader,
  in the user's accent color (on share links the owner's) and linked to the
  original article. It replaces the site entry in the
  metadata row.
- Public share links: the hint "Select text to highlight it or comment on it."
  above the article is gone.
- Captions: the image credit (`<cite>`) is no longer separated from the
  caption by " • ", only by a space ("Ein Bild. <cite>Foto: dpa</cite>").
  The caption's own final punctuation stays as it is.
- Comments: every author has a color. The owner is always orange; guests pick
  a color when they choose their name, from the colors no other name on this
  article has (a name that already posted keeps its color). The color is used
  for the underline of commented passages, the count badge on them and the
  comment itself. New table `merlin_comment_guests` (migration 30, app 1.0.16);
  guests from before get free colors in order of their first post. New
  endpoint `POST /s/{token}/guest` (`authorName`, `color`); the comment state
  now carries `authorColor` per comment and highlight, plus `guests` and
  `guestColors`.
- Comments: the delete action is a trash icon at the top right of a comment.
  The heading "Comments on this passage" and the label above the input are
  gone. The comment count on the reader bar is dark on white instead of white
  on orange.

### Added
- Comments: in the reader and behind public share links, any text passage can
  be highlighted and commented on. Comments form threads with replies. Guests
  on a share link choose a name first; the name alone identifies them, and a
  guest can edit or delete everything posted under that name. The owner can
  delete any comment and disable comments per link (`allowComments`, on by
  default). New comments and highlights reach every open reader right away via
  Server-Sent Events (`/api/articles/{id}/comments/stream`,
  `/s/{token}/events`) instead of polling. New table `merlin_comments`;
  highlights store their author (`authorType`, `authorName`). All input is
  cleaned before it is stored: invalid UTF-8 is repaired, text is normalized
  to NFC, control and invisible format characters (bidi overrides,
  zero-width characters) are removed, names lose `<`/`>`. Highlight positions
  must be plain client XPaths with bounded offsets, colors come from a fixed
  list (also for the owner's own highlights). Comments stay plain text and are
  never rendered as HTML.
  Choosing "Comment" on a selection first opens the comment form with the
  quoted passage; the passage is only marked once the first comment is sent,
  and then underlined instead of colored (color `comment`, sent as `anchor`
  with the new comment). Deleting its last comment removes the underline.
- Retention: archived articles can be deleted automatically. The period counts
  from the day an article was archived; articles that are not archived are never
  deleted. Admins set a maximum in days under Administration > Merlin >
  Retention, separately for archived articles and archived favorites (0 = no
  limit, the default, so nothing is deleted after the update). Users can choose
  a shorter period in the app settings, either from the preset buttons or by
  typing any number of days (values above the admin maximum are set to the
  maximum) (`retentionDays`, `retentionFavoritesDays` in `/api/settings`); the
  shorter value wins. Before
  saving a lower maximum, the admin page shows how many articles the next run
  would delete. A daily background job (`RetentionCleanupJob`) does the
  deleting; `occ merlin:retention:run [--user=ID] [--dry-run]` runs it on
  demand. `GET /api/settings` additionally returns `retentionMaxDays`,
  `retentionFavoritesMaxDays`, `retentionEffectiveDays`,
  `retentionFavoritesEffectiveDays` and `retentionNoticeRequired` (read-only).
- Retention notice: when a period applies, the web app shows a one-time dialog
  explaining it. It comes back only when a period gets shorter. Confirming it
  (`POST /api/retention/notice`) also hides it in the iOS app.
- rbb-online.de: video pages play in the reader. The JSON-LD `contentUrl` is an
  Akamai multi-bitrate URL (`/i/…_,a,b,.mp4`), which is played as its HLS
  manifest (`….mp4.csmil/master.m3u8`). Takes effect for newly saved articles.
- 3sat: videos on 3sat.de pages now play in the reader (HLS via the ZDF player
  API that the 3sat page itself uses, content filter source `type="3sat"`).
- ARD Mediathek: overview pages (e.g. `/film/…` links, whose ID the player API
  does not know as a video) now play too. The player offers the page's videos
  (up to six, e.g. the film and its trailer) in its variant dropdown in the web
  reader and on iOS.
- Captions: a trailing "(Quelle: …)" or "(Foto: …)" (also Bild, Credit,
  Copyright, Grafik, Illustration) is recognized as the image credit. The
  parentheses are dropped and the credit is shown as `<cite>` after " • ",
  e.g. "Ein Bild (Foto: dpa)" becomes "Ein Bild • <cite>Foto: dpa</cite>".
- Captions: the credit prefixes ("Foto", "Quelle", …) now come from
  merlin-translations (`captionCreditPrefixes.*`, exported to
  `resources/caption-credit-prefixes.json`). All languages are recognized
  regardless of the UI language, so English captions ("Photo: Reuters",
  "(Source: AP)") work too.
- Content filters: `<images><caption>` takes an optional `credits-xpath` for the
  image credit (photographer, agency, ©). It is appended to the caption as
  `<cite>` after " • ", so clients can show it apart from the caption text,
  instead of being guessed from the text. zeit.de uses it for `figure__copyright`.
- Authors: each co-author now gets their own profile link. JSON paths in content
  filters accept `[*]` for all array elements (`<author json="ld:$.author[*].name"/>`,
  `<author-link json="ld:$.author[*].url"/>`); `<author-link>` returns one link per
  match and assigns them in order when the count matches the authors. Links also
  come per author from the matched `<author>` elements, JSON-LD `author[].url` and
  the generic signals. Stored as a JSON list in the new column
  `merlin_articles.authors` (migration 27), returned as `authors` (`[{name, url}]`)
  in the article API and public shares; the reader and share view link each name.
  `authorUrl` keeps the single-author link.
- Authors: name and profile link are now detected across sites without a
  per-domain rule. New generic signals, used when no domain rule, `article:author`
  or JSON-LD gives a name: WordPress block themes (`wp-block-post-author-name`,
  `wp-block-post-author-name__link`, `wp-block-post-author__name`), schema.org
  microdata (`itemprop="author"`), hCard (`.author.vcard .fn`) and
  `<a rel="author">`; byline prefixes like "Von"/"By" are stripped. JSON-LD authors
  given only as an `@id` reference (Yoast `@graph`) are resolved. `article:author`
  holding a URL is no longer taken as the author name. For a single author the
  profile link (from the matched link, JSON-LD `author.url`, a generic signal with
  the same name, or `article:author`) is stored in the new column
  `merlin_articles.author_url` (migration 26), returned as `authorUrl` in the
  article API and public shares, and the author name links to it in the reader
  and the share view. Content filters can set the link explicitly with
  `<metadata><author-link xpath="…" | json="…"/>`, which takes precedence over
  the automatic detection. Covered by `tools/test-author-detection.php`.
- Video/audio articles: the player now takes the place of the hero image in
  the reader, like in Merlin iOS. Video and embeds use the full article width
  with the hero image as poster; audio shows the hero image as cover with an
  overlay control bar (play/pause, scrubber with remaining time, back 15 s /
  forward 30 s, speed 0.75-2x, version picker). Video (file/HLS) gets the same custom controls with a
  big play button, mute and fullscreen; embeds keep the provider's player. The hero caption moves below
  the player. Articles without a playable source keep the hero image.
- PDF links: saving a URL that points to a PDF (path ends in `.pdf`, or the
  server answers `application/pdf`) creates an article with category `PDF`
  instead of failing in the HTML extractor. The PDF itself is never stored -
  only the URL, as a `<div class="merlin-pdf" data-pdf-src>` marker plus a
  fallback link; the title is derived from the file name. The reader and public
  share links show an embedded, page-by-page preview (pdf.js, loaded on demand)
  with an "Open PDF" button. The PDF is passed through per request by the new
  `GET /api/articles/{id}/pdf` and `GET /s/{token}/pdf` (`PdfProxyService`:
  only the stored article URL, SSRF-checked per hop, `%PDF-` check, 100 MB cap,
  Range support, hardened response headers), because source hosts rarely allow
  CORS or framing. If the preview cannot load, a card with "Open PDF" is shown.
  The clients (iOS/Android) load the document from the source themselves. Public
  share data now includes `category`. The HTML fetch also stops after 20 MB.
- Reader: the "More" menu (desktop dock and mobile toolbar) now offers
  "Open via archive.ph" and "Report faulty rendered article", matching the iOS
  app.
- Support box in articles: a new `<donations url="…"/>` field in the
  `<metadata>` section of a content filter (next to `<paywall><subscribe>`)
  makes the reader show, between two random paragraphs, "Enjoying this article
  from {site}? Consider taking out a subscription or making a donation" with
  links to the publisher's subscription and donation pages. A missing URL drops
  its part of the sentence; with neither URL there is no box. The box is
  hidden when the user has an active subscription login for that site, always
  shown in public share links, and tinted with the user's accent colour
  (the share link uses the accent colour of whoever created it). It is added at
  render time from a new `supportBox` field (`GET /api/articles/{id}` and the
  public share data), so stored content, highlights, TTS and exports are
  unchanged.
- The support box now shows the icon of the article's own page as its own
  column on the left, spanning the full height of the box, with title and text
  beside it. The icon is read from the page while the article is saved
  (`apple-touch-icon`, else `<link rel="icon">` — SVG before bitmap before ICO,
  the largest size — else the MS tile image, else `/favicon.ico`; never
  `og:image`, which is usually a banner) and stored in a new
  `merlin_articles.site_icon_url` column (migration 25). No extra request is
  made; articles saved before the update fall back to the `/favicon.ico` of
  their site until they are extracted again, and an icon that fails to load is
  simply left out.

### Fixed
- Deleting an article now also deletes its highlights, tag assignments and
  public share link; before, they stayed in the database. Leftovers from
  earlier deletions are removed by migration 28.
- Deleting a Nextcloud user now removes their Merlin articles, tags,
  highlights and share links, not only content filter overrides and paywall
  logins.
- Archiving via `PUT /api/articles/{id}` (`isArchived`) and the Pocket API
  (`archive`/`readd`) now sets and clears the archive date like the archive
  toggle does. Archived articles without a date get the time of the update
  (migration 28), so their retention period starts then.
- Expired public share links are deleted 30 days after they expired.
- Image captions from `<images><caption>` rules no longer show up a second time
  in the middle of the text. The rebuilt `<figure>` copied the source image's
  class, and Readability drops elements whose class matches its "unlikely"
  pattern (zeit.de: `header-fullwidth__media-item`). That left a caption-only
  figure that the hero dedup could not match. The image is now copied without
  `class`/`id`.
- zeit.de: the lead image caption (text and copyright) is shown again. The lead
  image sits in the article header, which the zeit.de pre-filter removes; new
  `<images><caption>` rules rescue it for both header layouts (`<figure
  class="article__media">` and the fullwidth `<picture>` with a sibling
  `header-fullwidth__caption`). `imagesMatchForDedup()` now treats img.zeit.de
  renditions (`.../wide__1300x731` vs. `.../super__767x511`) as the same photo.
- Audio/video descriptions (`<media><description>`, e.g. ardsounds.de) keep
  their line breaks: paragraphs are also split at `\r\n\r\n` and blank lines
  with trailing spaces, single line breaks become `<br>`, and HTML entities in
  JSON-LD strings (`&quot;`) are decoded instead of shown literally.
- Hero image: the caption is now also found when another figure (e.g. an
  author avatar on netzpolitik.org) precedes the hero figure in the page and
  Readability dropped the hero figure itself. The raw HTML is searched for the
  figure whose image (src or srcset) matches the chosen hero image.
- Hero image: the caption is now also assigned when og:image points to a
  WordPress "big image" file (`-scaled`/`-rotated` suffix, e.g. netzpolitik.org)
  while the article's figure uses a regular size variant of the original.
- Quotes: attribution is now recognised for standard blockquotes (trailing
  text/`<em>` after the quote paragraph, `<footer>`/`<address>`, a following
  `<p><cite>`) and rendered as `<cite class="merlin-quote__source">`. Author
  names no longer get double-escaped or duplicated inside the quote,
  multi-paragraph quotes from content-filter rules keep all paragraphs, and the
  reader CSS now matches the `merlin-quote*` classes the server emits. The
  author class no longer contains "author", so Readability does not drop it as
  a byline.
- Hero captions on WordPress sites whose image resizer appends a crop suffix
  (`foto-1440x720-1160x580-c-default.jpg`, e.g. juedische-allgemeine.de) are no
  longer dropped: `imagesMatchForDedup()` now strips the `-WxH…-c-<position>`
  suffix, so the captioned header figure matches the og:image again.

## [1.0.11]

### Added
- Extensible audio/video handling modelled on the content filters: a new
  `<media>` section in `content-filters/{domain}.xml` declares which source
  type a domain uses (`<source type="…" kind="video|audio">`, optional
  `<description>`), merged across bundle/admin/user like every other section.
  The per-type logic lives in providers under `lib/Service/Media/Provider/`
  (`ard-mediathek`, `zdf`, `arte`, `youtube-embed`, and the generic `xpath`
  and `json-ld`). A new broadcaster that ships its media file in the page
  markup or in schema.org JSON-LD needs only a `<media>` entry, no code.
- Audio: Deutschlandfunk / Deutschlandfunk Kultur (article audio via
  `data-audio`, live stream excluded) and ARD Sounds (`ardsounds.de.xml`,
  episode file from JSON-LD).
- YouTube articles now play in the reader through the official
  youtube-nocookie embed instead of only linking out.
- Categories `Audio` and `Mixed` next to `Video`: `Mixed` is set automatically
  for text articles with a media source (with fewer than 80 words the article
  counts as a pure `Audio`/`Video` page instead). Sidebar group "Audio",
  `contentType=audio` on `GET /api/articles`, `audio` block in
  `GET /api/articles/counts`; `Mixed` counts as a page.
- `GET /api/articles/{id}/media` → `{available, kind, delivery (hls|file|embed),
  variants, defaultIndex}`. Stable sources (files, embeds) are written into the
  content as a `<div class="merlin-media" data-media-*>` marker at save time, so
  they also play offline and on public share links; mediathek HLS streams are
  still resolved per request.
- `MediaPlayer.vue` replaces `VideoPlayer.vue` (HLS via hls.js, now loaded on
  demand; native `<audio>`/`<video>` for files; iframe for embeds).

### Changed
- `GET /api/articles/{id}/video-stream` is deprecated; it keeps its old response
  format (HLS video only) for existing clients.
- CSP: `media-src https:` for direct audio/video files.
- `content-filters/deutschlandfunk.kultur.de.xml` renamed to
  `deutschlandfunkkultur.de.xml` - under the old name it never matched the
  domain, so its rules were not applied at all until now.

### Fixed
- Video/audio pages without `og:title` (e.g. YouTube's consent page) no longer
  abort the extraction with a TypeError.

## [1.0.9]

### Fixed
- `ExtensionController::add()` (the Pocket-compatible browser-extension save
  endpoint) never persisted `isPaywalled`/`paywallSubscribeUrl` at all - it
  has its own separate copy of the extraction-result-to-Article mapping,
  independent of `ArticleController::create()`, which was already correct.
  Articles saved through this endpoint always got `isPaywalled = false`
  regardless of what the content filter detected. Confirmed no other copies
  of this mapping exist (`grep` for `$extracted['content']` across `lib/`).

## [1.0.8]

### Fixed
- `isPaywalled`/`paywallSubscribeUrl` were only added to the admin content-filter
  test panel (1.0.7), not to the separate Personal-Settings test panel
  (`UserContentFilterController::test()` / `PersonalFilterTestPanel.vue`) -
  the two panels are backed by distinct controllers with their own field
  whitelist, so fixing one silently left the other behind.

## [1.0.7]

### Added
- Generic paywall detection via `<paywall><marker xpath>`/`<subscribe url>` in
  the content-filter schema, for domains without `<login>` credential support:
  `Article.isPaywalled`/`paywallSubscribeUrl`, content no longer persisted for
  such articles, and both fields surfaced in the admin "Test run" panel.
  Version bump is required for Nextcloud to serve the updated admin JS bundle
  and pick up the new fields (assets/routes are cached and keyed by app
  version, see 1.0.6 below).

## [1.0.6]

### Added
- `GET /api/storage`: per-user database storage usage (article + highlight
  text size), used by the iOS app's Settings screen to show server and
  local cache size side by side. Version bump is required for Nextcloud to
  pick up the new route (route table is cached and keyed by app version).

## [1.0.5]

### Added
- Paywall subscription login (e.g. Tagesspiegel Plus): encrypted per-user
  credentials, automatic login and session-cookie injection when fetching
  articles, plus a "Paywall subscriptions" section in Personal Settings to
  connect/disconnect an account. Version bump is required for Nextcloud to
  pick up the new `/api/user/site-credentials*` routes (route table is
  cached and keyed by app version).

## [1.0.4]

First version that will be submitted to the Nextcloud App Store.

### Added
- Save articles via URL with automatic content extraction (around 60 bundled
  content filters)
- Distraction-free reading view with dark mode and customizable typography
- Tags, favorites, archive, and full-text search
- Export articles as HTML
- Pocket-compatible API for browser extensions
- Text-to-speech (TTS) via a local Piper pipeline
- `author` override parameter for the Pocket-compatible add endpoint
  (`ExtensionController::add()`), alongside the existing `title` parameter

### Fixed
- A `title` sent by a browser extension when saving an article was discarded
  once content extraction finished (it only ever reached the transient
  placeholder article); caller-supplied `title`/`author` now win over the
  extracted values
