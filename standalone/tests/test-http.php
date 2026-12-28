<?php

declare(strict_types=1);

/**
 * Ende-zu-Ende-Test des Standalone-Servers über HTTP: startet den
 * eingebauten PHP-Server mit einer frischen SQLite-Datenbank und spielt
 * durch, was die Clients brauchen: /api/capabilities, Admin anlegen
 * (bin/merlin), Login Flow v2 wie in den Browser-Erweiterungen und Apps,
 * Basic Auth mit dem Token, Admin-Nutzerverwaltung, Löschen eines Kontos
 * samt seiner merlin_*-Zeilen, Bilder unter /img/.
 *
 * Aufruf: php standalone/tests/test-http.php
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
$dir = sys_get_temp_dir() . '/merlin-http-' . bin2hex(random_bytes(4));
mkdir($dir, 0700, true);
$port = 0;
$probe = stream_socket_server('tcp://127.0.0.1:0');
$port = (int) substr((string) stream_socket_get_name($probe, false), strrpos((string) stream_socket_get_name($probe, false), ':') + 1);
fclose($probe);
$base = "http://127.0.0.1:{$port}";
file_put_contents($dir . '/config.php', '<?php return ' . var_export([
	'db_path' => $dir . '/merlin.sqlite',
	'log_path' => $dir . '/merlin.log',
	'base_url' => $base,
	'secret' => base64_encode(random_bytes(32)),
	'mail' => ['file' => $dir . '/mails.log'],
], true) . ';');
putenv('MERLIN_CONFIG=' . $dir . '/config.php');

$cli = static function (string $args) use ($root, $dir): array {
	exec('MERLIN_CONFIG=' . escapeshellarg($dir . '/config.php') . ' ' . escapeshellarg(PHP_BINARY) . ' '
		. escapeshellarg($root . '/bin/merlin') . ' ' . $args . ' 2>&1', $out, $code);
	return [$code, implode("\n", $out)];
};

[$code, $out] = $cli('migrate');
check($code === 0, 'bin/merlin migrate', $out);
[$code, $out] = $cli('create-admin --username=admin --email=admin@example.org --password=geheim123');
check($code === 0 && str_contains($out, "'admin'"), 'bin/merlin create-admin', $out);
[$code] = $cli('create-admin --username=admin --email=x@example.org --password=geheim123');
check($code === 1, 'create-admin: vergebener Name wird abgelehnt');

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
$http = static function (string $method, string $path, ?array $json = null, array $headers = [], ?array $form = null, ?string $cookieJar = null) use ($base): array {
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
		CURLOPT_TIMEOUT => 10,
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
	curl_close($ch);
	return [$status, json_decode($body, true), $body, $responseHeaders];
};

try {
	[$status, $caps] = $http('GET', '/api/capabilities');
	check($status === 200 && ($caps['backend'] ?? null) === 'standalone' && ($caps['apiVersion'] ?? null) === 1, 'capabilities ohne Anmeldung', json_encode($caps));
	check(preg_match('/^\d+\.\d+\.\d+/', (string) ($caps['version'] ?? '')) === 1, 'capabilities: gemeinsame Versionsnummer', (string) ($caps['version'] ?? ''));
	check(in_array('files', $caps['features'] ?? [], true), 'capabilities: Merlin Dateien an');

	[$status] = $http('GET', '/account/tokens');
	check($status === 401, 'ohne Anmeldung: 401');
	[$status, , $body] = $http('GET', '/login');
	check($status === 200 && str_contains($body, '<form') && str_contains($body, 'password'), 'Login-Seite');
	[$status, , , $headers] = $http('GET', '/register');
	check($status === 303 && str_ends_with($headers['location'] ?? '', '/login'), 'Registrierung ohne Freigabe leitet zum Login');

	// Sprache nach dem Accept-Language-Header (ohne eigene Wahl).
	foreach (['' => 'de', 'de-AT,de;q=0.9,en;q=0.8' => 'de', 'en-US,en;q=0.9' => 'en', 'fr-FR,de;q=0.5' => 'de', 'fr-FR,fr;q=0.9' => 'en', '*' => 'de'] as $accept => $lang) {
		[, , $body] = $http('GET', '/login', null, $accept === '' ? [] : ['Accept-Language' => $accept]);
		check(str_contains($body, '<html lang="' . $lang . '">'), "Sprache bei \"{$accept}\": {$lang}");
	}

	// Login Flow v2 wie die Clients: starten, Browser-Formular, pollen.
	[$status, $flow] = $http('POST', '/login/v2');
	$loginUrl = (string) ($flow['login'] ?? '');
	check($status === 200 && str_starts_with($loginUrl, $base . '/login/v2/flow/') && isset($flow['poll']['token'], $flow['poll']['endpoint']), 'Login Flow v2: start', json_encode($flow));
	[$status] = $http('POST', '/login/v2/poll', ['token' => $flow['poll']['token'] ?? '']);
	check($status === 404, 'Login Flow v2: poll vor dem Login 404');
	$flowPath = substr($loginUrl, strlen($base));
	[$status, , $body] = $http('POST', $flowPath, null, [], ['username' => 'admin', 'password' => 'falsch']);
	check($status === 401 && str_contains($body, 'class="error"'), 'Login Flow v2: falsches Passwort');
	[$status, , $body] = $http('GET', $flowPath);
	check($status === 200 && str_contains($body, '127.0.0.1'), 'Login Flow: Seite nennt die Adresse, die ihn gestartet hat');
	[$status] = $http('POST', $flowPath, null, ['Sec-Fetch-Site' => 'cross-site'], ['username' => 'admin', 'password' => 'geheim123']);
	check($status === 403, 'Login Flow: fremdes Formular abgewiesen', (string) $status);
	[$status, , $body] = $http('POST', $flowPath, null, [], ['username' => 'admin', 'password' => 'geheim123']);
	check($status === 200 && str_contains($body, 'class="success"'), 'Login Flow v2: Formular');
	[$status, $result] = $http('POST', '/login/v2/poll', ['token' => $flow['poll']['token'] ?? '']);
	check($status === 200 && ($result['loginName'] ?? null) === 'admin' && strlen((string) ($result['appPassword'] ?? '')) === 64 && ($result['server'] ?? null) === $base,
		'Login Flow v2: poll liefert server, loginName, appPassword', json_encode($result));
	[$status] = $http('POST', '/login/v2/poll', ['token' => $flow['poll']['token'] ?? '']);
	check($status === 404, 'Login Flow v2: Poll-Token nur einmal');

	$basic = ['Authorization' => 'Basic ' . base64_encode('admin:' . ($result['appPassword'] ?? ''))];
	[$status, $tokens] = $http('GET', '/account/tokens', null, $basic);
	check($status === 200 && count($tokens) === 1 && $tokens[0]['name'] === 'Login Flow', 'Basic Auth mit dem App-Passwort', json_encode($tokens));
	[$status] = $http('GET', '/account/tokens', null, ['Authorization' => 'Basic ' . base64_encode('jemand:' . ($result['appPassword'] ?? ''))]);
	check($status === 401, 'Token passt nur zum eigenen Benutzernamen');

	[$status, $created] = $http('POST', '/admin/users', ['username' => 'bea', 'email' => 'bea@example.org', 'password' => 'passwort1', 'role' => 'user'], $basic);
	check($status === 201 && ($created['username'] ?? null) === 'bea', 'Admin legt Nutzer an', json_encode($created));
	[$status] = $http('POST', '/admin/users', ['username' => 'bea', 'email' => 'b2@example.org', 'password' => 'passwort1'], $basic);
	check($status === 409, 'doppelter Benutzername: 409');
	[$status, $settings] = $http('PUT', '/admin/settings', ['allowSelfRegistration' => true], $basic);
	check($status === 200 && ($settings['allowSelfRegistration'] ?? null) === true, 'Registrierung freigeben');

	// Login Flow: Client aus dem User-Agent im Formular und im Token-Namen,
	// das App-Passwort bis zum Abholen verschlüsselt in der Datenbank.
	[, $flow] = $http('POST', '/login/v2', null, ['User-Agent' => "Merlin Firefox\x07<b>"]);
	$flowPath = substr((string) ($flow['login'] ?? ''), strlen($base));
	[$status, , $body] = $http('GET', $flowPath);
	check($status === 200 && str_contains($body, 'Merlin Firefox &lt;b&gt;'), 'Login Flow: Formular nennt den Client (escaped, ohne Steuerzeichen)');
	$http('POST', $flowPath, null, [], ['username' => 'admin', 'password' => 'geheim123']);
	$pdo = new PDO('sqlite:' . $dir . '/merlin.sqlite');
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$stored = (string) $pdo->query("SELECT api_token_plaintext FROM login_flow_tokens WHERE client_name IS NOT NULL")->fetchColumn();
	check(str_starts_with($stored, 'enc:'), 'Login Flow: App-Passwort verschlüsselt gespeichert');
	[$status, $result2] = $http('POST', '/login/v2/poll', ['token' => $flow['poll']['token'] ?? '']);
	check($status === 200 && strlen((string) ($result2['appPassword'] ?? '')) === 64, 'Login Flow: Poll entschlüsselt das App-Passwort');
	[, $tokens] = $http('GET', '/account/tokens', null, $basic);
	check(in_array('Login Flow: Merlin Firefox <b>', array_column((array) $tokens, 'name'), true), 'Login Flow: Token-Name nennt den Client', json_encode($tokens));

	// Offene Registrierung: Konto erst nach Bestätigung per Mail aktiv.
	$mails = static fn (): array => array_map(
		static fn (string $line): array => (array) json_decode($line, true),
		is_file($dir . '/mails.log') ? array_values(array_filter(explode("\n", (string) file_get_contents($dir . '/mails.log')))) : [],
	);
	[$status, , $body] = $http('POST', '/register', null, [], ['username' => 'carl', 'email' => 'carl@example.org', 'password' => 'passwort1']);
	$mail = $mails()[0] ?? [];
	check($status === 200 && str_contains($body, 'class="success"') && ($mail['to'] ?? null) === 'carl@example.org', 'Registrierung: Bestätigungsmail', json_encode($mail));
	[$status, , $body] = $http('POST', '/login', null, [], ['username' => 'carl', 'password' => 'passwort1']);
	check($status === 200 && str_contains($body, 'class="error"'), 'Registrierung: vor der Bestätigung keine Anmeldung');
	[$status, , $body] = $http('POST', '/register', null, [], ['username' => 'dora', 'email' => 'ADMIN@example.org', 'password' => 'passwort1']);
	$notice = $mails()[1] ?? [];
	check($status === 200 && str_contains($body, 'class="success"') && ($notice['to'] ?? null) === 'admin@example.org'
		&& (int) $pdo->query("SELECT COUNT(*) FROM users WHERE username = 'dora'")->fetchColumn() === 0,
		'Registrierung: vergebene Adresse verrät nichts, Hinweis an den Inhaber', json_encode($notice));
	$http('POST', '/register', null, [], ['username' => 'erik', 'email' => 'erik@example.org', 'password' => 'passwort1']);
	$http('POST', '/register', null, [], ['username' => 'erik2', 'email' => 'erik@example.org', 'password' => 'passwort2']);
	$names = $pdo->query("SELECT username FROM users WHERE email = 'erik@example.org'")->fetchAll(PDO::FETCH_COLUMN);
	check($names === ['erik2'], 'Registrierung: neue Anmeldung ersetzt die unbestätigte', json_encode($names));
	[$status, , $body] = $http('GET', '/register/confirm?token=falsch');
	check($status === 200 && str_contains($body, 'class="error"'), 'Registrierung: falscher Bestätigungslink');
	preg_match('#/register/confirm\?token=[0-9a-f]+#', (string) ($mail['body'] ?? ''), $m);
	$carlJar = $dir . '/cookies-carl.txt';
	[$status, , , $headers] = $http('GET', $m[0] ?? '/register/confirm', null, [], null, $carlJar);
	check($status === 303 && !str_ends_with($headers['location'] ?? '', '/login'), 'Registrierung: Bestätigungslink meldet an', json_encode($headers));
	[$status, , $body] = $http('GET', '/account', null, [], null, $carlJar);
	// /account ist die Vue-App: ohne Build 503 mit Hinweis (wie der Reader).
	$appStatus = is_file(dirname(__DIR__) . '/public/app/js/merlin-main.mjs') ? 200 : 503;
	check($status === $appStatus, 'Registrierung: Konto aktiv');
	[$status] = $http('GET', $m[0] ?? '/register/confirm', null, [], null, $dir . '/cookies-x.txt');
	check($status === 200, 'Registrierung: Bestätigungslink nur einmal');
	$http('POST', '/register', null, ['Accept-Language' => 'en-GB'], ['username' => 'fay', 'email' => 'fay@example.org', 'password' => 'passwort1']);
	$all = $mails();
	$english = end($all) ?: [];
	check(($english['to'] ?? null) === 'fay@example.org' && str_contains((string) ($english['body'] ?? ''), 'Hello fay,'), 'Registrierung: Mail in der Browsersprache', json_encode($english));

	// Abmelden nur mit dem Token der Session; ein fremder Link fragt nach.
	[$status, , $body] = $http('GET', '/logout', null, [], null, $carlJar);
	check($status === 200 && str_contains($body, 'name="token"'), 'Logout ohne Token: Rückfrage');
	[$status] = $http('GET', '/account', null, [], null, $carlJar);
	check($status === $appStatus, 'Logout ohne Token: weiter angemeldet');
	preg_match('#name="token" value="([0-9a-f]+)"#', $body, $lt);
	[$status, , , $headers] = $http('POST', '/logout', null, [], ['token' => $lt[1] ?? ''], $carlJar);
	check($status === 303 && str_ends_with($headers['location'] ?? '', '/login'), 'Logout mit Token');
	[$status, , , $headers] = $http('GET', '/account', null, [], null, $carlJar);
	check($status === 303, 'Logout mit Token: abgemeldet');

	// Web-Login mit Session-Cookie, dann Token anlegen.
	$jar = $dir . '/cookies.txt';
	[$status, , , $headers] = $http('POST', '/login', null, [], ['username' => 'bea', 'password' => 'passwort1'], $jar);
	check($status === 303 && str_ends_with($headers['location'] ?? '', '/'), 'Web-Login leitet zum Reader');
	[$status, , $body] = $http('GET', '/account', null, [], null, $jar);
	check($status === $appStatus && ($appStatus !== 200 || (str_contains($body, '"initialView":"account"') && str_contains($body, '"username":"bea"'))), 'Kontoseite mit Session', substr($body, 0, 300));
	[$status] = $http('POST', '/account/tokens', ['name' => 'Firefox'], [], null, $jar);
	check($status === 403, 'Session ohne X-Requested-With: schreibende Anfrage 403 (CSRF)');
	[$status] = $http('POST', '/api/tags', ['name' => 'csrf'], [], null, $jar);
	check($status === 403, 'auch für die gemeinsame API');
	[$status, $token] = $http('POST', '/account/tokens', ['name' => 'Firefox'], ['X-Requested-With' => 'XMLHttpRequest'], null, $jar);
	check($status === 201 && strlen((string) ($token['plainText'] ?? '')) === 64, 'Token über die Session anlegen');
	[$status] = $http('DELETE', '/account/tokens/' . ($token['id'] ?? 0), null, ['X-Requested-With' => 'XMLHttpRequest'], null, $jar);
	[, $tokens] = $http('GET', '/account/tokens', null, [], null, $jar);
	check($status === 204 && !in_array($token['id'] ?? 0, array_column((array) $tokens, 'id'), true), 'widerrufenes Token steht nicht mehr in der Liste', json_encode($tokens));

	// Vue-App: Reader unter /, Share-Ansicht unter /s/{token}. Ohne Build
	// (npm run build:standalone) 503 mit Hinweis.
	$built = is_file(dirname(__DIR__) . '/public/app/js/merlin-main.mjs');
	[$status, , $body] = $http('GET', '/', null, [], null, $jar);
	check($built
		? $status === 200 && str_contains($body, 'id="merlin-app"') && str_contains($body, '"loginUrl":"/login"') && str_contains($body, '"appInfo":{"version"') && str_contains($body, '"swUrl":"/sw.js"') && str_contains($body, 'rel="manifest" href="/manifest.webmanifest"')
		: $status === 503 && str_contains($body, 'build:standalone'), 'Reader-Seite mit Session', substr($body, 0, 300));
	[$status, , , $headers] = $http('GET', '/');
	check($status === 303 && str_ends_with($headers['location'] ?? '', '/login'), 'Reader ohne Anmeldung: zum Login');
	[$status, , $body] = $http('GET', '/settings', null, [], null, $jar);
	check($built
		? $status === 200 && str_contains($body, 'id="merlin-personal-settings"') && str_contains($body, '"userContentFilters":{"domains":') && str_contains($body, '"adminSettingsUrl":null')
		: $status === 503, 'persönliche Content-Filter', substr($body, 0, 300));
	[$status, , , $headers] = $http('GET', '/settings/admin', null, [], null, $jar);
	check($status === 303 && str_ends_with($headers['location'] ?? '', '/settings'), 'Verwaltung: Nicht-Admin zu den eigenen Einstellungen');
	$adminJar = $dir . '/cookies-admin.txt';
	$http('POST', '/login', null, [], ['username' => 'admin', 'password' => 'geheim123'], $adminJar);
	[$status, , $body] = $http('GET', '/settings/admin', null, [], null, $adminJar);
	check($built
		? $status === 200 && str_contains($body, '"initialView":"admin"') && str_contains($body, '"admin":{"userId":1,')
			&& str_contains($body, '"retentionAdmin":{') && str_contains($body, '"contentFilters":{"filters":')
		: $status === 503, 'Verwaltung für Admins', substr($body, 0, 300));
	[, , $body] = $http('GET', '/', null, [], null, $adminJar);
	check(!$built || str_contains($body, '{"id":"admin","href":"/settings/admin"}'), 'Reader: Admin bekommt den Verwaltungs-Link');
	[, , $body] = $http('GET', '/', null, [], null, $jar);
	check(!$built || (str_contains($body, '{"id":"logout","href":"/logout?token=') && !str_contains($body, '"id":"admin"')), 'Reader: Nutzer ohne Verwaltungs-Link');
	[$status, , , $headers] = $http('GET', '/settings');
	check($status === 303 && str_contains($headers['location'] ?? '', '/login?return=%2Fsettings'), 'Einstellungen ohne Anmeldung: zum Login');
	[$status, , $body] = $http('GET', '/s/abc_123');
	check($built
		? $status === 200 && str_contains($body, 'id="merlin-public-app"') && str_contains($body, '"shareToken":"abc_123"')
		: $status === 503, 'Share-Seite ohne Anmeldung', substr($body, 0, 300));
	[, , $body] = $http('GET', '/s/' . rawurlencode('</script><b>x'));
	check(!str_contains($body, '</script><b>'), 'Token im Seitenzustand ist maskiert');
	[$status, , , $headers] = $http('POST', '/login', null, [], ['username' => 'bea', 'password' => 'passwort1', 'return' => '/s/abc'], $dir . '/cookies2.txt');
	check($status === 303 && str_ends_with($headers['location'] ?? '', '/s/abc'), 'Login springt zu return zurück');
	[$status, , , $headers] = $http('POST', '/login', null, [], ['username' => 'bea', 'password' => 'passwort1', 'return' => '//evil.example'], $dir . '/cookies3.txt');
	check($status === 303 && !str_contains($headers['location'] ?? '', 'evil'), 'fremdes return-Ziel wird ignoriert');
	[$status] = $http('GET', '/admin/users', null, [], null, $jar);
	check($status === 403, 'Nicht-Admin: Admin-API 403');

	// Konto löschen räumt die merlin_*-Zeilen mit ab (keine Fremdschlüssel).
	$pdo = new PDO('sqlite:' . $dir . '/merlin.sqlite');
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$beaId = (string) $created['id'];
	$pdo->prepare("INSERT INTO merlin_articles (user_id, url, title, content, created_at, updated_at) VALUES (?, 'https://example.org/a', 'A', '', '2026-01-01 00:00:00', '2026-01-01 00:00:00')")->execute([$beaId]);
	$pdo->prepare("INSERT INTO merlin_tags (user_id, name, created_at) VALUES (?, 't', '2026-01-01 00:00:00')")->execute([$beaId]);
	$pdo->prepare("INSERT INTO user_settings (user_id, section, name, value) VALUES (?, 'core', 'lang', 'en')")->execute([$beaId]);
	$pdo->prepare("INSERT INTO merlin_articles (user_id, url, title, content, created_at, updated_at) VALUES ('1', 'https://example.org/b', 'B', '', '2026-01-01 00:00:00', '2026-01-01 00:00:00')")->execute();
	[$status] = $http('DELETE', '/admin/users/' . $beaId, null, $basic);
	check($status === 204, 'Admin löscht Nutzer');
	$left = (int) $pdo->query("SELECT (SELECT COUNT(*) FROM merlin_articles WHERE user_id = '{$beaId}') + (SELECT COUNT(*) FROM merlin_tags WHERE user_id = '{$beaId}') + (SELECT COUNT(*) FROM user_settings WHERE user_id = '{$beaId}') + (SELECT COUNT(*) FROM api_tokens WHERE user_id = {$beaId})")->fetchColumn();
	check($left === 0, 'Artikel, Tags, Einstellungen und Tokens des Kontos sind weg');
	check((int) $pdo->query("SELECT COUNT(*) FROM merlin_articles WHERE user_id = '1'")->fetchColumn() === 1, 'Artikel anderer Konten bleiben');
	[$status] = $http('DELETE', '/admin/users/1', null, $basic);
	check($status === 409, 'letzter Admin lässt sich nicht löschen');

	// Brute-Force-Bremse beim Login (PageController::checkPassword) und
	// Sicherheits-Header der HTML-Seiten.
	$failedBefore = (int) $pdo->query("SELECT COUNT(*) FROM security_attempts WHERE action = 'throttle:merlin_login'")->fetchColumn();
	[$status, , $body] = $http('POST', '/login', null, [], ['username' => 'admin', 'password' => 'falsch'], $dir . '/cookies4.txt');
	check($status === 401 && str_contains($body, 'class="error"'), 'falsches Passwort: Login-Seite mit Fehler (401)');
	$http('POST', '/login', null, [], ['username' => 'gibt-es-nicht', 'password' => 'falsch'], $dir . '/cookies4.txt');
	$failed = (int) $pdo->query("SELECT COUNT(*) FROM security_attempts WHERE action = 'throttle:merlin_login'")->fetchColumn();
	check($failed === $failedBefore + 2, 'Fehlversuche (auch unbekannter Name) für die Bremse gemerkt', "{$failedBefore} -> {$failed}");
	[, , , $headers] = $http('GET', '/login');
	check(($headers['x-frame-options'] ?? '') === 'DENY' && str_contains($headers['content-security-policy'] ?? '', "frame-ancestors 'none'"), 'Login-Seite nicht einbettbar');

	// Login-CSRF: fremde Seiten dürfen den Browser nicht einloggen.
	$good = ['username' => 'admin', 'password' => 'geheim123'];
	foreach ([['Sec-Fetch-Site' => 'cross-site'], ['Sec-Fetch-Site' => 'same-site'], ['Origin' => 'https://evil.example']] as $foreign) {
		[$status, , , $headers] = $http('POST', '/login', null, $foreign, $good, $dir . '/cookies-csrf.txt');
		check($status === 403 && !isset($headers['location']), 'fremdes Login-Formular abgewiesen: ' . implode(' ', $foreign), (string) $status);
	}
	foreach ([['Sec-Fetch-Site' => 'same-origin', 'Origin' => 'null'], ['Origin' => $base]] as $own) {
		[$status] = $http('POST', '/login', null, $own, $good, $dir . '/cookies-own.txt');
		check($status === 303, 'eigenes Login-Formular: ' . implode(' ', $own), (string) $status);
	}

	// Größe: ohne Anmeldung höchstens 1 MB, geschützte Routen prüfen zuerst
	// die Anmeldung.
	$big = str_repeat('a', 1024 * 1024 + 1);
	foreach (['/login', '/login/v2/poll', '/password/reset'] as $path) {
		[$status] = $http('POST', $path, ['x' => $big]);
		check($status === 413, "zu große Anfrage ohne Anmeldung: {$path}", (string) $status);
	}
	[$status] = $http('POST', '/api/articles', ['x' => $big]);
	check($status === 401, 'geschützte Route ohne Anmeldung: 401', (string) $status);
	[$status] = $http('POST', '/api/reports/inbox/', ['x' => $big]);
	check($status !== 413, 'Briefkasten behält seine eigene Grenze', (string) $status);

	[$status, , $body, $headers] = $http('GET', '/img/x-preview.png');
	check($status === 200 && ($headers['content-type'] ?? '') === 'image/png' && strlen($body) > 100, 'Bild aus nextcloud/img unter /img/');
	[$status] = $http('GET', '/img/..%2Fappinfo%2Finfo.xml');
	check($status === 404, '/img/ liefert nur Bilddateien');
	[$status, , , $headers] = $http('GET', '/css/merlin.css');
	check($status === 200 && str_starts_with($headers['content-type'] ?? '', 'text/css'), 'Stylesheet');
	[$status, $json] = $http('GET', '/gibt-es-nicht');
	check($status === 404 && ($json['error'] ?? '') === 'Not found', 'unbekannte Route: 404');

	// Passwort-Reset meldet bestehende Browser-Sitzungen ab (session_version).
	$oldJar = $dir . '/cookies-alt.txt';
	$http('POST', '/login', null, [], ['username' => 'admin', 'password' => 'geheim123'], $oldJar);
	[$status] = $http('GET', '/account', null, [], null, $oldJar);
	check($status === $appStatus, 'Admin-Session vor dem Reset');
	$olderToken = bin2hex(random_bytes(16));
	$pdo->prepare('INSERT INTO password_reset_tokens (user_id, token_hash, created_at, expires_at) VALUES (1, ?, ?, ?)')
		->execute([hash('sha256', $olderToken), gmdate('c'), gmdate('c', time() + 600)]);
	$resetToken = bin2hex(random_bytes(16));
	$pdo->prepare('INSERT INTO password_reset_tokens (user_id, token_hash, created_at, expires_at) VALUES (1, ?, ?, ?)')
		->execute([hash('sha256', $resetToken), gmdate('c'), gmdate('c', time() + 600)]);
	[$status, , , $headers] = $http('POST', '/password/reset', null, [], ['token' => $resetToken, 'password' => 'neues-passwort-1']);
	check($status === 303 && str_ends_with($headers['location'] ?? '', '/login'), 'Passwort zurückgesetzt');
	[$status, , $body] = $http('POST', '/password/reset', null, [], ['token' => $olderToken, 'password' => 'fremdes-passwort-1']);
	check($status === 200 && str_contains($body, 'class="error"'), 'älterer Reset-Link verfällt mit', (string) $status);
	[$status, , , $headers] = $http('GET', '/account', null, [], null, $oldJar);
	check($status === 303 && str_ends_with($headers['location'] ?? '', '/login?return=%2Faccount'), 'alte Session nach dem Reset abgemeldet');
	[$status] = $http('GET', '/account/tokens', null, [], null, $oldJar);
	check($status === 401, 'alte Session: API 401');
	$newJar = $dir . '/cookies-neu.txt';
	$http('POST', '/login', null, [], ['username' => 'admin', 'password' => 'neues-passwort-1'], $newJar);
	[$status] = $http('GET', '/account', null, [], null, $newJar);
	check($status === $appStatus, 'neue Anmeldung mit neuem Passwort');

	// Die Fehlversuche von oben sollen die Passwortprüfungen hier nicht bremsen.
	$pdo->exec("DELETE FROM security_attempts WHERE action = 'throttle:merlin_login'");

	// Benutzernamen neuer Konten: kein Doppelpunkt, keine Doppelungen in
	// anderer Schreibweise.
	$xhr = ['X-Requested-With' => 'XMLHttpRequest'];
	$admin = ['X-Requested-With' => 'XMLHttpRequest'];
	[$status] = $http('POST', '/admin/users', ['username' => 'a:b', 'email' => 'ab@example.org', 'password' => 'passwort1'], $admin, null, $newJar);
	check($status === 400, 'Benutzername mit Doppelpunkt: 400', (string) $status);
	[$status] = $http('POST', '/admin/users', ['username' => 'ADMIN', 'email' => 'admin2@example.org', 'password' => 'passwort1'], $admin, null, $newJar);
	check($status === 409, 'Benutzername in anderer Schreibweise vergeben: 409', (string) $status);

	// Eigenes Konto: Passwort ändern.
	[, $gus] = $http('POST', '/admin/users', ['username' => 'Gus Müller', 'email' => 'gus@example.org', 'password' => 'passwort1'], $admin, null, $newJar);
	$gusId = (int) ($gus['id'] ?? 0);
	$gusJar = $dir . '/cookies-gus.txt';
	$gusOther = $dir . '/cookies-gus2.txt';
	$http('POST', '/login', null, [], ['username' => 'Gus Müller', 'password' => 'passwort1'], $gusJar);
	$http('POST', '/login', null, [], ['username' => 'Gus Müller', 'password' => 'passwort1'], $gusOther);
	[, $gusToken] = $http('POST', '/account/tokens', ['name' => 'Handy'], $xhr, null, $gusJar);
	$gusBasic = ['Authorization' => 'Basic ' . base64_encode('Gus Müller:' . ($gusToken['plainText'] ?? ''))];
	[$status] = $http('PUT', '/account/password', ['currentPassword' => 'passwort1', 'newPassword' => 'passwort2'], $gusBasic);
	check($status === 403, 'App-Token darf das Passwort nicht ändern', (string) $status);
	[$status] = $http('DELETE', '/account', ['password' => 'passwort1'], $gusBasic);
	check($status === 403, 'App-Token darf das Konto nicht löschen', (string) $status);
	[$status] = $http('PUT', '/account/password', ['currentPassword' => 'passwort1', 'newPassword' => 'passwort2'], [], null, $gusJar);
	check($status === 403, 'Passwort ändern ohne CSRF-Header: 403', (string) $status);
	[$status, $error] = $http('PUT', '/account/password', ['currentPassword' => 'falsch', 'newPassword' => 'passwort2'], $xhr, null, $gusJar);
	check($status === 403 && ($error['error'] ?? '') === 'wrong password', 'falsches aktuelles Passwort', json_encode($error));
	[$status] = $http('PUT', '/account/password', ['currentPassword' => 'passwort1', 'newPassword' => 'kurz'], $xhr, null, $gusJar);
	check($status === 400, 'neues Passwort zu kurz', (string) $status);
	[$status] = $http('PUT', '/account/password', ['currentPassword' => 'passwort1', 'newPassword' => 'passwort2'], $xhr, null, $gusJar);
	check($status === 204, 'Passwort geändert', (string) $status);
	[$status] = $http('GET', '/account/tokens', null, [], null, $gusJar);
	check($status === 200, 'eigene Sitzung bleibt angemeldet', (string) $status);
	[$status] = $http('GET', '/account/tokens', null, [], null, $gusOther);
	check($status === 401, 'andere Sitzung abgemeldet', (string) $status);
	[$status] = $http('GET', '/account/tokens', null, $gusBasic);
	check($status === 200, 'App-Token gilt ohne revokeTokens weiter', (string) $status);
	$http('PUT', '/account/password', ['currentPassword' => 'passwort2', 'newPassword' => 'passwort3', 'revokeTokens' => true], $xhr, null, $gusJar);
	[$status] = $http('GET', '/account/tokens', null, $gusBasic);
	check($status === 401, 'revokeTokens widerruft die App-Token', (string) $status);

	// Eigenes Konto löschen: Daten und Dateien gehen sofort, die ID bleibt verbraucht.
	mkdir($dir . '/files/' . $gusId . '/Images', 0700, true);
	file_put_contents($dir . '/files/' . $gusId . '/Images/a.jpg', 'x');
	$pdo->prepare("INSERT INTO stored_files (user_id, path, mime, created_at) VALUES (?, '/Images/a.jpg', 'image/jpeg', ?)")->execute([(string) $gusId, time()]);
	[$status] = $http('DELETE', '/account', ['password' => 'falsch'], $xhr, null, $gusJar);
	check($status === 403, 'Konto löschen mit falschem Passwort: 403', (string) $status);
	[$status] = $http('DELETE', '/account', ['password' => 'passwort3'], $xhr, null, $gusJar);
	check($status === 204, 'eigenes Konto gelöscht', (string) $status);
	$left = (int) $pdo->query("SELECT (SELECT COUNT(*) FROM users WHERE id = {$gusId}) + (SELECT COUNT(*) FROM stored_files WHERE user_id = '{$gusId}') + (SELECT COUNT(*) FROM api_tokens WHERE user_id = {$gusId})")->fetchColumn();
	check($left === 0 && !is_dir($dir . '/files/' . $gusId), 'Konto, Token und Dateien entfernt', (string) $left);
	[$status] = $http('GET', '/account/tokens', null, [], null, $gusJar);
	check($status === 401, 'Sitzung des gelöschten Kontos beendet', (string) $status);
	[, $next] = $http('POST', '/admin/users', ['username' => 'hanna', 'email' => 'hanna@example.org', 'password' => 'passwort1'], $admin, null, $newJar);
	check((int) ($next['id'] ?? 0) > $gusId, 'ID eines gelöschten Kontos wird nicht neu vergeben', json_encode($next));

	// Der letzte aktive Admin kann sich nicht löschen, auch wenn es einen deaktivierten gibt.
	$http('POST', '/admin/users', ['username' => 'ida', 'email' => 'ida@example.org', 'password' => 'passwort1', 'role' => 'admin'], $admin, null, $newJar);
	$pdo->exec("UPDATE users SET is_active = 0 WHERE username = 'ida'");
	[$status, $error] = $http('DELETE', '/account', ['password' => 'neues-passwort-1'], $xhr, null, $newJar);
	check($status === 409 && ($error['error'] ?? '') === 'last admin', 'letzter aktiver Admin bleibt', $status . ' ' . json_encode($error));

	// Viele Fehlversuche: 429 sofort statt eines Workers, der 25 s schläft.
	$insert = $pdo->prepare("INSERT INTO security_attempts (action, address, created_at) VALUES ('throttle:merlin_login', '127.0.0.1', ?)");
	for ($i = 0; $i < 8; $i++) {
		$insert->execute([time()]);
	}
	$started = microtime(true);
	[$status, , $body, $headers] = $http('POST', '/login', null, [], ['username' => 'admin', 'password' => 'falsch']);
	check($status === 429 && (int) ($headers['retry-after'] ?? 0) > 0 && str_contains($body, 'class="error"') && microtime(true) - $started < 2,
		'Login-Bremse: 429 mit Retry-After ohne langes Warten', $status . ' ' . json_encode($headers));

	// Bremse je Anmeldename, unabhängig von der IP.
	$pdo->exec("DELETE FROM security_attempts");
	$insert = $pdo->prepare("INSERT INTO security_attempts (action, address, created_at) VALUES ('login_account', ?, ?)");
	for ($i = 0; $i < 10; $i++) {
		$insert->execute([hash('sha256', 'bea'), time()]);
	}
	[$status] = $http('POST', '/login', null, [], ['username' => 'Bea', 'password' => 'passwort1']);
	check($status === 429, 'zu viele Fehlversuche für einen Namen: 429', (string) $status);
	check((int) $pdo->query("SELECT COUNT(*) FROM security_attempts WHERE action = 'throttle:merlin_login'")->fetchColumn() === 0, 'und zählt nicht gegen die IP');

	// Gleichzeitige Versuche: jeder ist schon eingetragen, bevor das Passwort
	// geprüft ist, die nächsten sehen ihn also.
	$pdo->exec("DELETE FROM security_attempts");
	$log = new \Merlin\Standalone\Security\AttemptLog(\Merlin\Standalone\Db\Sqlite::open($dir . '/merlin.sqlite'));
	$passed = 0;
	for ($i = 0; $i < 30; $i++) {
		try {
			(new \Merlin\Standalone\Adapter\SqlThrottler($log))->sleepDelay('parallel', '192.0.2.1');
			$passed++;
		} catch (\Merlin\Core\Port\ThrottledException) {
		}
	}
	check($passed === 5, 'von 30 gleichzeitigen Versuchen kommen 5 durch', (string) $passed);
	$ok = new \Merlin\Standalone\Adapter\SqlThrottler($log);
	$ok->sleepDelay('erfolg', '192.0.2.2');
	$ok->reset('erfolg', '192.0.2.2');
	check($log->count('throttle:erfolg', '192.0.2.2', 60) === 0, 'ein erfolgreicher Versuch zählt nicht');
	check(\Merlin\Standalone\Security\AttemptLog::key('2001:db8:1:2:3:4:5:6') === '2001:db8:1:2::/64'
		&& \Merlin\Standalone\Security\AttemptLog::key('::ffff:192.0.2.7') === '192.0.2.7'
		&& \Merlin\Standalone\Security\AttemptLog::key('192.0.2.7') === '192.0.2.7', 'IPv6 zählt je /64');

	$log = (string) @file_get_contents($dir . '/merlin.log');
	check(!str_contains($log, 'ERROR'), 'keine Fehler im Log', $log);
} finally {
	proc_terminate($server);
	proc_close($server);
	\Merlin\Standalone\Adapter\LocalFileStorage::removeDir($dir . '/files');
	foreach (glob($dir . '/*') ?: [] as $file) {
		@unlink($file);
	}
	@rmdir($dir);
}

if ($failures > 0) {
	echo "\n{$failures} Fehler\n";
	exit(1);
}
echo "\nalle Prüfungen ok\n";
