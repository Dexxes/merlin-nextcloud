# Datenschutzerklärung – Merlin-Server (Nextcloud-App und Standalone)

*English version below.*

Stand: 27. Dezember 2026

## Kurz gesagt

Merlin läuft auf einem Server, den du oder dein Administrator betreibt. Gespeicherte Inhalte bleiben dort. Die Software enthält keine Werbung und keine Analyse- oder Tracking-Werkzeuge. An die Entwickler geht nur etwas, wenn du einen Artikel meldest und der Server Meldungen weiterleitet (Voreinstellung).

## Verantwortlicher

Für die Daten auf einem Merlin-Server ist verantwortlich, wer ihn betreibt.

Für Meldungen, die an merlin.dexxes.de gehen: Julian von Bülow, Entwickler von Merlin. Kontakt: <jvb@live.de>.

## Was der Server speichert

- **Konto** (nur Standalone): Benutzername, E-Mail-Adresse, Hash des Passworts, App-Tokens. In Nextcloud verwaltet Nextcloud die Konten.
- **Inhalte:** gespeicherte Artikel und Dateien, Tags, Favoriten, Lesepositionen, Markierungen, Kommentare, Erinnerungen, eigene Content-Filter und Einstellungen.
- **Lesestatistik:** wann und womit ein Artikel gespeichert, gelesen (mit Dauer und Fortschritt) und archiviert wurde. Standorte, so genau wie das Gerät sie liefert, nur von Geräten und Browsern, auf denen du das Erfassen eingeschaltet hast. Beim Löschen eines Artikels bleiben die Einträge ohne Titel und Adresse erhalten, die Website (Domain), die Art des Inhalts und die Lesezeit bleiben. Die Aufzeichnung lässt sich abschalten, Statistik und Orte lassen sich löschen.
- **Freigaben:** Share-Links mit Ablaufdatum und gegebenenfalls Passwort-Hash. Wer über einen Link kommentiert, gibt einen Namen an, der mit den Kommentaren gespeichert wird.
- **Abos von Nachrichtenseiten:** Zugangsdaten und Sitzungs-Cookies, verschlüsselt. Sie werden nur zur Anmeldung bei der jeweiligen Seite genutzt.
- **Schutz vor Missbrauch** (nur Standalone): IP-Adresse und Zeitpunkt von Anmeldeversuchen und Anfragen an öffentliche Adressen, in der Regel höchstens 12 Stunden.
- **Protokolle:** Fehler und Warnungen im Log des Servers. Zugriffsprotokolle des Webservers richtet der Betreiber ein.

Wie lange Daten bleiben, legt der Betreiber fest. Für archivierte Artikel gibt es eine einstellbare Löschfrist.

## Verbindungen zu Dritten

**Vom Server aus:** Beim Speichern eines Links ruft der Server die Seite ab, dazu je nach Inhalt Schnittstellen der Anbieter (zum Beispiel Mediatheken, Bluesky, Mastodon, TikTok). Diese sehen die IP-Adresse des Servers. Sind Zugangsdaten für eine Seite hinterlegt, meldet der Server sich dort damit an. E-Mails zur Registrierung oder zum Zurücksetzen des Passworts verschickt der Server über den eingerichteten Mailserver. Die Vorlese-Funktion läuft auf dem Server selbst.

**Aus deinem Browser:** Bilder, Videos und eingebettete Inhalte in Artikeln werden von den jeweiligen Anbietern geladen. Diese sehen dabei deine IP-Adresse. Links wie „Über archive.ph öffnen“ führen erst beim Anklicken zur jeweiligen Website.

Im Browser speichert Merlin ein Sitzungs-Cookie und Einstellungen der Oberfläche, etwa Lese- und Wiedergabepositionen.

