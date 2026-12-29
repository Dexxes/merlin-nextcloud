<?php

declare(strict_types=1);

/**
 * Einstellungen, Löschfrist, Speicherverbrauch, Content-Filter,
 * Abo-Zugangsdaten, Meldungen und die API der Browser-Erweiterung des
 * Standalone-Servers über HTTP (Handler aus dem Kern, core/src/Api/routes.php).
 * Dieselben Abläufe wie nextcloud/tests/Api/SettingsApiTest.php,
 * ContentFilterApiTest.php und ArticleApiTest.php (Browser-Erweiterung) gegen
 * die Nextcloud-App, dazu Adminrechte, requirements der Platzhalter und das
 * Rate-Limit je Nutzer. Offline: die Erweiterung schickt das HTML mit.
 *
 * Aufruf: php standalone/tests/test-settings-api.php
 */

require_once dirname(__DIR__) . '/vendor/autoload.php';
require_once __DIR__ . '/support/TestServer.php';

use Merlin\Standalone\Tests\TestServer;

$failures = 0;
function check(bool $ok, string $label, string $detail = ''): void {
	global $failures;
	echo ($ok ? 'ok   ' : 'FAIL ') . $label . ($ok || $detail === '' ? '' : " ({$detail})") . "\n";
	if (!$ok) {
		$failures++;
	}
}

$server = new TestServer('merlin-settings');
[$code, $out] = $server->cli('migrate');
check($code === 0, 'bin/merlin migrate', $out);
[$code, $out] = $server->cli('create-admin --username=admin --email=admin@example.org --password=geheim123');
check($code === 0, 'bin/merlin create-admin', $out);
$server->start();
$http = $server->http(...);

