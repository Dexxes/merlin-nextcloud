<?php

declare(strict_types=1);

/**
 * Testharness für die Medienerkennung der ARD-Anstalten: ArdPageProvider
 * (Player-Daten im HTML) und die Sonderfälle von JsonLdMediaProvider.
 *
 * Aufruf: php core/tests/test-ard-media.php
 */

require_once __DIR__ . '/autoload.php';

use Merlin\Core\Extraction\Media\MediaContext;
use Merlin\Core\Extraction\Media\MediaHttpClient;
use Merlin\Core\Extraction\Media\MediaResult;
use Merlin\Core\Extraction\Media\Provider\ArdMediathekProvider;
use Merlin\Core\Extraction\Media\Provider\ArdPageProvider;
use Merlin\Core\Extraction\Media\Provider\JsonLdMediaProvider;
use Merlin\Core\Extraction\Media\Provider\KikaProvider;
use Merlin\Core\Extraction\Media\Provider\SrgSsrProvider;

$http = new class extends MediaHttpClient {
	/** @var list<string> */
	public array $requested = [];

	public function __construct() {
	}

	public function getJson(string $url, array $extraHeaders = []): ?array {
		$this->requested[] = $url;
		return ['streams' => [['kind' => 'main', 'media' => [
			['mimeType' => 'application/vnd.apple.mpegurl', 'url' => 'https://v.akamaihd.net/i/a.mp4.csmil/master.m3u8'],
			['mimeType' => 'video/mp4', 'maxHResolutionPx' => 640, 'url' => 'https://v.akamaihd.net/a_M.mp4'],
			['mimeType' => 'video/mp4', 'maxHResolutionPx' => 1280, 'url' => 'https://v.akamaihd.net/a_P.mp4'],
		]]]];
	}
};

$source = new SimpleXMLElement('<source type="ard-page" kind="video" host-allow="ard-mcdn.de akamaihd.net sr-mediathek.de" />');
$resolve = static fn (string $html): ?MediaResult => (new ArdPageProvider($http))
	->resolve(new MediaContext('https://www.example.de/a.html', $source, $html));

$failures = 0;
$check = static function (bool $ok, string $label) use (&$failures): void {
	echo ($ok ? '  ✓ ' : '  ✗ ') . $label . "\n";
	$failures += $ok ? 0 : 1;
};
$is = static fn (?MediaResult $r, string $kind, string $url): bool => $r !== null && $r->kind === $kind && $r->defaultUrl() === $url;

$config = htmlspecialchars((string) json_encode(['mc' => ['streams' => [['kind' => 'main', 'media' => [
	['mimeType' => 'audio/mpeg', 'url' => 'https://p.ard-mcdn.de/a.mp3'],
]]]]]), ENT_QUOTES);
$check($is($resolve('<div data-config="{}"></div><div data-config="' . $config . '"></div>'), 'audio', 'https://p.ard-mcdn.de/a.mp3'), 'data-config: Audio aus mc.streams');

$wdr = '<script>globalObject.gseaInlineMediaData["x"] = { "mediaResource" : { "dflt" : { "videoURL" : "//w.akamaihd.net/i/a.csmil/master.m3u8" } } }; </script>';
$check($is($resolve($wdr), 'video', 'https://w.akamaihd.net/i/a.csmil/master.m3u8'), 'wdr.de: gseaInlineMediaData, HLS');

$sr = '<div data-mediacollection-ardplayer="https://www.sr-mediathek.de/c.php?type=mc&amp;id=1"></div>';
$check($is($resolve($sr), 'video', 'https://v.akamaihd.net/a_P.mp4'), 'sr.de: beste Datei der Mediacollection');
$check($http->requested === ['https://www.sr-mediathek.de/c.php?type=mc&id=1'], 'sr.de: Mediacollection geladen');

$http->requested = [];
$check($resolve('<div data-mediacollection-ardplayer="https://evil.example/c"></div>') === null && $http->requested === [], 'fremder Host wird nicht angefragt');
$check($resolve('<p>Text</p>') === null, 'ohne Player kein Medium');

$jsonLd = static fn (string $json): ?MediaResult => (new JsonLdMediaProvider())->resolve(new MediaContext(
	'https://www.example.de/a.html',
	new SimpleXMLElement('<source type="json-ld" kind="video" />'),
	'<script type="application/ld+json">' . $json . '</script>'
));
$check($is($jsonLd('{"@type":"MediaObject","url":"https://p.ard-mcdn.de/a.mp3"}'), 'audio', 'https://p.ard-mcdn.de/a.mp3'), 'JSON-LD: MediaObject mit url (hr2.de)');
$check($is($jsonLd('{"@type":"AudioObject","contentUrl":"//cdn.br.de/a.mp4"}'), 'audio', 'https://cdn.br.de/a.mp4'), 'JSON-LD: protokoll-relative contentUrl (br.de)');