**Karte in der Lesestatistik:** Sind Orte erfasst, lädt dein Browser bzw. die App die Kartenbilder direkt von der OpenStreetMap Foundation (tile.openstreetmap.org). Diese sieht dabei deine IP-Adresse, die Adresse deines Merlin-Servers und welchen Kartenausschnitt du ansiehst, also die Gegend deiner Orte. Es gilt ihre [Datenschutzerklärung](https://osmfoundation.org/wiki/Privacy_Policy).

## Artikel melden

Der Melde-Dialog zeigt vor dem Absenden, an wen die Meldung geht.

**An die Merlin-Entwickler** (Voreinstellung): Übertragen werden die Adresse des Artikels, dein Kommentar und eine zufällige Kennung des Servers (UUID). Name, Konto und E-Mail-Adresse werden nicht übertragen. Die Kennung dient dazu, Meldungen einer Instanz gemeinsam zu löschen oder sie zu sperren. merlin.dexxes.de speichert Adresse, Kommentar, Kennung und Zeitpunkt, bis die Entwickler die Meldung löschen. Die IP-Adresse des sendenden Servers wird dort kurzzeitig festgehalten, um die Zahl der Meldungen zu begrenzen. Ist der Empfänger nicht erreichbar, wartet die Meldung auf dem sendenden Server.

**An den Administrator:** Bearbeitet der Server Meldungen selbst, werden Adresse und Kommentar nur dort gespeichert, bis der Administrator sie löscht. Er kann einem Skript mit einem Lese-Token Zugriff darauf geben.

Schreib keine persönlichen Angaben in den Kommentar.

## Deine Rechte

Nach der DSGVO hast du das Recht auf Auskunft, Berichtigung, Löschung, Einschränkung der Verarbeitung, Datenübertragbarkeit und Widerspruch. Außerdem kannst du dich bei einer Datenschutz-Aufsichtsbehörde beschweren. Wende dich dafür an den Betreiber des Servers, bei Meldungen an merlin.dexxes.de an die oben genannte Adresse. Meldungen tragen keinen Namen, nenne für Anfragen dazu die gemeldete Adresse.

## Apps

Für die Apps gelten eigene Erklärungen: [iOS](https://github.com/Dexxes/merlin-ios/blob/main/PRIVACY.md), [Android](https://github.com/Dexxes/merlin-android/blob/main/PRIVACY.md).

---

# Privacy Policy – Merlin server (Nextcloud app and standalone)

Last updated: 27 December 2026

## In short

Merlin runs on a server operated by you or your administrator. Saved content stays there. The software contains no advertising and no analytics or tracking tools. Something reaches the developers only if you report an article and the server forwards reports (the default).

## Controller

Whoever operates a Merlin server is responsible for the data on it.

For reports sent to merlin.dexxes.de: Julian von Bülow, developer of Merlin. Contact: <jvb@live.de>.

## What the server stores

- **Account** (standalone only): user name, email address, password hash, app tokens. In Nextcloud, Nextcloud manages the accounts.
- **Content:** saved articles and files, tags, favorites, reading positions, highlights, comments, reminders, your own content filters and settings.
- **Reading statistics:** when and with what an article was saved, read (with duration and progress) and archived. Locations, as precise as the device provides them, only from devices and browsers where you switched recording on. Deleting an article keeps the entries without title and address; the website (domain), the kind of content and the reading time remain. Recording can be switched off, and statistics and places can be deleted.
- **Shares:** share links with expiry date and, if set, a password hash. Whoever comments through a link enters a name, which is stored with the comments.
- **News site subscriptions:** credentials and session cookies, encrypted. They are used only to sign in to the respective site.
- **Abuse protection** (standalone only): IP address and time of sign-in attempts and requests to public addresses, usually for no longer than 12 hours.
- **Logs:** errors and warnings in the server log. Web server access logs are set up by the operator.

The operator decides how long data is kept. Archived articles have a configurable retention period.

## Connections to third parties

**From the server:** when you save a link, the server fetches the page and, depending on the content, the providers' interfaces (for example media libraries, Bluesky, Mastodon, TikTok). They see the server's IP address. If credentials are stored for a site, the server signs in there with them. Registration and password reset emails are sent through the configured mail server. Read aloud runs on the server itself.

**From your browser:** images, videos and embedded content in articles are loaded from their providers, which see your IP address. Links such as "Open via archive.ph" go to the website only when you click them.

In the browser, Merlin stores a session cookie and interface settings such as reading and playback positions.

**Map in the reading statistics:** if places are recorded, your browser or app loads the map images directly from the OpenStreetMap Foundation (tile.openstreetmap.org). It sees your IP address, the address of your Merlin server and which part of the map you look at, which is the area of your places. Its [privacy policy](https://osmfoundation.org/wiki/Privacy_Policy) applies.

## Reporting articles

The report dialog shows who receives the report before you send it.

**To the Merlin developers** (default): the article's address, your comment and a random ID of the server (UUID) are sent. Your name, account and email address are not sent. The ID is used to delete an instance's reports together or to block it. merlin.dexxes.de stores address, comment, ID and time until the developers delete the report. It keeps the sending server's IP address for a short time to limit the number of reports. If the recipient cannot be reached, the report waits on the sending server.

**To the administrator:** if the server handles reports itself, address and comment are stored only there until the administrator deletes them. The administrator can give a script access with a read token.

Do not put personal details in the comment.

## Your rights

Under the GDPR you have the right of access, rectification, erasure, restriction of processing, data portability and objection, and you can complain to a data protection authority. Contact the server's operator, or the address above for reports sent to merlin.dexxes.de. Reports carry no name, so quote the reported address in requests about them.

## Apps

The apps have their own policies: [iOS](https://github.com/Dexxes/merlin-ios/blob/main/PRIVACY.md), [Android](https://github.com/Dexxes/merlin-android/blob/main/PRIVACY.md).