try {
	$admin = $server->tokenFor('admin', 'geheim123');
	[$status] = $http('POST', '/admin/users', ['username' => 'bea', 'email' => 'bea@example.org', 'password' => 'passwort1', 'role' => 'user'], $admin);
	check($status === 201, 'zweites Konto anlegen');
	$bea = $server->tokenFor('bea', 'passwort1');

	echo "Einstellungen\n";
	[$status, $settings] = $http('GET', '/api/settings', null, $bea);
	check($status === 200 && $settings['theme'] === 'auto' && $settings['fontSize'] === 17 && $settings['saveProgress'] === true
		&& $settings['lineHeight'] === 1.6 && $settings['retentionDays'] === 0 && array_key_exists('retentionNoticeRequired', $settings),
		'Standardwerte typisiert', json_encode($settings));
	[$status, $saved] = $http('PUT', '/api/settings', ['theme' => 'sepia', 'fontSize' => '21', 'saveProgress' => 'false', 'unbekannt' => 'x', 'retentionDays' => 30], $bea);
	check($status === 200 && $saved['success'] === true && $saved['settings']['theme'] === 'sepia' && $saved['settings']['fontSize'] === 21
		&& $saved['settings']['saveProgress'] === false && !isset($saved['settings']['unbekannt']) && $saved['settings']['retentionEffectiveDays'] === 30,
		'speichern: kanonische Typen, unbekannte Schlüssel ignoriert', json_encode($saved));
	[, $settings] = $http('GET', '/api/settings', null, $bea);
	check($settings['theme'] === 'sepia' && $settings['saveProgress'] === false, 'gespeichert');
	[, $settings] = $http('GET', '/api/settings', null, $admin);
	check($settings['theme'] === 'auto', 'je Konto getrennt');

	echo "Löschfrist\n";
	[$status, $info] = $http('POST', '/api/retention/notice', null, $bea);
	check($status === 200 && $info['retentionNoticeRequired'] === false && $info['retentionEffectiveDays'] === 30, 'Hinweis bestätigen', json_encode($info));
	[$status] = $http('GET', '/api/admin/retention', null, $bea);
	check($status === 403, 'Admin-Maximum ohne Adminrechte: 403');
	[$status, $limits] = $http('PUT', '/api/admin/retention', ['days' => 14, 'favoritesDays' => 0], $admin);
	check($status === 200 && $limits === ['days' => 14, 'favoritesDays' => 0], 'Admin-Maximum setzen', json_encode($limits));
	[$status, $limits] = $http('GET', '/api/admin/retention', null, $admin);
	check($status === 200 && $limits['days'] === 14, 'Admin-Maximum lesen');
	[$status, $preview] = $http('GET', '/api/admin/retention/preview?days=7&favoritesDays=0', null, $admin);
	check($status === 200 && $preview === ['count' => 0], 'Vorschau', json_encode($preview));
	[, $settings] = $http('GET', '/api/settings', null, $bea);
	check($settings['retentionMaxDays'] === 14 && $settings['retentionEffectiveDays'] === 14 && $settings['retentionNoticeRequired'] === true,
		'kürzeres Admin-Maximum gilt und verlangt den Hinweis neu', json_encode($settings));

	$domain = 'merlin-ci.example.org';
	$html = '<html><head><title>Gefiltert</title></head><body><article><h1>Gefiltert</h1>'
		. '<p>Erster Absatz mit ausreichend Text, damit Readability den Artikel als Inhalt erkennt und nicht verwirft.</p>'
		. '<p class="ci-remove-me">WERBUNG-DIE-DER-FILTER-ENTFERNT mit ausreichend Text, damit der Absatz sonst erhalten bliebe.</p>'
		. '<p>Dritter Absatz mit ausreichend Text, damit Readability den Artikel als Inhalt erkennt und nicht verwirft.</p>'
		. '</article></body></html>';
	$waitFor = static function (int $id, array $auth) use ($http): ?array {
		for ($i = 0; $i < 50; $i++) {
			[$status, $article] = $http('GET', "/api/articles/{$id}", null, $auth);
			if ($status === 200 && empty($article['isProcessing'])) {
				return $article;
			}
			usleep(200_000);
		}
		return null;
	};

	echo "Content-Filter (eigene Ebene)\n";
	$xml = <<<XML
		<?xml version="1.0" encoding="UTF-8"?>
		<domain name="{$domain}">
		  <post-filter>
		    <remove class="ci-remove-me" />
		  </post-filter>
		</domain>
		XML;
	[$status, $shown] = $http('PUT', "/api/user/content-filters/{$domain}", ['xml' => $xml], $bea);
	check($status === 200 && str_contains(json_encode($shown), 'ci-remove-me') && $shown['domain'] === $domain, 'speichern', json_encode($shown));
	[$status, $index] = $http('GET', '/api/user/content-filters', null, $bea);
	$own = array_values(array_filter($index['domains'] ?? [], static fn (array $d) => $d['domain'] === $domain));
	check($status === 200 && isset($index['schema']) && ($own[0]['hasOwnOverride'] ?? false) === true, 'Liste mit eigenem Override');
	[$status, $other] = $http('GET', "/api/user/content-filters/{$domain}", null, $admin);
	check(!str_contains((string) json_encode($other), 'ci-remove-me'), 'für andere unsichtbar', (string) $status);
	[$status] = $http('PUT', "/api/user/content-filters/{$domain}", [], $bea);
	check($status === 400, 'ohne xml/rules: 400');
	[$status] = $http('PUT', "/api/user/content-filters/{$domain}", ['xml' => '<domain name="other.example"><nonsense/></domain>'], $bea);
	check($status === 400, 'ungültiger Filter: 400');
	[$status] = $http('PUT', '/api/user/content-filters/UNG%C3%9CLTIG', ['xml' => $xml], $bea);
	check($status === 404, 'Domain außerhalb der requirements: 404');

	echo "Abo-Login teilen\n";
	// Gespeichertes Login direkt anlegen: ein echter Login ginge ins Netz.
	$db = new PDO('sqlite:' . $server->dir . '/merlin.sqlite');
	$beaId = (string) $db->query("SELECT id FROM users WHERE username = 'bea'")->fetchColumn();
	$db->exec("INSERT INTO merlin_site_cred (user_id, domain, username_enc, password_enc, last_login_status, created_at)
		VALUES ('{$beaId}', 'tagesspiegel.de', 'x', 'x', 'ok', '2026-12-01 10:00:00')");
	$share = static fn (string $recipient) => $http('POST', '/api/user/site-credentials/tagesspiegel.de/shares', ['recipient' => $recipient], $bea);
	[$status, $error] = $share('niemand');
	check($status === 404 && $error['reason'] === 'not_found', 'unbekanntes Konto: 404', json_encode($error));
	[$status, $error] = $share('bea');
	check($status === 409 && $error['reason'] === 'self', 'eigenes Konto: 409', json_encode($error));
	[$status, $shared] = $share('ADMIN@example.org');
	check($status === 201 && $shared['shares'][0]['name'] === 'admin', 'Freigabe per E-Mail', json_encode($shared));
	[$status, $error] = $share('admin');
	check($status === 409 && $error['reason'] === 'exists', 'doppelt: 409', json_encode($error));
	[, $incoming] = $http('GET', '/api/user/site-credentials', null, $admin);
	check($incoming['credentials'] === [] && $incoming['sharedWithMe'][0]['owner'] === 'bea' && $incoming['sharedWithMe'][0]['usable'] === true
		&& !str_contains((string) json_encode($incoming), '_enc'), 'Empfänger sieht Freigabe, keine Zugangsdaten', json_encode($incoming));
	[$status] = $http('PUT', '/api/admin/site-sharing', ['enabled' => false], $bea);
	check($status === 403, 'Admin-Schalter ohne Adminrechte: 403');
	[$status, $setting] = $http('PUT', '/api/admin/site-sharing', ['enabled' => false], $admin);
	check($status === 200 && $setting === ['enabled' => false], 'Teilen abschalten', json_encode($setting));
	[$status, $error] = $share('admin');
	check($status === 403 && $error['reason'] === 'disabled', 'abgeschaltet: 403', json_encode($error));
	[, $incoming] = $http('GET', '/api/user/site-credentials', null, $admin);
	check($incoming['sharingEnabled'] === false && $incoming['sharedWithMe'][0]['usable'] === false, 'Freigabe ruht');
	$http('PUT', '/api/admin/site-sharing', ['enabled' => true], $admin);
	[$status] = $http('DELETE', '/api/user/site-credential-shares/' . $shared['shares'][0]['id'], null, $admin);
	check($status === 200, 'Empfänger entfernt die Freigabe');
	[$status] = $http('DELETE', '/api/user/site-credential-shares/' . $shared['shares'][0]['id'], null, $bea);
	check($status === 404, 'schon weg: 404');
	$share('admin');
	$http('DELETE', '/api/user/site-credentials/tagesspiegel.de', null, $bea);
	[, $incoming] = $http('GET', '/api/user/site-credentials', null, $admin);
	check($incoming['sharedWithMe'] === [], 'Login gelöscht: Freigabe weg');
	[$status, $test] = $http('POST', "/api/user/content-filters/{$domain}/test", ['url' => 'https://example.com/x'], $bea);
	check($status === 400 && str_contains($test['message'] ?? '', 'example.com'), 'Testlauf mit fremder Domain: 400');

	echo "Browser-Erweiterung\n";
	[$status, $added] = $http('POST', '/api/v1/add', ['url' => "https://{$domain}/artikel", 'title' => 'Gefiltert', 'html' => $html], $bea);
	check($status === 201 && $added['status'] === 1 && $added['item']['given_title'] === 'Gefiltert' && $added['item']['status'] === '0', 'speichern: 201', json_encode($added));
	$articleId = (int) ($added['item']['item_id'] ?? 0);
	$article = $waitFor($articleId, $bea);
	check($article !== null && str_contains($article['content'], 'Dritter Absatz') && !str_contains($article['content'], 'WERBUNG-DIE-DER-FILTER-ENTFERNT')
		&& $article['title'] === 'Gefiltert', 'Inhalt aus dem mitgeschickten HTML, eigener Filter angewendet', json_encode($article['content'] ?? null));
	[$status, $error] = $http('POST', '/api/v1/add', [], $bea);
	check($status === 400 && $error['status'] === 0, 'ohne url: 400');
	[$status, $list] = $http('POST', '/api/v1/get', ['state' => 'unread', 'count' => 10], $bea);
	check($status === 200 && $list['status'] === 1 && isset($list['list'][(string) $articleId]) && $list['list'][(string) $articleId]['favorite'] === '0',
		'Liste (unread)', json_encode($list));
	[$status, $list] = $http('POST', '/api/v1/get', ['state' => 'unread'], $admin);
	check($status === 200 && $list['list'] === [], 'fremde Artikel unsichtbar');
	[$status, $sent] = $http('POST', '/api/v1/send', ['actions' => [
		['action' => 'favorite', 'item_id' => (string) $articleId],
		['action' => 'archive', 'item_id' => (string) $articleId],
		['action' => 'archive', 'item_id' => '999999'],
	]], $bea);
	check($status === 200 && array_column($sent['action_results'], 'success') === [true, true, false], 'Aktionen', json_encode($sent));
	[, $list] = $http('POST', '/api/v1/get', ['state' => 'archive'], $bea);
	check(($list['list'][(string) $articleId]['favorite'] ?? null) === '1' && ($list['list'][(string) $articleId]['status'] ?? null) === '1', 'favorisiert und archiviert');
	[$status, $sent] = $http('POST', '/api/v1/send', ['actions' => [['action' => 'delete', 'item_id' => $articleId]]], $admin);
	check($status === 200 && $sent['action_results'][0]['success'] === false, 'fremden Artikel löschen scheitert');

	echo "Speicherverbrauch\n";
	[$status, $storage] = $http('GET', '/api/storage', null, $bea);
	check($status === 200 && $storage['articleCount'] === 1 && $storage['highlightCount'] === 0 && $storage['articleBytes'] > 100
		&& $storage['totalBytes'] === $storage['articleBytes'] + $storage['highlightBytes'], 'Zähler und Bytes', json_encode($storage));
	[, $storage] = $http('GET', '/api/storage', null, $admin);
	check($storage['articleCount'] === 0 && $storage['totalBytes'] === 0, 'je Konto');

	[$status, $sent] = $http('POST', '/api/v1/send', ['actions' => [['action' => 'delete', 'item_id' => $articleId]]], $bea);
	check($status === 200 && $sent['action_results'][0]['success'] === true, 'löschen');
	[$status] = $http('GET', "/api/articles/{$articleId}", null, $bea);
	check($status === 404, 'gelöscht');

	[$status, $deleted] = $http('DELETE', "/api/user/content-filters/{$domain}", null, $bea);
	check($status === 200 && $deleted === ['domain' => $domain, 'deleted' => true], 'eigenen Filter löschen');

	echo "Content-Filter (Admin)\n";
	[$status] = $http('GET', '/api/admin/content-filters', null, $bea);
	check($status === 403, 'ohne Adminrechte: 403');
	[$status, $list] = $http('GET', '/api/admin/content-filters', null, $admin);
	check($status === 200 && isset($list['filters'], $list['schema']), 'Liste');
	[$status, $imported] = $http('POST', '/api/admin/content-filters/import', ['xml' => $xml], $admin);
	check($status === 200 && $imported['domain'] === $domain && $imported['custom'] !== null, 'Import, Domain aus name-Attribut', json_encode($imported));
	[$status, $conflict] = $http('POST', '/api/admin/content-filters/import', ['xml' => $xml], $admin);
	check($status === 409 && $conflict['code'] === 'custom_filter_exists', 'zweiter Import ohne overwrite: 409');
	[$status, , $body, $headers] = $http('GET', "/api/admin/content-filters/{$domain}/export", null, $admin);
	check($status === 200 && str_contains($body, 'ci-remove-me') && str_starts_with($headers['content-type'] ?? '', 'application/xml')
		&& ($headers['content-disposition'] ?? '') === "attachment; filename=\"{$domain}.xml\"", 'Export als Datei', json_encode($headers));
	[$status, $index] = $http('GET', '/api/user/content-filters', null, $bea);
	$entry = array_values(array_filter($index['domains'], static fn (array $d) => $d['domain'] === $domain));
	check(($entry[0]['hasAdminCustom'] ?? false) === true && ($entry[0]['hasOwnOverride'] ?? true) === false, 'Nutzer sieht den Admin-Filter als Referenz');
	[$status] = $http('DELETE', "/api/admin/content-filters/{$domain}", null, $admin);
	check($status === 200, 'Admin-Filter löschen');
	[$status] = $http('GET', "/api/admin/content-filters/{$domain}", null, $admin);
	check($status === 404, 'danach kein Filter: 404');

	echo "Abo-Zugangsdaten\n";
	[$status, $credentials] = $http('GET', '/api/user/site-credentials', null, $bea);
	check($status === 200 && $credentials['credentials'] === [] && is_array($credentials['availableDomains']), 'Liste', json_encode($credentials));
	[$status, $error] = $http('PUT', '/api/user/site-credentials/tagesspiegel.de', ['username' => 'bea'], $bea);
	check($status === 400 && isset($error['message']), 'ohne Passwort: 400');
	for ($i = 0; $i < 9; $i++) {
		$http('PUT', '/api/user/site-credentials/tagesspiegel.de', ['username' => 'bea'], $bea);
	}
	[$status] = $http('PUT', '/api/user/site-credentials/tagesspiegel.de', ['username' => 'bea'], $bea);
	check($status === 429, 'Rate-Limit je Nutzer: 11. Versuch 429');
	[$status] = $http('PUT', '/api/user/site-credentials/tagesspiegel.de', ['username' => 'admin'], $admin);
	check($status === 400, 'anderes Konto hat sein eigenes Limit');
	[$status, $deleted] = $http('DELETE', '/api/user/site-credentials/tagesspiegel.de', null, $bea);
	check($status === 200 && $deleted === ['domain' => 'tagesspiegel.de', 'deleted' => true], 'löschen');
	[$status] = $http('DELETE', '/api/user/site-credentials/Tages_Spiegel', null, $bea);
	check($status === 404, 'Domain außerhalb der requirements: 404');

	echo "Meldungen\n";
	// Zuerst auf "selbst bearbeiten": sonst ginge die Testmeldung an die Entwickler.
	[, $config] = $http('GET', '/api/admin/report-settings', null, $admin);
	check(($config['target'] ?? null) === 'developers', 'Voreinstellung: an die Entwickler', json_encode($config));
	$http('PUT', '/api/admin/report-settings', ['target' => 'merlin'], $admin);
	[$status, $result] = $http('POST', '/api/report-backend/report', ['url' => 'https://example.org/a', 'comment' => ' Bild fehlt '], $bea);
	check($status === 200 && $result === ['status' => 'ok'], 'Meldung ohne Einrichtung', json_encode($result));
	[$status, $result] = $http('POST', '/api/report-backend/report', ['url' => 'kein-link'], $bea);
	check($status === 400 && $result['reason'] === 'url', 'ungültiger Link: 400', json_encode($result));
	[$status] = $http('GET', '/api/admin/reports', null, $bea);
	check($status === 403, 'Liste nur für Admins', (string) $status);
	[$status, $list] = $http('GET', '/api/admin/reports', null, $admin);
	$report = $list['reports'][0] ?? [];
	check($status === 200 && $list['open'] === 1 && ($report['comment'] ?? '') === 'Bild fehlt', 'Admin sieht die Meldung', json_encode($list));
	check(array_keys($report) === ['id', 'url', 'comment', 'createdAt', 'done', 'unsent', 'instance'], 'ohne Melder', json_encode(array_keys($report)));
	$id = (int) ($report['id'] ?? 0);
	[$status, $updated] = $http('PUT', "/api/admin/reports/{$id}", ['done' => true], $admin);
	check($status === 200 && $updated['done'] === true && $updated['comment'] === 'Bild fehlt', 'abhaken lässt den Rest stehen', json_encode($updated));
	[, $list] = $http('GET', '/api/admin/reports?filter=done', null, $admin);
	check(count($list['reports']) === 1 && $list['open'] === 0 && $list['done'] === 1, 'Filter erledigt', json_encode($list));

	[$status] = $http('GET', '/api/reports');
	check($status === 401, 'Abruf ohne Token: 401', (string) $status);
	[$status] = $http('POST', '/api/admin/report-token', null, $bea);
	check($status === 403, 'Token nur für Admins', (string) $status);
	[, $result] = $http('POST', '/api/admin/report-token', null, $admin);
	$token = (string) ($result['token'] ?? '');
	foreach (['Authorization' => "Bearer {$token}", 'X-Merlin-Report-Token' => $token] as $name => $value) {
		[$status, $list] = $http('GET', '/api/reports?filter=all', null, [$name => $value]);
		check($status === 200 && count($list['reports'] ?? []) === 1, "Abruf mit Token ({$name})", json_encode($list));
	}
	$http('DELETE', '/api/admin/report-token', null, $admin);
	[$status] = $http('GET', '/api/reports', null, ['X-Merlin-Report-Token' => $token]);
	check($status === 401, 'gelöschtes Token gilt nicht mehr', (string) $status);

	[, $config] = $http('GET', '/api/admin/report-settings', null, $admin);
	check($config === ['target' => 'merlin', 'inbox' => false, 'inboxAllowed' => false, 'blocked' => [], 'hasReadToken' => false], 'selbst bearbeiten', json_encode($config));
	[, $config] = $http('PUT', '/api/admin/report-settings', ['target' => 'merlin', 'inbox' => true], $admin);
	[$status] = $http('POST', '/api/reports/inbox', ['instance' => '11111111-2222-4333-8444-555555555555', 'url' => "https://{$domain}/fremd"], []);
	check(($config['inbox'] ?? null) === false && $status === 404, 'kein Briefkasten außerhalb von merlin.dexxes.de', "{$status}");
	[, $settings] = $http('GET', '/api/settings', null, $bea);
	check(($settings['reportsForwarded'] ?? null) === false, 'selbst bearbeiten: nichts geht raus', json_encode($settings['reportsForwarded'] ?? null));
	[$status] = $http('DELETE', "/api/admin/reports/{$id}", null, $admin);
	[$again] = $http('DELETE', "/api/admin/reports/{$id}", null, $admin);
	check($status === 200 && $again === 404, 'löschen, danach 404', "{$status}/{$again}");

	echo "Briefkasten (Server mit base_url merlin.dexxes.de)\n";
	$post = new TestServer('merlin-inbox', ['base_url' => 'https://merlin.dexxes.de']);
	$post->cli('migrate');
	$post->cli('create-admin --username=admin --email=admin@example.org --password=geheim123');
	$post->start();
	try {
		$send = $post->http(...);
		$boss = $post->tokenFor('admin', 'geheim123');
		$instance = '11111111-2222-4333-8444-555555555555';
		$inbox = ['instance' => $instance, 'url' => 'https://example.org/fremd', 'comment' => 'aus einer anderen Instanz'];
		[$status] = $send('POST', '/api/reports/inbox', $inbox, []);
		check($status === 404, 'erst einmal zu', (string) $status);
		[, $config] = $send('PUT', '/api/admin/report-settings', ['target' => 'merlin', 'inbox' => true], $boss);
		[$status] = $send('POST', '/api/reports/inbox', $inbox, []);
		[, $list] = $send('GET', '/api/admin/reports?filter=all', null, $boss);
		check(($config['inbox'] ?? null) === true && $status === 200 && ($list['reports'][0]['instance'] ?? '') === $instance, 'nimmt ohne Anmeldung an', "{$status}");
		[$status] = $send('POST', '/api/reports/inbox', ['url' => 'https://example.org/ohne'], []);
		check($status === 400, 'ohne Kennung: 400', (string) $status);
		[$status, $config] = $send('PUT', "/api/admin/report-instances/{$instance}", ['blocked' => true], $boss);
		check($status === 200 && ($config['blocked'] ?? null) === [$instance], 'Instanz sperren', json_encode($config));
		[$status, $result] = $send('DELETE', "/api/admin/report-instances/{$instance}/reports", null, $boss);
		check($status === 200 && ($result['deleted'] ?? null) === 1, 'alle der Instanz löschen', json_encode($result));
	} finally {
		$post->stop();
	}

	echo "Genios\n";
	[$status, $result] = $http('GET', '/api/genios-libraries', null, $bea);
	$hosts = array_column($result['libraries'] ?? [], 'host', 'id');
	check($status === 200 && ($hosts['bib-voebb/berlin-voebb'] ?? '') === 'bib-voebb.genios.de'
		&& preg_grep('/^[a-z0-9-]+\.genios\.de$/', $hosts, PREG_GREP_INVERT) === [], 'Bibliotheksliste');
	$http('PUT', '/api/settings', ['geniosLibraries' => '["bib-voebb/berlin-voebb"]', 'geniosAsked' => true], $bea);
	[$status, $settings] = $http('GET', '/api/settings', null, $bea);
	check(($settings['geniosLibraries'] ?? '') === '["bib-voebb/berlin-voebb"]' && ($settings['geniosAsked'] ?? null) === true, 'Auswahl gespeichert');

	[$status, $caps] = $http('GET', '/api/capabilities');
	$missing = array_diff(['retention', 'contentFilters', 'siteCredentials', 'reportBackend', 'pocketApi', 'comments', 'shares'], $caps['features'] ?? []);
	check($status === 200 && $missing === [] && in_array('pwa', $caps['features'], true) && in_array('files', $caps['features'], true), 'capabilities melden die Funktionen', implode(', ', $missing));

	[$status, $manifest, , $headers] = $http('GET', '/manifest.webmanifest');
	check($status === 200 && str_contains($headers['content-type'] ?? '', 'application/manifest+json') && ($manifest['start_url'] ?? null) === './'
		&& ($manifest['icons'][0]['src'] ?? null) === '/img/icon-192.png', 'Web-App-Manifest ohne Anmeldung', json_encode($manifest));
	[$status, , $body, $headers] = $http('GET', '/sw.js');
	check($status === 200 && str_contains($headers['content-type'] ?? '', 'javascript') && !str_contains($body, 'respondWith'), 'Service Worker ohne eigene Antworten (Formulare bleiben POST)');
	[$status] = $http('GET', '/img/icon-192.png');
	check($status === 200, 'Manifest-Icon erreichbar');

	echo "Erinnerungen\n";
	[, $settings] = $http('GET', '/api/settings', null, $bea);
	check($settings['reminderEveningTime'] === '18:00' && $settings['reminderMorningTime'] === '09:00'
		&& $settings['reminderWeekendTime'] === '10:00' && $settings['reminderNextWeekTime'] === '09:00', 'Uhrzeiten: Standardwerte', json_encode($settings));
	$http('PUT', '/api/settings', ['reminderEveningTime' => '19:30'], $bea);
	[, $saved] = $http('PUT', '/api/settings', ['reminderEveningTime' => '25:00'], $bea);
	[, $settings] = $http('GET', '/api/settings', null, $bea);
	check($settings['reminderEveningTime'] === '19:30' && !isset($saved['settings']['reminderEveningTime']), 'ungültige Uhrzeit wird nicht gespeichert');
	[, $capabilities] = $http('GET', '/api/capabilities', null, []);
	check(in_array('reminders', $capabilities['features'], true), 'capabilities: reminders');
	[$status, $article] = $http('POST', '/api/articles', ['url' => "https://{$domain}/erinnern"], $bea);
	$id = (int) $article['id'];
	$at = time() + 3600;
	[$status] = $http('PUT', "/api/articles/{$id}/reminder", ['remindAt' => $at], $bea);
	check($status === 200, 'setzen', (string) $status);
	[$status] = $http('PUT', "/api/articles/{$id}/reminder", ['remindAt' => $at], $bea);
	check($status === 200, 'unverändert erneut setzen');
	$http('PUT', "/api/articles/{$id}/reminder", ['remindAt' => $at + 60], $bea);
	[, $list] = $http('GET', '/api/reminders', null, $bea);
	check(count($list['reminders']) === 1 && $list['reminders'][0]['articleId'] === $id && $list['reminders'][0]['remindAt'] === $at + 60
		&& $list['reminders'][0]['url'] === "https://{$domain}/erinnern", 'eine je Artikel, ersetzt', json_encode($list));
	[, $list] = $http('GET', '/api/reminders', null, $admin);
	check($list['reminders'] === [], 'je Konto getrennt');
	[$status] = $http('PUT', "/api/articles/{$id}/reminder", ['remindAt' => $at], $admin);
	check($status === 404, 'fremder Artikel: 404', (string) $status);
	[$status] = $http('PUT', "/api/articles/{$id}/reminder", ['remindAt' => time() - 3600], $bea);
	check($status === 400, 'Vergangenheit: 400');
	[$status] = $http('PUT', "/api/articles/{$id}/reminder", ['remindAt' => $at * 1000], $bea);
	check($status === 400, 'Millisekunden: 400');
	[$status] = $http('DELETE', "/api/articles/{$id}/reminder", null, $bea);
	[$again] = $http('DELETE', "/api/articles/{$id}/reminder", null, $bea);
	[, $list] = $http('GET', '/api/reminders', null, $bea);
	check($status === 200 && $again === 200 && $list['reminders'] === [], 'löschen, auch wiederholt');
	$http('PUT', "/api/articles/{$id}/reminder", ['remindAt' => $at], $bea);
	$http('DELETE', "/api/articles/{$id}", null, $bea);
	[, $list] = $http('GET', '/api/reminders', null, $bea);
	check($list['reminders'] === [], 'mit dem Artikel gelöscht');

	echo "Ohne Anmeldung\n";
	foreach (['GET /api/settings', 'GET /api/storage', 'POST /api/v1/add', 'GET /api/user/content-filters', 'GET /api/user/site-credentials'] as $route) {
		[$method, $path] = explode(' ', $route);
		[$status] = $http($method, $path);
		check($status === 401, "{$route}: 401");
	}
} finally {
	if ($failures > 0) {
		echo "\n--- Server-Log ---\n" . $server->log() . "\n";
	}
	$server->stop();
}

echo $failures === 0 ? "\nalle Prüfungen ok\n" : "\n{$failures} Fehler\n";
exit($failures === 0 ? 0 : 1);
