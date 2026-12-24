<?php

declare(strict_types=1);

/**
 * Testharness für die Content-Filter medium.com und *.medium.com: Autorenzeile
 * und Teaser im Artikeltext, Abo-Kasten.
 *
 * Aufruf (im App-Verzeichnis, nach composer install):
 *   php tools/test-medium-filter.php
 *
 * Läuft durch die ganze Extraktion (ContentExtractorService::processHtml()).
 * Das Markup ist gekürzt aus
 * https://devspiegel.medium.com/die-nazi-kartei-wird-zum-chat-4da348908a24
 *
 * Exit-Code 0 = alle Prüfungen bestanden, 1 = mindestens eine fehlgeschlagen.
 */

use Merlin\Core\Extraction\ContentExtractorService;
use Merlin\Core\Extraction\Media\InlineMediaService;
use Merlin\Core\Extraction\Media\MediaProviderRegistry;
use Merlin\Core\Extraction\Media\MediaResolverService;
use Merlin\Core\Extraction\Media\Provider;
use Merlin\Core\Extraction\Social\MastodonPostResolverService;
use OCA\Merlin\Service\ContentFilterRepository;
use Psr\Log\NullLogger;

require_once __DIR__ . '/../vendor/autoload.php';
spl_autoload_register(static function (string $class): void {
	$roots = [
		'OCA\\Merlin\\' => __DIR__ . '/../lib/',
		'Merlin\\Core\\' => __DIR__ . '/../../core/src/',
	];
	foreach ($roots as $prefix => $dir) {
		if (str_starts_with($class, $prefix)) {
			$path = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
			if (is_file($path)) {
				require_once $path;
			}
		}
	}
});

$passed   = 0;
$failures = [];
$ok = static function (bool $condition, string $label, mixed $detail = null) use (&$passed, &$failures): void {
	if ($condition) {
		$passed++;
		echo "  \033[32m✓\033[0m " . $label . "\n";
		return;
	}
	$failures[] = $label;
	echo "  \033[31m✗ " . $label . "\033[0m\n";
	if ($detail !== null) {
		echo '      ' . var_export($detail, true) . "\n";
	}
};

/** Bundle-Dateien ohne Datenbank, inklusive Wildcard "_.medium.com" für Subdomains. */
$repo = new class extends ContentFilterRepository {
	public function __construct() {
	}

	public function getMerged(string $domain, ?string $userId = null): ?\SimpleXMLElement {
		$dir    = __DIR__ . '/../../content-filters/';
		$parent = substr((string) strstr($domain, '.'), 1);
		foreach ([$domain, '_.' . $parent] as $candidate) {
			if (is_file($dir . $candidate . '.xml')) {
				return simplexml_load_file($dir . $candidate . '.xml') ?: null;
			}
		}
		return null;
	}

	public function normalizeUrlDomain(string $url): string {
		return preg_replace('/^www\./', '', (string) parse_url($url, PHP_URL_HOST)) ?? '';
	}
};

$logger    = new NullLogger();
// Keine Netzzugriffe: die Medium-Filter haben keine Medienregeln.
$http      = (new ReflectionClass(\Merlin\Core\Extraction\Media\MediaHttpClient::class))->newInstanceWithoutConstructor();
$extractor = (new ReflectionClass(ContentExtractorService::class))->newInstanceWithoutConstructor();
foreach ([
	'logger'               => $logger,
	'contentFilters'       => $repo,
	'mastodonPostResolver' => new MastodonPostResolverService($logger),
	'mediaResolver'        => new MediaResolverService(new MediaProviderRegistry(
		new Provider\ArdMediathekProvider($http), new Provider\ZdfProvider($http), new Provider\ArteProvider($http),
		new Provider\DreiSatProvider($http), new Provider\XPathMediaProvider(), new Provider\JsonLdMediaProvider(), new Provider\YoutubeEmbedProvider(),
		new Provider\ArdPlayerProvider(new InlineMediaService($http, $logger)),
		new Provider\PodigeeProvider($http),
		new Provider\ArdPageProvider($http),
		new Provider\KikaProvider($http),
		new Provider\SrgSsrProvider($http),
	), $repo, $logger),
	'inlineMedia'          => new InlineMediaService($http, $logger),
] as $name => $value) {
	(new ReflectionProperty(ContentExtractorService::class, $name))->setValue($extractor, $value);
}