$api = new class extends MediaHttpClient {
	public function __construct() {
	}

	public function getJson(string $url, array $extraHeaders = []): ?array {
		return str_contains($url, 'kika.de')
			? ['assets' => [
				['type' => 'progressive', 'url' => 'https://v.akamaihd.net/a.mp4'],
				['type' => 'auto', 'url' => 'https://v.akamaized.net/a.mp4.csmil/master.m3u8'],
			]]
			: ['chapterList' => [['urn' => 'urn:srf:audio:ab-1', 'mediaType' => 'AUDIO', 'resourceList' => [
				['url' => 'https://download-media.srf.ch/a.mp3', 'tokenType' => 'NONE'],
			]]]];
	}
};
$context = static fn (string $url, ?string $html = null): MediaContext => new MediaContext($url, new SimpleXMLElement('<source kind="video"/>'), $html);
$check($is((new KikaProvider($api))->resolve($context('https://www.kika.de/x/videos/folge-100')), 'video', 'https://v.akamaized.net/a.mp4.csmil/master.m3u8'), 'kika.de: HLS aus der Video-API');
$check((new KikaProvider($api))->resolve($context('https://www.kika.de/x/uebersicht-100')) === null, 'kika.de: keine Videoseite');
$widget = '<div data-asset="{&quot;urn&quot;:&quot;urn:srf:audio:ab-1&quot;}"></div>';
$check($is((new SrgSsrProvider($api))->resolve($context('https://www.srf.ch/news/a', $widget)), 'audio', 'https://download-media.srf.ch/a.mp3'), 'srf.ch: Audio aus dem Player-Widget');
$check($is((new SrgSsrProvider($api))->resolve($context('https://www.srf.ch/play/tv/a?urn=urn:srf:audio:ab-1')), 'audio', 'https://download-media.srf.ch/a.mp3'), 'srf.ch: URN aus der URL');
$check((new SrgSsrProvider($api))->resolve($context('https://www.srf.ch/news/a', '<p>Text</p>')) === null, 'srf.ch: ohne Player kein Medium');

// ARD Mediathek: Staffelseite, die Folgen stehen vor der Audiodeskription.
$mediathek = new class extends MediaHttpClient {
	/** @var list<string> */
	public array $requested = [];

	public function __construct() {
	}

	public function getJson(string $url, array $extraHeaders = []): ?array {
		$this->requested[] = $url;
		if (str_contains($url, '/grouping/')) {
			$list = static fn (int $season, string $prefix, int $n): array => ['seasonNumber' => (string) $season, 'teasers' => array_map(
				static fn (int $i): array => ['type' => 'ondemand', 'mediumTitle' => "Folge {$i}", 'links' => ['target' => ['id' => "{$prefix}{$i}xxxxx"]]],
				range(1, $n)
			)];
			return ['widgets' => [$list(4, 'alt', 2), $list(5, 'neu', 8), $list(5, 'deskription', 8)]];
		}
		preg_match('#/item/([^?]+)#', $url, $m);
		return ['widgets' => [['type' => 'player_ondemand', 'mediaCollection' => ['embedded' => ['streams' => [
			['kind' => 'main', 'media' => [['url' => "https://v.akamaized.net/{$m[1]}/master.m3u8"]]],
		]]]]]];
	}
};
$season = (new ArdMediathekProvider($mediathek))->resolve($context('https://www.ardmediathek.de/serie/charite/staffel-5/Y3JpZDovL2Rhc2Vyc3RlLmRlL2NoYXJpdGU/5'));
$check($season !== null && array_column($season->variants, 'label') === array_map(static fn (int $i): string => "Folge {$i}", range(1, 8)), 'ardmediathek.de: alle Folgen der Staffel');
$check(str_contains($mediathek->requested[0], '/grouping/Y3JpZDovL2Rhc2Vyc3RlLmRlL2NoYXJpdGU?seasoned=true') && !str_contains(implode(' ', $mediathek->requested), 'deskription'), 'ardmediathek.de: nur die normale Fassung');

echo $failures === 0 ? "Alle Prüfungen bestanden.\n" : "{$failures} Prüfungen fehlgeschlagen.\n";
exit($failures === 0 ? 0 : 1);
