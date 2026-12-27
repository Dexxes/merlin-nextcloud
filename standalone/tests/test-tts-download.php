<?php

declare(strict_types=1);

/**
 * Vorlesen über HTTP (Core Service\TtsStreamService): normaler Stream,
 * download=1 mit Schlussmarke, abgebrochene Übertragung ohne Marke. Statt des
 * Piper-Daemons läuft support/fake-tts-daemon.php auf einem freien Port
 * (Einstellung tts_url).
 *
 * Aufruf: php standalone/tests/test-tts-download.php
 */

require_once dirname(__DIR__) . '/vendor/autoload.php';
require_once __DIR__ . '/support/TestServer.php';

use Merlin\Core\Service\TtsStreamService;
use Merlin\Standalone\Tests\TestServer;

$failures = 0;
function check(bool $ok, string $label, string $detail = ''): void {
	global $failures;
	echo ($ok ? 'ok   ' : 'FAIL ') . $label . ($ok || $detail === '' ? '' : " ({$detail})") . "\n";
	if (!$ok) {
		$failures++;
	}
}

$probe = stream_socket_server('tcp://127.0.0.1:0');
$address = (string) stream_socket_get_name($probe, false);
fclose($probe);

$daemon = proc_open(
	[PHP_BINARY, '-S', $address, __DIR__ . '/support/fake-tts-daemon.php'],
	[['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']],
	$pipes,
);

$server = new TestServer('merlin-tts', ['tts_url' => "http://{$address}/"]);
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
	$tts = static fn (int $id, string $query = '') => $http('GET', "/api/articles/{$id}/tts?lang=de{$query}", null, $owner);
	$audio = str_repeat('AUDIO', 2000);

	$id = $saved('Erster');
	[$status, , $body] = $tts($id);
	check($status === 200 && $body === $audio, 'Vorlesen streamt das Audio', "{$status} " . strlen($body));
	[$status, , $body] = $tts($id, '&download=1');
	check($status === 200 && $body === $audio . TtsStreamService::END_MARKER, 'download=1 endet mit der Marke', "{$status} " . strlen($body));

	[$status, , $body] = $tts($saved('KAPUTT'), '&download=1');
	check(!str_contains((string) $body, TtsStreamService::END_MARKER), 'abgebrochene Übertragung ohne Marke', (string) $status);
} finally {
	$server->stop();
	proc_terminate($daemon);
}

echo $failures === 0 ? "\nAlle Prüfungen bestanden.\n" : "\n{$failures} Prüfung(en) fehlgeschlagen.\n";
exit($failures === 0 ? 0 : 1);
