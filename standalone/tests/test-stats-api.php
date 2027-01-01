<?php

declare(strict_types=1);

/**
 * Lesestatistik über HTTP: Speichern mit Gerät und Ort, Archivieren,
 * Lesesitzungen, nachgereichter Ort, eigene Orte, Auswertung, Löschen eines
 * Artikels (Statistik bleibt), Statistik löschen, Trennung zwischen Konten,
 * Nachtragen vorhandener Artikel.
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
$dir = sys_get_temp_dir() . '/merlin-stats-' . bin2hex(random_bytes(4));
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
$http = static function (string $method, string $path, ?array $json = null, array $headers = [], ?array $form = null, ?string $cookieJar = null, int $timeout = 30) use ($base): array {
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
	$pdo = new PDO('sqlite:' . $dir . '/merlin.sqlite');

	// Ein vorhandener, schon archivierter Artikel wird nachgetragen.
	$pdo->exec("INSERT INTO merlin_articles (user_id, url, title, content, reading_time, is_archived, created_at, updated_at, archived_at, published_at)"
		. " VALUES ('1', 'https://www.alt.example/a', 'Alt', 'x', 10, 1, '2026-03-02 08:00:00', '2026-03-04 08:00:00', '2026-03-04 08:00:00', '2026-03-01 08:00:00')");
	$oldId = (int) $pdo->lastInsertId();

	$here = ['client' => 'android', 'lat' => 52.520008, 'lon' => 13.404954, 'accuracy' => 4.6, 'tzOffset' => 60];
	[$status, $a] = $http('POST', '/api/articles', ['url' => 'https://example.invalid/neu', 'context' => $here], $admin);
	check($status === 202, 'Speichern mit context', json_encode($a));
	$id = (int) $a['id'];
	[, $b] = $http('POST', '/api/articles', ['url' => 'https://other.invalid/b', 'context' => ['client' => 'ios']], $admin);
	$bId = (int) $b['id'];
	// Ort nachreichen
	[, $r] = $http('POST', '/api/stats/events', ['events' => [['type' => 'locate', 'eventType' => 'save', 'articleId' => $bId,
		'context' => ['lat' => 48.137154, 'lon' => 11.576124, 'accuracy' => 8]]]], $admin);
	check(($r['accepted'] ?? null) === 1, 'locate', json_encode($r));

	$read = ['type' => 'read', 'articleId' => $id, 'duration' => 120, 'progress' => 0.95, 'key' => 'k1', 'context' => $here];
	[, $r] = $http('POST', '/api/stats/events', ['events' => [$read, $read, ['type' => 'read', 'articleId' => $id, 'duration' => 1]]], $admin);
	check(($r['accepted'] ?? null) === 1, 'Lesesitzung einmal, zu kurze nicht', json_encode($r));
	[, $r] = $http('POST', '/api/stats/events', ['events' => [$read]], $bea);
	check(($r['accepted'] ?? null) === 0, 'fremder Artikel wird ignoriert', json_encode($r));

	$http('PUT', "/api/articles/{$id}/archive", ['context' => $here], $admin);

	[$status, $place] = $http('POST', '/api/stats/places', ['name' => 'Büro', 'lat' => 52.5201, 'lon' => 13.405, 'radius' => 200], $admin);
	check($status === 201 && isset($place['id']), 'eigenen Ort anlegen', json_encode($place));

	[$status, $s] = $http('GET', '/api/stats?tzOffset=60', null, $admin);
	check($status === 200 && $s['totals'] === ['saved' => 3, 'opened' => 1, 'sessions' => 1, 'finished' => 1, 'archived' => 2, 'readSeconds' => 120], 'Summen', json_encode($s['totals'] ?? $s));
	$sites = array_column($s['sites'], null, 'domain');
	check(isset($sites['alt.example'], $sites['example.invalid'], $sites['other.invalid']) && $sites['example.invalid']['opened'] === 1
		&& $sites['example.invalid']['seconds'] === 120, 'Seiten ohne www.', json_encode($s['sites']));
	$places = $s['places'];
	check($places['hasLocations'] && ($places['list'][0]['name'] ?? null) === 'Büro' && $places['list'][0]['save'] === 1
		&& $places['list'][0]['read'] === 1 && $places['list'][0]['archive'] === 1 && count($places['list']) === 2, 'Orte', json_encode($places));
	check(abs($places['list'][1]['lat'] - 48.137154) < 1e-6, 'volle Genauigkeit', json_encode($places['list'][1]));
	check($s['pile']['open'] === 1 && $s['lag']['saveToArchiveDays'] !== null && $s['lag']['publishToSaveDays'] == 1, 'Stapel und Wartezeiten', json_encode([$s['pile'], $s['lag']]));
	check(array_sum(array_map('array_sum', $s['heatmap']['save'])) === 3 && $s['heatmap']['save'][0][9] >= 1, 'Wochentag/Stunde', json_encode($s['heatmap']['save'][0]));
	check(array_column($s['clients'], 'count', 'name') == ['android' => 1, 'ios' => 1], 'Clients', json_encode($s['clients']));

	[$status] = $http('DELETE', "/api/articles/{$id}", null, $admin);
	check($status === 200, 'Artikel löschen');
	[, $s] = $http('GET', '/api/stats', null, $admin);
	$sites = array_column($s['sites'], null, 'domain');
	check(($sites['example.invalid']['saved'] ?? 0) === 1 && $s['totals']['saved'] === 3, 'Statistik bleibt nach dem Löschen', json_encode($s['sites']));

	[, $other] = $http('GET', '/api/stats', null, $bea);
	check(($other['totals']['saved'] ?? null) === 0 && $other['places']['list'] === [], 'anderes Konto sieht nichts', json_encode($other['totals']));

	$http('DELETE', '/api/stats?what=locations', null, $admin);
	[, $s] = $http('GET', '/api/stats', null, $admin);
	check($s['places']['hasLocations'] === false && $s['places']['named'] === [] && $s['totals']['saved'] === 3, 'nur Orte löschen', json_encode($s['places']));

	sleep(1);
	$http('DELETE', '/api/stats', null, $admin);
	[, $s] = $http('GET', '/api/stats', null, $admin);
	check($s['totals']['saved'] === 0, 'Statistik löschen, ohne Nachtragen alter Artikel', json_encode($s['totals']));

	[, $set] = $http('PUT', '/api/settings', ['statsEnabled' => false], $admin);
	check(($set['settings']['statsEnabled'] ?? null) === false, 'abschalten', json_encode($set));
	$http('POST', '/api/articles', ['url' => 'https://example.invalid/aus'], $admin);
	sleep(1);
	$http('PUT', '/api/settings', ['statsEnabled' => true], $admin);
	[, $s] = $http('GET', '/api/stats', null, $admin);
	check($s['enabled'] === true && $s['totals']['saved'] === 0, 'was im abgeschalteten Zustand geschah, bleibt draußen', json_encode($s['totals']));
} finally {
	proc_terminate($server);
	proc_close($server);
	if ($failures === 0) {
		exec('rm -rf ' . escapeshellarg($dir));
	} else {
		echo "Reste in {$dir}\n";
	}
}

echo $failures === 0 ? "\nAlle Prüfungen bestanden.\n" : "\n{$failures} Prüfungen fehlgeschlagen.\n";
exit($failures === 0 ? 0 : 1);
