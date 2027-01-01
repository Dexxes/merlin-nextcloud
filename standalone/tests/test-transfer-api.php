<?php

declare(strict_types=1);

/**
 * Import und Export (core/src/Api/TransferApi) über HTTP: Upload in Stücken,
 * Vorschau, Pakete, Dubletten, Bereinigen, Markierungen, Export.
 *
 *   php standalone/tests/test-transfer-api.php
 */

require_once dirname(__DIR__) . '/vendor/autoload.php';

$failures = 0;
function check(bool $ok, string $label, string $detail = ''): void {
	global $failures;
	echo ($ok ? 'ok   ' : 'FAIL ') . $label . ($ok || $detail === '' ? '' : " ({$detail})") . "\n";
	if (!$ok) {
		$failures++;
	}
}

$root = dirname(__DIR__);
$dir = sys_get_temp_dir() . '/merlin-transfer-' . bin2hex(random_bytes(4));
mkdir($dir, 0700, true);
$probe = stream_socket_server('tcp://127.0.0.1:0');
$name = (string) stream_socket_get_name($probe, false);
$port = (int) substr($name, strrpos($name, ':') + 1);
fclose($probe);
$base = "http://127.0.0.1:{$port}";
file_put_contents($dir . '/config.php', '<?php return ' . var_export([
	'db_path' => $dir . '/merlin.sqlite',
	'log_path' => $dir . '/merlin.log',
	'base_url' => $base,
	'secret' => base64_encode(random_bytes(32)),
], true) . ';');

$cli = static function (string $args) use ($root, $dir): array {
	exec('MERLIN_CONFIG=' . escapeshellarg($dir . '/config.php') . ' ' . escapeshellarg(PHP_BINARY) . ' '
		. escapeshellarg($root . '/bin/merlin') . ' ' . $args . ' 2>&1', $out, $code);
	return [$code, implode("\n", $out)];
};
[$code, $out] = $cli('migrate');
check($code === 0, 'bin/merlin migrate', $out);
[$code, $out] = $cli('create-admin --username=admin --email=admin@example.org --password=geheim123');
check($code === 0, 'bin/merlin create-admin', $out);

$server = proc_open(
	[PHP_BINARY, '-S', "127.0.0.1:{$port}", '-t', $root . '/public', $root . '/public/index.php'],
	[0 => ['pipe', 'r'], 1 => ['file', $dir . '/server.log', 'a'], 2 => ['file', $dir . '/server.log', 'a']],
	$pipes,
	null,
	['MERLIN_CONFIG' => $dir . '/config.php'] + getenv(),
);
for ($i = 0; $i < 50; $i++) {
	$socket = @fsockopen('127.0.0.1', $port);
	if ($socket !== false) {
		fclose($socket);
		break;
	}
	usleep(100_000);
}

/** @return array{0: int, 1: mixed, 2: string, 3: array<string, string>} Status, JSON, Body, Header */
$http = static function (string $method, string $path, ?array $json = null, array $headers = [], ?array $form = null, ?string $cookieJar = null, int $timeout = 30, ?string $raw = null) use ($base): array {
	$ch = curl_init($base . $path);
	$sendHeaders = [];
	foreach ($headers as $name => $value) {
		$sendHeaders[] = "{$name}: {$value}";
	}
	if ($json !== null) {
		$sendHeaders[] = 'Content-Type: application/json';
		curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($json));
	} elseif ($form !== null) {
		curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($form));
	} elseif ($raw !== null) {
		$sendHeaders[] = 'Content-Type: application/octet-stream';
		curl_setopt($ch, CURLOPT_POSTFIELDS, $raw);
	}
	if ($cookieJar !== null) {
		curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieJar);
		curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieJar);
	}
	$responseHeaders = [];
	curl_setopt_array($ch, [
		CURLOPT_CUSTOMREQUEST => $method,
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_HTTPHEADER => $sendHeaders,
		CURLOPT_TIMEOUT => $timeout,
		CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$responseHeaders): int {
			if (str_contains($line, ':')) {
				[$name, $value] = explode(':', $line, 2);
				$responseHeaders[strtolower(trim($name))] = trim($value);
			}
			return strlen($line);
		},
	]);
	$body = (string) curl_exec($ch);
	$status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
	return [$status, json_decode($body, true), $body, $responseHeaders];
};

/** Konto anmelden (Session) und ein API-Token anlegen; gibt den Basic-Auth-Header zurück. */
$tokenFor = static function (string $username, string $password) use ($http, $dir): array {
	$jar = $dir . '/cookies-' . $username . '.txt';
	$http('POST', '/login', null, [], ['username' => $username, 'password' => $password], $jar);
	[, $token] = $http('POST', '/account/tokens', ['name' => 'Test'], ['X-Requested-With' => 'XMLHttpRequest'], null, $jar);
	return ['Authorization' => 'Basic ' . base64_encode($username . ':' . ($token['plainText'] ?? ''))];
};

