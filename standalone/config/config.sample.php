<?php

declare(strict_types=1);

// Nach config.php kopieren und anpassen (config.php ist gitignored).
// Statt config/config.php kann die Umgebungsvariable MERLIN_CONFIG auf eine
// andere Datei zeigen (Docker, Tests).
return [
	// SQLite-Datenbank und Logdatei. Das Verzeichnis muss für den Webserver
	// beschreibbar sein (SQLite legt daneben -wal- und -shm-Dateien an).
	'db_path' => __DIR__ . '/../data/merlin.sqlite',
	'log_path' => __DIR__ . '/../data/merlin.log',

	// Ablage für Merlin Dateien (Uploads vom Handy). Ohne Angabe: Ordner
	// files/ neben der Datenbank. Muss für den Webserver beschreibbar sein und
	// darf nicht im Webroot liegen.
	// 'files_path' => __DIR__ . '/../data/files',

	// Basis-URL des Servers ohne Schrägstrich am Ende: für Links in Mails,
	// signierte Links und absolute Bild-URLs (auch bei CLI-Aufrufen).
	'base_url' => 'https://merlin.example.com',

	// Basis-Pfad, falls der Server unter einem Unterpfad läuft (z. B.
	// '/tools/merlin'). Der Router zieht ihn von REQUEST_URI ab.
	'base_path' => '/',

	// Reverse-Proxys vor dem Server (IPs oder CIDR, z. B. '172.16.0.0/12'
	// für ein Docker-Netz). Nur Anfragen von dort dürfen mit X-Forwarded-For
	// die Client-Adresse (Rate-Limits, Brute-Force-Bremse) und mit
	// X-Forwarded-Proto HTTPS angeben. Leer: Client-Adresse ist immer die
	// Verbindungsadresse (hinter einem Proxy also die des Proxys, alle Limits
	// zählen dann gemeinsam), X-Forwarded-Proto gilt wie bisher von jedem.
	'trusted_proxies' => [],

	// Speicherkontingent je Konto für „Merlin Dateien“ (alle Dateien plus
	// laufende Chunked Uploads): Bytes oder mit K/M/G, 0 = unbegrenzt.
	// Volle Kontingente beantwortet der Upload mit 507.
	'user_quota' => '100M',

	// Adresse des Vorlese-Dienstes merlin-tts.
	'tts_url' => 'http://127.0.0.1:5051',

	// Abmeldung nach so vielen Sekunden ohne Anfrage (Standard 8 Stunden).
	'session_idle_timeout' => 28800,

	// Mailversand für Passwort-Reset und die Bestätigung offener
	// Registrierungen. transport: 'smtp', 'sendmail' (PHPs mail() über den
	// lokalen Sendmail/Postfix, Standard) oder 'none' (kein Versand: offene
	// Registrierung gesperrt, "Passwort vergessen" verweist an den Admin).
	'mail' => [
		'from_address' => 'merlin@example.com',
		'from_name' => 'Merlin',
		'transport' => 'sendmail',
		// Nur mit 'transport' => 'smtp':
		'smtp' => [
			'host' => 'smtp.example.com',
			// 'starttls' (Port 587), 'tls' (Port 465) oder 'none' (nur Relay im eigenen Netz)
			'encryption' => 'starttls',
			'port' => 587,
			'username' => 'merlin@example.com',
			'password' => '',
			// statt password: Datei mit dem Passwort (z. B. Docker-Secret)
			// 'password_file' => '/run/secrets/smtp_password',
		],
		// Nur für Entwicklung: Mails als JSON-Zeilen in diese Datei.
		// 'file' => '/tmp/merlin-mails.log',
	],

	// Einladungspasswörter (mindestens 8 Zeichen, ohne Leerzeichen und Komma).
	// Ist hier etwas eingetragen, kann sich nur registrieren, wer eines davon
	// angibt, unabhängig von der Freigabe in der Verwaltung. Die
	// Bestätigungsmail bleibt Pflicht, also 'mail' einrichten.
	// 'invite_passwords' => ['bitte-selbst-waehlen'],

	// Gültigkeit von Passwort-Reset-Tokens in Sekunden.
	'password_reset_ttl' => 3600,

	// Instanz-Geheimnis: 32 Byte, base64. Verschlüsselt Paywall-Zugangsdaten
	// (Port Crypto) und signiert Links (Port InstanceSecret). Erzeugen mit
	//   php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"
	// Nach dem ersten Einsatz nicht mehr ändern, sonst sind gespeicherte
	// Zugangsdaten unlesbar.
	'secret' => '',

	// Tägliche Aufgaben (Löschfrist für archivierte Artikel, abgelaufene
	// Share-Links): 'web' holt sie beim Öffnen des Readers nach, sobald der
	// letzte Lauf 24 Stunden zurückliegt; 'cron', wenn der System-Cron
	//   0 * * * * php /pfad/zu/standalone/bin/merlin cron
	// sie übernimmt (beide Wege laufen höchstens einmal am Tag).
	'background_jobs' => 'web',

	// Mindeststufe für die Logdatei: debug, info, notice, warning, error.
	'log_level' => 'info',
];
