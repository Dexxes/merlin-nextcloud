# Merlin

A cross-platform read-it-later app with two server variants: a Nextcloud app, or a standalone server without Nextcloud (Docker image or tarball). Both share one core, one API and one web interface. Articles land in a clean, ad-free reading view via browser extension, mobile apps, or a direct link – synced across all your devices.

Born out of frustration with Mozilla killing off Pocket.

## Platforms

| Directory | Platform | Stack |
|---|---|---|
| [`merlin-nextcloud`](https://github.com/Dexxes/merlin-nextcloud) `nextcloud/` | Nextcloud app (backend + web UI) | PHP 8.5–8.6, Nextcloud 33–35, Vue 3, OCP framework |
| [`merlin-nextcloud`](https://github.com/Dexxes/merlin-nextcloud) `standalone/` | Standalone server (backend + web UI, no Nextcloud) | PHP 8.5, no framework, SQLite; Docker image `ghcr.io/dexxes/merlin-standalone` |
| [`merlin-standalone-server`](https://github.com/Dexxes/merlin-standalone-server) (to be archived) | old standalone server, replaced by `standalone/` | – |
| [`merlin-ios`](https://github.com/Dexxes/merlin-ios) | iOS 18+ | Swift 6, SwiftUI, AVFoundation, SPM |
| `merlin-ipad` (unreleased) | iPadOS 15+ | like iOS (own, lower deployment target) |
| [`merlin-android`](https://github.com/Dexxes/merlin-android) | Android 6.0+ (minSdk 23, target 34) | Kotlin, Jetpack Compose  |
| [`merlin-firefox`](https://github.com/Dexxes/merlin-firefox) | Firefox | JS/WebExtension |
| `merlin-chrome` (unreleased) | Chrome/Edge (Manifest V3) | JS/WebExtension |
| [`merlin-thunderbird`](https://github.com/Dexxes/merlin-thunderbird) | Thunderbird 115+ | JS |

## Features

### Core features
- **Save articles**: Add via URL, automatic content extraction
- **Distraction-free reading**: Text and images; no ads, no clutter
- **Tags & organization**: Categorize and filter articles
- **Full-text search**: Across title, content, and author
- **Favorites** and **archive**

### Reading experience
- **Dark mode**: Light, dark, or automatic (follows system setting)
- **Customizable typography**: Font size, font family, line height, content width
- **Reading time estimate** per article
- **Responsive design** for desktop, tablet, and mobile

### Text-to-speech (TTS)
Articles can be read aloud via the local [merlin-tts](https://github.com/Dexxes/merlin-tts) service (currently via the iOS/iPadOS app). The server extracts the plain text, expands German abbreviations, and streams the audio directly to the client.

### Additional features
- **Browser extensions** for Firefox and Chrome/Edge
- **Thunderbird extension** for sharing links from emails

## Requirements

**Nextcloud app:** Nextcloud 33–35, PHP 8.5–8.6, MySQL/MariaDB, PostgreSQL or SQLite.

**Standalone server:** Docker, or PHP 8.5+ with SQLite and a web server (nginx/Apache with PHP-FPM). Existing installations of the old `merlin-standalone-server` are not migrated.

Both variants report their features at `GET /api/capabilities`; clients switch features on from there.

Details on installation, the build process, and the optional TTS pipeline are in **[INSTALLATION.md](INSTALLATION.md)**, architecture in **[STRUCTURE.md](STRUCTURE.md)**.

## Credits

- Built with the [Nextcloud App Framework](https://docs.nextcloud.com/server/latest/developer_manual/)
- Content extraction with [fivefilters/readability.php](https://github.com/fivefilters/readability.php)
- RSS parsing with [SimplePie](https://simplepie.org/)
- UI components from [@nextcloud/vue](https://nextcloud-vue-components.netlify.app/)
- Speech synthesis by [merlin-tts](https://github.com/Dexxes/merlin-tts) with [Piper](https://github.com/OHF-Voice/piper1-gpl) and [Paradee](https://github.com/sahilmahendrakar/paradee)
