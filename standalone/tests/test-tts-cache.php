<?php

declare(strict_types=1);

/**
 * Zwischenspeicher fürs Vorlesen über HTTP (Core Service\TtsStreamService und
 * TtsCacheService): Treffer, Mitlesen, Download, Abbruch, Archivieren,
 * Löschen, Ablauf. Statt des Piper-Daemons läuft support/fake-tts-daemon.php
 * auf 127.0.0.1:5051.
 *
 * Aufruf: php standalone/tests/test-tts-cache.php
 */

require_once dirname(__DIR__) . '/vendor/autoload.php';
require_once __DIR__ . '/support/TestServer.php';

use Merlin\Core\Service\TtsCacheService;
use Merlin\Standalone\Adapter\LocalTtsCacheDirectory;
use Merlin\Standalone\Tests\TestServer;

$failures = 0;
function check(bool $ok, string $label, string $detail = ''): void {
	global $failures;
	echo ($ok ? 'ok   ' : 'FAIL ') . $label . ($ok || $detail === '' ? '' : " ({$detail})") . "\n";
	if (!$ok) {
		$failures++;
	}
}

$socket = @fsockopen('127.0.0.1', 5051);
if ($socket !== false) {
	echo "Port 5051 ist belegt (läuft ein TTS-Daemon?), Test übersprungen.\n";
	exit(0);
}

$log = (string) tempnam(sys_get_temp_dir(), 'merlin-fake-tts');
$daemon = proc_open(
	[PHP_BINARY, '-S', '127.0.0.1:5051', __DIR__ . '/support/fake-tts-daemon.php'],
	[['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']],
	$pipes,
	null,
	['FAKE_TTS_LOG' => $log, 'PHP_CLI_SERVER_WORKERS' => '4'] + getenv(),
);
// Der Testserver braucht mehrere Worker: ein Request rendert, ein zweiter liest mit.
putenv('PHP_CLI_SERVER_WORKERS=4');

$server = new TestServer('merlin-tts');
[$code, $out] = $server->cli('migrate');
check($code === 0, 'bin/merlin migrate', $out);
[$code, $out] = $server->cli('create-admin --username=admin --email=admin@example.org --password=geheim123');
check($code === 0, 'bin/merlin create-admin', $out);
$server->start();
$http = $server->http(...);

try {
	$owner = $server->tokenFor('admin', 'geheim123');
	$pdo = $server->pdo();
	$insert = $pdo->prepare('INSERT INTO merlin_articles (user_id, url, title, content, excerpt, site_name, reading_time, created_at, updated_at)'
		. " VALUES ('1', ?, ?, ?, NULL, 'example.org', 2, '2026-02-01 10:00:00', '2026-02-01 10:00:00')");
	$saved = static function (string $title) use ($pdo, $insert): int {
		$insert->execute(['https://example.org/' . rawurlencode($title), $title, "<p>{$title}: Ein Satz zum Vorlesen.</p>"]);
		return (int) $pdo->lastInsertId();
	};
	$renders = static fn (): int => count(file($log) ?: []);
	$tts = static fn (int $id, string $query = '') => $http('GET', "/api/articles/{$id}/tts?lang=de{$query}", null, $owner);
	$audio = str_repeat('AUDIO', 2000);

	$id = $saved('Erster');
	[$status, , $body] = $tts($id);
	check($status === 200 && $body === $audio, 'erstes Vorlesen streamt das Audio', "{$status} " . strlen($body));
	usleep(300_000);
	[$status, , $body] = $tts($id);
	check($status === 200 && $body === $audio && $renders() === 1, 'zweites Mal ohne Daemon', "{$status}, {$renders()} Mal gerendert");
	[$status, , $body] = $tts($id, '&download=1');
	check($status === 200 && $body === $audio, 'download=1 liefert die fertige Datei', (string) $status);
	[$status] = $tts($id, '&from=zum+Vorlesen&pos=0.5');
	check($status === 200 && $renders() === 2, '„Ab hier“ wird neu gerendert');
	$tts($id, '&from=zum+Vorlesen&pos=0.5');
	check($renders() === 3, '„Ab hier“ wird nicht gespeichert');

	[$status] = $http('PUT', "/api/articles/{$id}/archive", [], $owner);
	check($status === 200, 'archivieren');
	$tts($id);
	$tts($id);
	check($renders() === 5, 'archiviert: nichts gespeichert', (string) $renders());
	[$status] = $tts($id, '&download=1');
	check($status === 409, 'archiviert: kein Download', (string) $status);

	$before = $renders();
	$id = $saved('Download zuerst');
	[$status] = $tts($id, '&download=1');
	check($status === 202, 'download=1 ohne Audio: 202', (string) $status);
	[$status] = $tts($id, '&download=1');
	check($status === 202, 'während des Renderns: 202', (string) $status);
	[$status, , $body] = $tts($id);
	check($status === 200 && $body === $audio, 'Vorlesen währenddessen liest mit', "{$status} " . strlen((string) $body));
	usleep(300_000);
	[$status, , $body] = $tts($id, '&download=1');
	check($status === 200 && $body === $audio && $renders() === $before + 1, 'danach fertig, einmal gerendert', "{$status}, " . ($renders() - $before));

	$before = $renders();
	$id = $saved('KAPUTT');
	$tts($id);
	usleep(300_000);
	$tts($id);
	check($renders() === $before + 2, 'abgebrochener Stream wird nicht gespeichert', (string) ($renders() - $before));

	$dir = glob(sys_get_temp_dir() . '/*/tts-cache') ?: [];
	$id = $saved('Zum Löschen');
	$tts($id);
	usleep(300_000);
	$files = static fn (int $id): array => glob(sys_get_temp_dir() . "/merlin-tts*/{*/,}tts-cache/{$id}-*.mp3", GLOB_BRACE) ?: [];
	check(count($files($id)) === 1, 'Datei liegt im Datenverzeichnis', implode(',', $dir));
	$cacheDir = $files($id) === [] ? '' : dirname($files($id)[0]);
	$http('DELETE', "/api/articles/{$id}", null, $owner);
	check($files($id) === [], 'Löschen entfernt die Datei');

	$id = $saved('Zum Ablaufen');
	$tts($id);
	usleep(300_000);
	$file = $files($id)[0] ?? '';
	check($file !== '' && touch($file, time() - TtsCacheService::MAX_AGE - 1), 'Datei altern');
	$before = $renders();
	$tts($id);
	check($renders() === $before + 1, 'nach sieben Tagen wird neu gerendert');
	usleep(300_000);
	$cache = new TtsCacheService(new LocalTtsCacheDirectory($cacheDir));
	check($cache->cleanup(time() + TtsCacheService::MAX_AGE + 1) > 0 && $files($id) === [], 'Aufräumen entfernt Abgelaufenes');
} finally {
	$server->stop();
	proc_terminate($daemon);
	@unlink($log);
}

echo $failures === 0 ? "\nAlle Prüfungen bestanden.\n" : "\n{$failures} Prüfung(en) fehlgeschlagen.\n";
exit($failures === 0 ? 0 : 1);