$extract = static function (string $url, string $html) use ($extractor): array {
	return (new ReflectionMethod(ContentExtractorService::class, 'processHtml'))->invoke($extractor, $url, $html, 'utf-8');
};

$p = static fn (string $inner): string => '<p class="pw-post-body-paragraph nv nw">' . $inner . '</p>';
$filler = static fn (int $n): string => $p('Absatz ' . $n . ': Anfang dieses Jahres hat der SPIEGEL Millionen Karteikarten aus der '
	. 'Mitgliederkartei der NSDAP digital aufbereitet und durchsuchbar gemacht. Das öffentliche Interesse war enorm und ist es bis heute.');
$teaser = 'Millionen historische Karteikarten, Dutzende journalistische Beiträge und jetzt ein persönlicher KI-Rechercheassistent: '
	. 'Mit dem Model Context Protocol (MCP) machen wir eines unserer größten Datenprojekte auf eine völlig neue Weise zugänglich. '
	. 'Ein Experiment an der Schnittstelle von Journalismus, Technologie und Erinnerungskultur.';
$link = static fn (string $id, string $name): string => '<span><a href="https://medium.com/u/' . $id . '" rel="noopener">' . $name . '</a></span>';

$page = static function (string $lead) use ($filler): string {
	return '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8"><title>Die Nazi-Kartei wird zum Chat | by DEV SPIEGEL | Medium</title>'
		. '<meta property="og:title" content="Die Nazi-Kartei wird zum Chat">'
		. '<meta property="og:description" content="Millionen historische Karteikarten, Dutzende journalistische Beiträge und jetzt ein persönlicher KI-Rechercheassistent: Mit dem Model…">'
		. '<meta property="article:author" content="https://devspiegel.medium.com">'
		. '<meta name="author" content="DEV SPIEGEL">'
		. '<script type="application/ld+json">{"@type":"SocialMediaPosting","headline":"Die Nazi-Kartei wird zum Chat","author":{"@type":"Person","name":"DEV SPIEGEL","url":"https://medium.com/@devspiegel"}}</script>'
		. '</head><body><div id="root"><article><div><div><span></span><section><div><div></div><div><div><div><div>'
		. '<h1 class="pw-post-title" data-testid="storyTitle"><strong>Die Nazi-Kartei wird zum Chat</strong></h1>'
		. '<div><div class="speechify-ignore"><div class="speechify-ignore"><div><div><div><span><span><a href="/?source=post_page---byline"><div><div><img data-testid="authorPhoto" alt="DEV SPIEGEL" width="32" height="32" src="https://miro.medium.com/v2/resize:fill:64:64/1*abc.png"><div></div></div></div></a></span></span></div>'
		. '<span><div><div><div><span><span><span><a data-testid="authorName" href="/?source=post_page---byline">DEV SPIEGEL</a></span></span></span></div><div><div></div><button><span><span>Follow</span></span></button></div></div></div></span></div>'
		. '<div><span><div><span data-testid="storyReadTime">5 min read</span><div><span><span>·</span></span></div><span data-testid="storyPublishDate">Oct 22, 2026</span></div></span></div></div>'
		. '<div><div><div><div><div><div class="pw-multi-vote-icon"><span><a data-testid="headerClapButton" href="https://medium.com/m/signin"><span></span></a></span></div><div class="pw-multi-vote-count"><span><span><p><button>3<span></span></button></p></span></span></div></div></div><div><span><span><button></button></span></span></div></div>'
		. '<div><div></div><div><span><span><button data-testid="headerSocialShareButton"><div><p>Share</p></div></button></span></span></div></div></div></div></div></div></div>'
		. $lead . $filler(1) . $filler(2)
		. '<h2><strong>Die NSDAP-Kartei wird zum Chat.</strong></h2>'
		. "<div><div><h2>Get DEV SPIEGEL\u{2019}s stories in\u{00A0}your\u{00A0}inbox</h2></div><div><p>Join Medium for free to get updates from\u{00A0}this\u{00A0}writer.</p></div><div><button>Subscribe</button></div></div>"
		. $filler(3) . $filler(4) . '</div></div></div></div></section></div></div></article></div></body></html>';
};

$url = 'https://devspiegel.medium.com/die-nazi-kartei-wird-zum-chat-4da348908a24';

