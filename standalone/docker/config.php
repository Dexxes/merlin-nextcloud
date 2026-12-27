<?php

declare(strict_types=1);

// Konfiguration des Docker-Images aus Umgebungsvariablen. Wer mehr einstellen
// will, legt /data/config.php an (Vorlage: config/config.sample.php); dann
// gilt nur diese Datei.
$env = static fn (string $name, string $default = ''): string => (string) (getenv($name) ?: $default);

return [
	'db_path' => '/data/merlin.sqlite',
	'log_path' => '/data/merlin.log',
	'files_path' => '/data/files',
	'base_url' => rtrim($env('MERLIN_BASE_URL', 'http://localhost:8080'), '/'),
	'base_path' => $env('MERLIN_BASE_PATH', '/'),
	// Leerzeichen- oder kommagetrennt, z. B. "172.16.0.0/12" (Docker-Netz).
	'trusted_proxies' => $env('MERLIN_TRUSTED_PROXIES'),
	// Adresse von merlin-tts, siehe docker-compose.tts.yml.
	'tts_url' => $env('MERLIN_TTS_URL', 'http://127.0.0.1:5051'),
	'user_quota' => $env('MERLIN_USER_QUOTA', '100M'),
	'session_idle_timeout' => (int) $env('MERLIN_SESSION_IDLE_TIMEOUT', '28800'),
	'mail' => [
		'from_address' => $env('MERLIN_MAIL_FROM', 'merlin@localhost'),
		'from_name' => $env('MERLIN_MAIL_FROM_NAME', 'Merlin'),
		// Ohne MERLIN_SMTP_HOST kein Mailversand (das Image hat keinen Sendmail).
		'transport' => $env('MERLIN_SMTP_HOST') !== '' ? 'smtp' : 'none',
		'smtp' => [
			'host' => $env('MERLIN_SMTP_HOST'),
			'port' => (int) $env('MERLIN_SMTP_PORT', $env('MERLIN_SMTP_ENCRYPTION') === 'tls' ? '465' : '587'),
			'encryption' => $env('MERLIN_SMTP_ENCRYPTION', 'starttls'),
			'username' => $env('MERLIN_SMTP_USER'),
			// Der Entrypoint legt MERLIN_SMTP_PASSWORD in dieser Datei ab.
			'password_file' => $env('MERLIN_SMTP_PASSWORD_FILE', '/data/smtp-password'),
		],
	],
	// Der Entrypoint legt MERLIN_INVITE_PASSWORDS in dieser Datei ab.
	'invite_passwords' => (string) @file_get_contents('/data/invite-passwords'),
	// Ohne MERLIN_SECRET erzeugt der Container beim ersten Start /data/secret.
	'secret' => $env('MERLIN_SECRET') ?: trim((string) @file_get_contents('/data/secret')),
	// Der Container ruft bin/merlin cron stündlich selbst auf.
	'background_jobs' => 'cron',
	'log_level' => $env('MERLIN_LOG_LEVEL', 'info'),
];