try {
	$admin = $tokenFor('admin', 'geheim123');
	$http('POST', '/admin/users', ['username' => 'bea', 'email' => 'bea@example.org', 'password' => 'passwort1', 'role' => 'user'], $admin);
	$bea = $tokenFor('bea', 'passwort1');

	[$status] = $http('GET', '/api/transfer/formats');
	check($status === 401, 'ohne Anmeldung: 401');
	[$status, $formats] = $http('GET', '/api/transfer/formats', null, $admin);
	check($status === 200 && array_column($formats, 'id') === ['wallabag', 'instapaper', 'matter', 'readwise', 'raindrop', 'pinboard'], 'Formate', json_encode($formats));

	/** Datei in zwei Stücken hochladen und analysieren. */
	$upload = static function (string $content, array $user) use ($http): array {
		[$status, $created] = $http('POST', '/api/transfer/import', null, $user);
		check($status === 201 && isset($created['id']), 'Upload anlegen', json_encode($created));
		$id = (string) $created['id'];
		$half = intdiv(strlen($content), 2);
		foreach ([0 => substr($content, 0, $half), $half => substr($content, $half)] as $offset => $part) {
			[$status, $answer] = $http('POST', "/api/transfer/import/{$id}/chunk?offset={$offset}", null, $user, null, null, 30, $part);
			check($status === 200, "Stück ab {$offset}", json_encode($answer));
		}
		[$status, $summary] = $http('POST', "/api/transfer/import/{$id}/analyze", null, $user);
		return [$id, $status, $summary];
	};
	$runAll = static function (string $id, array $user) use ($http): array {
		$total = ['imported' => 0, 'skipped' => 0, 'failed' => 0, 'highlightsMissed' => 0, 'fetch' => []];
		$offset = 0;
		for ($i = 0; $i < 20; $i++) {
			[$status, $batch] = $http('POST', "/api/transfer/import/{$id}/run", ['offset' => $offset], $user);
			check($status === 200, 'Paket angelegt', json_encode($batch));
			foreach (['imported', 'skipped', 'failed', 'highlightsMissed'] as $key) {
				$total[$key] += $batch[$key] ?? 0;
			}
			array_push($total['fetch'], ...($batch['fetch'] ?? []));
			$offset = $batch['nextOffset'] ?? 0;
			if ($batch['done'] ?? true) {
				break;
			}
		}
		return $total;
	};

	$wallabag = json_encode([
		['url' => 'https://example.org/eins', 'title' => 'Eins', 'is_archived' => 1, 'is_starred' => 1,
			'content' => '<p class="x" onclick="alert(1)">Ein wichtiger Satz.</p><script>alert(2)</script><a href="javascript:alert(3)">x</a>',
			'created_at' => '2024-03-01T12:00:00+0000', 'tags' => ['Lesen', 'lesen', 'Web'],
			'annotations' => [['quote' => 'wichtiger Satz', 'text' => 'Meine Notiz'], ['quote' => 'fehlt ganz', 'text' => '']]],
		['url' => 'javascript:alert(1)', 'title' => 'Böse', 'content' => '<p>x</p>', 'is_archived' => 0],
		['url' => 'https://example.invalid/leer', 'title' => 'Ohne Text', 'content' => '', 'is_archived' => 0],
	]);
	[$id, $status, $summary] = $upload($wallabag, $admin);
	check($status === 200 && $summary === ['format' => 'wallabag', 'total' => 3, 'archived' => 1, 'favorites' => 1, 'tags' => 2, 'highlights' => 2, 'withoutContent' => 1],
		'Vorschau Wallabag', json_encode($summary));
	[$status] = $http('POST', "/api/transfer/import/{$id}/run", ['offset' => 0], $bea);
	check($status === 404, 'fremdes Konto sieht den Upload nicht');
	$total = $runAll($id, $admin);
	check($total['imported'] === 2 && $total['failed'] === 1 && $total['highlightsMissed'] === 1 && count($total['fetch']) === 1, 'Wallabag importiert', json_encode($total));
	[$status] = $http('POST', "/api/transfer/import/{$id}/run", ['offset' => 0], $admin);
	check($status === 404, 'nach dem letzten Paket ist die Datei gelöscht');

	[, $archived] = $http('GET', '/api/articles?isArchived=true', null, $admin);
	$one = $archived[0] ?? [];
	check(($one['title'] ?? '') === 'Eins' && ($one['isFavorite'] ?? false) !== false && str_starts_with((string) ($one['createdAt'] ?? ''), '2024-03-01')
		&& str_starts_with((string) ($one['archivedAt'] ?? ''), date('Y')), 'Status, Speicherdatum, Archivdatum = jetzt', json_encode($one));
	check(count($one['tags'] ?? []) === 2, 'zwei Schlagworte', json_encode($one['tags'] ?? null));
	$content = (string) ($one['content'] ?? '');
	check(str_contains($content, 'wichtiger Satz') && !str_contains($content, 'alert') && !str_contains($content, 'class='), 'Inhalt bereinigt', $content);
	[, $highlights] = $http('GET', '/api/articles/' . ($one['id'] ?? 0) . '/highlights', null, $admin);
	check(($highlights[0]['highlightedText'] ?? '') === 'wichtiger Satz' && ($highlights[0]['startOffset'] ?? null) === 4, 'Markierung', json_encode($highlights));
	[, $discussion] = $http('GET', '/api/articles/' . ($one['id'] ?? 0) . '/comments', null, $admin);
	check(str_contains((string) json_encode($discussion), 'Meine Notiz'), 'Notiz als Kommentar', json_encode($discussion));

	// Text nachholen: Titel und Adresse aus der Datei bleiben.
	$fetchId = $total['fetch'][0] ?? 0;
	[$status] = $http('POST', "/api/articles/{$fetchId}/retry-extraction", ['keepImported' => true], $admin);
	[, $empty] = $http('GET', "/api/articles/{$fetchId}", null, $admin);
	check($status === 200 && ($empty['title'] ?? '') === 'Ohne Text' && ($empty['url'] ?? '') === 'https://example.invalid/leer'
		&& ($empty['isProcessing'] ?? null) === false, 'Nachholen', json_encode($empty));

	// Erneuter Import: nichts doppelt, fehlende Texte noch einmal.
	[$id] = $upload($wallabag, $admin);
	$total = $runAll($id, $admin);
	check($total['imported'] === 0 && $total['skipped'] === 2 && $total['fetch'] === [$fetchId], 'erneuter Import', json_encode($total));

	// Pinboard: die Notiz wird Kommentar, der Export ist Lesezeichen-HTML.
	[$id, , $summary] = $upload('[{"href":"https://example.org/pin","description":"Pin","extended":"Pinboard-Notiz","toread":"yes","tags":"web"}]', $admin);
	check(($summary['format'] ?? '') === 'pinboard', 'Vorschau Pinboard', json_encode($summary));
	$total = $runAll($id, $admin);
	[, $discussion] = $http('GET', '/api/articles/' . ($total['fetch'][0] ?? 0) . '/comments', null, $admin);
	check($total['imported'] === 1 && str_contains((string) json_encode($discussion), 'Pinboard-Notiz'), 'Pinboard-Notiz als Kommentar', json_encode($discussion));
	[$status, , $body] = $http('GET', '/api/transfer/export?format=pinboard', null, $admin);
	check($status === 200 && str_contains($body, 'HREF="https://example.org/pin"'), 'Export Pinboard', substr($body, 0, 300));
	$http('DELETE', '/api/articles/' . ($total['fetch'][0] ?? 0), null, $admin);

	// Viele Einträge: mehrere Pakete.
	$csv = "URL,Title,Selection,Folder,Timestamp,Tags\r\n";
	for ($i = 0; $i < 60; $i++) {
		$csv .= "https://example.org/n{$i},N{$i},,Unread," . (1700000000 + $i) . ",\"[\"\"Web\"\"]\"\r\n";
	}
	[$id, $status, $summary] = $upload($csv, $bea);
	check(($summary['format'] ?? '') === 'instapaper' && ($summary['total'] ?? 0) === 60, 'Vorschau Instapaper', json_encode($summary));
	$total = $runAll($id, $bea);
	check($total['imported'] === 60 && count($total['fetch']) === 60, '60 Einträge in Paketen', json_encode($total['imported']));

	[$id, $status, $summary] = $upload('Das ist keine Exportdatei.', $bea);
	check($status === 400 && ($summary['error'] ?? '') === 'import_unknown_format', 'unbekannte Datei', json_encode($summary));
	[$status] = $http('DELETE', '/api/transfer/import', null, $bea);
	check($status === 200, 'Upload verwerfen');
	[$status] = $http('POST', '/api/transfer/import/..%2F..%2Fx/analyze', null, $bea);
	check($status === 404, 'ungültige ID');

	// Export
	[$status, , $body, $headers] = $http('GET', '/api/transfer/export?format=wallabag', null, $admin);
	$exported = json_decode($body, true);
	check($status === 200 && count($exported) === 2 && str_contains($headers['content-disposition'] ?? '', 'merlin-wallabag-'), 'Export Wallabag', substr($body, 0, 300));
	[$status, , $body] = $http('GET', '/api/transfer/export?format=instapaper', null, $bea);
	check($status === 200 && substr_count($body, "\r\n") === 61 && str_contains($body, 'https://example.org/n0,N0,,Unread,1700000000,'), 'Export Instapaper, nur eigene', substr($body, 0, 300));
	[$status] = $http('GET', '/api/transfer/export?format=nix', null, $bea);
	check($status === 400, 'unbekanntes Exportformat');

	$log = (string) file_get_contents($dir . '/server.log');
	check(!preg_match('/Unbehandelter Fehler|PHP (Warning|Notice|Deprecated|Fatal)/', $log), 'keine unbehandelten Fehler im Log', $log);
} finally {
	proc_terminate($server);
	proc_close($server);
	foreach (glob($dir . '/*') ?: [] as $file) {
		is_file($file) && @unlink($file);
	}
	@rmdir($dir . '/imports');
	@rmdir($dir);
}

if ($failures > 0) {
	echo "\n{$failures} Fehler\n";
	exit(1);
}
echo "\nalle Prüfungen ok\n";