echo "\n\033[1m1. *.medium.com und medium.com haben dieselben Regeln\033[0m\n";
$normalize = static fn (string $file): string => str_replace('name="*.medium.com"', 'name="medium.com"',
	(string) file_get_contents(__DIR__ . '/../../content-filters/' . $file));
$ok($normalize('medium.com.xml') === $normalize('_.medium.com.xml'), '_.medium.com.xml entspricht medium.com.xml');

echo "\n\033[1m2. Teaser und Autorenzeile im Text\033[0m\n";
$a = $extract($url, $page(
	$p('<strong>' . $teaser . '</strong>')
	. $p("\u{2014} von\u{00A0}Klaus Hueck, " . $link('128fa84bf7b4', 'Gerret von Nordheim') . ' und ' . $link('2bc7ab52d0c6', 'Oliver Trenkamp'))
));
$content = (string) $a['content'];
$ok($a['author'] === 'Klaus Hueck, Gerret von Nordheim, Oliver Trenkamp', 'drei Autoren aus der Zeile', $a['author']);
$ok(($a['authors'] ?? null) === [
	['name' => 'Klaus Hueck', 'url' => null],
	['name' => 'Gerret von Nordheim', 'url' => 'https://medium.com/u/128fa84bf7b4'],
	['name' => 'Oliver Trenkamp', 'url' => 'https://medium.com/u/2bc7ab52d0c6'],
], 'Links aus der Zeile, kein Foto der Publikation', $a['authors'] ?? null);
$ok(str_starts_with((string) $a['excerpt'], 'Millionen historische Karteikarten') && !str_contains((string) $a['excerpt'], 'Die Nazi-Kartei'), 'Teaser ist der fette erste Absatz', $a['excerpt']);
$ok(mb_check_encoding((string) $a['excerpt'], 'UTF-8'), 'gekürzter Teaser ist gültiges UTF-8');
$ok(!str_contains($content, 'Ein Experiment an der Schnittstelle'), 'Teaser nicht mehr im Text', $content);
$ok(!str_contains($content, 'Klaus Hueck'), 'Autorenzeile nicht mehr im Text', $content);
$ok(!str_contains($content, 'in your') && !str_contains($content, 'Join Medium'), 'Abo-Kasten entfernt', $content);
$ok(str_contains($content, 'Absatz 1') && str_contains($content, 'Absatz 4'), 'Artikeltext vollständig');
$ok(!str_contains($content, 'min read') && !str_contains($content, 'Oct 22, 2026') && !str_contains($content, 'Share'), 'Lesezeit, Datum und Knopfleiste entfernt', $content);

echo "\n\033[1m3. Ohne Autorenzeile und ohne fetten Vorspann bleibt alles wie bisher\033[0m\n";
$b = $extract($url, $page($p('<strong>Kurze Zwischenzeile</strong>') . $p('Von Anfang an war klar, dass das ein Experiment ist.')));
$content = (string) $b['content'];
$ok($b['author'] === 'DEV SPIEGEL', 'Autor bleibt das Konto', $b['author']);
$ok(str_contains($content, 'Kurze Zwischenzeile') && str_contains($content, 'Von Anfang an war klar'), 'Absätze bleiben im Text', $content);
$ok(str_starts_with((string) $b['excerpt'], 'Millionen') && str_ends_with((string) $b['excerpt'], 'Model…'), 'Teaser bleibt og:description', $b['excerpt']);

echo "\n\033[1m4. Englische Zeile mit einem Namen, auf medium.com selbst\033[0m\n";
$c = $extract('https://medium.com/@devspiegel/x-4da348908a24', $page($p('<strong><em>' . $teaser . '</em></strong>') . $p('<strong><em>— by </em></strong>' . $link('1', '<strong><em>Sophia Egbert</em></strong>'))));
$ok($c['author'] === 'Sophia Egbert' && ($c['authorUrl'] ?? null) === 'https://medium.com/u/1', 'ein Autor mit Link', [$c['author'], $c['authorUrl'] ?? null]);
$ok(!isset($c['authors'][0]['image']), 'kein Foto der Publikation');

$total = $passed + count($failures);
echo "\n" . ($failures === [] ? "Alle $total Prüfungen bestanden.\n" : count($failures) . " von $total Prüfungen fehlgeschlagen.\n");
exit($failures === [] ? 0 : 1);
