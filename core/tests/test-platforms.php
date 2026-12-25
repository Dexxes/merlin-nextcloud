<?php

declare(strict_types=1);

/**
 * Testharness für die Erkennung von Plattformen unter eigener Domain
 * (content-filters/$platforms.xml) samt Substack-, WordPress-, Medium-, beehiiv- und Ghost-Filter.
 *
 * Aufruf: php core/tests/test-platforms.php
 *
 * Ohne Composer: echtes ContentFilterRepository mit den Bundle-Filtern aus
 * content-filters/, die DB-Ablage ist ein In-Memory-Stub.
 */

namespace Psr\Log {
	if (!interface_exists(LoggerInterface::class)) {
		interface LoggerInterface {
			public function emergency(string|\Stringable $message, array $context = []): void;
			public function alert(string|\Stringable $message, array $context = []): void;
			public function critical(string|\Stringable $message, array $context = []): void;
			public function error(string|\Stringable $message, array $context = []): void;
			public function warning(string|\Stringable $message, array $context = []): void;
			public function notice(string|\Stringable $message, array $context = []): void;
			public function info(string|\Stringable $message, array $context = []): void;
			public function debug(string|\Stringable $message, array $context = []): void;
			public function log($level, string|\Stringable $message, array $context = []): void;
		}
	}
}

namespace Merlin\SubstackTest {
	require_once __DIR__ . '/autoload.php';

	use Merlin\Core\ContentFilter\ContentFilterMerger;
	use Merlin\Core\ContentFilter\ContentFilterRepository;
	use Merlin\Core\Extraction\ContentExtractorService;
	use Merlin\Core\Port\ContentFilterStore;
	use Psr\Log\LoggerInterface;

	final class Logger implements LoggerInterface {
		public function emergency(string|\Stringable $message, array $context = []): void {}
		public function alert(string|\Stringable $message, array $context = []): void {}
		public function critical(string|\Stringable $message, array $context = []): void {}
		public function error(string|\Stringable $message, array $context = []): void {}
		public function warning(string|\Stringable $message, array $context = []): void {}
		public function notice(string|\Stringable $message, array $context = []): void {}
		public function info(string|\Stringable $message, array $context = []): void {}
		public function debug(string|\Stringable $message, array $context = []): void {}
		public function log($level, string|\Stringable $message, array $context = []): void {}
	}

	/** Eigene Filter je "scope|domain". */
	final class Store implements ContentFilterStore {
		/** @var array<string,string> */
		public array $xml = [];
		public function readXml(string $scope, string $userId, string $domain): ?string { return $this->xml["$scope|$domain"] ?? null; }
		public function findId(string $scope, string $userId, string $domain): ?int { return null; }
		public function insert(string $scope, string $userId, string $domain, string $xml, \DateTime $now, string $updatedBy): void {}
		public function update(int $id, string $xml, \DateTime $now, string $updatedBy): void {}
		public function delete(string $scope, string $userId, string $domain): void {}
		public function deleteAllForUser(string $scope, string $userId): void {}
		public function listDomains(string $scope, ?string $userId = null, bool $sorted = false): array { return []; }
		public function countByDomain(string $scope): array { return []; }
	}

	$failures = 0;
	$check = static function (bool $ok, string $label) use (&$failures): void {
		echo ($ok ? '  ok   ' : '  FAIL ') . $label . "\n";
		if (!$ok) {
			$failures++;
		}
	};

	$logger = new Logger();
	$store  = new Store();
	$repo   = static fn (): ContentFilterRepository => new ContentFilterRepository(
		$store, $logger, new ContentFilterMerger($logger), [__DIR__ . '/../../content-filters']
	);

	$ld = json_encode(['@type' => 'NewsArticle', 'author' => [
		['@type' => 'Person', 'name' => 'Anna Alpha', 'url' => 'https://substack.com/@anna',
			'description' => 'Bio von Anna', 'image' => ['contentUrl' => 'https://substackcdn.com/anna.jpg']],
		['@type' => 'Person', 'name' => 'Ben Beta', 'url' => 'https://substack.com/@ben',
			'description' => 'Bio von Ben', 'image' => ['contentUrl' => 'https://substackcdn.com/ben.jpg']],
	]]);
	$button = static fn (string $href, string $text): string =>
		'<p class="button-wrapper"><a class="button primary" href="' . $href . '"><span>' . $text . '</span></a></p>';
	$page = static fn (string $cdn): string => '<html><head><link rel="preconnect" href="' . $cdn . '">'
		. '<meta name="author" content="Anna Alpha"><meta property="og:description" content="SEO-Text">'
		. '<script type="application/ld+json">' . $ld . '</script></head><body><article>'
		. '<div class="post-header"><h1>Titel</h1><h3 class="subtitle subtitle-x">Der Untertitel</h3></div>'
		. '<div class="available-content"><div class="body markup"><p><span>In weiten Teilen Deutschlands</span></p>'
		. '<div class="subscription-widget-wrap"><div class="subscription-widget"><p>Abo-Kasten</p></div></div>'
		. $button('https://eigene.example/p/x?utm_source=substack&amp;action=share', 'Teilen-Knopf')
		. $button('https://eigene.example/subscribe?', 'Abo-Knopf')
		. $button('https://eigene.example/subscribe', 'Abo-Knopf zwei')
		. '<div class="captioned-button-wrap"><div class="preamble">Danke fürs Lesen</div>'
		. $button('https://eigene.example/subscribe?', 'Abonnieren') . '</div>'
		. $button('https://spenden.example/unterstuetzen', 'Spenden')
		. '<div class="teaser">Eigener Block</div><p>Letzter Absatz</p></div></div></article></body></html>';

	$subscribe = static function (string $domain, string $html) use ($repo, $logger): ?string {
		$class     = new \ReflectionClass(ContentExtractorService::class);
		$extractor = $class->newInstanceWithoutConstructor();
		$class->getProperty('contentFilters')->setValue($extractor, $repo());
		$class->getProperty('logger')->setValue($extractor, $logger);
		return $class->getMethod('detectPlatform')->invoke($extractor, $html, $domain, "https://$domain/p/x");
	};

	$run = static function (string $domain, string $html) use ($repo, $logger): array {
		$class     = new \ReflectionClass(ContentExtractorService::class);
		$extractor = $class->newInstanceWithoutConstructor();
		$class->getProperty('contentFilters')->setValue($extractor, $repo());
		$class->getProperty('logger')->setValue($extractor, $logger);
		$class->getMethod('detectPlatform')->invoke($extractor, $html, $domain, "https://$domain/p/x");
		return [
			(string) $class->getMethod('applyPreFilters')->invoke($extractor, $html, $domain),
			$class->getMethod('extractDomainMetadata')->invoke($extractor, $html, $domain, null, "https://$domain/p/x"),
		];
	};

	$substack = $page('https://substackcdn.com');
	foreach (['eigene.example', 'anna.substack.com'] as $domain) {
		echo "$domain\n";
		[$out, $meta] = $run($domain, $substack);
		foreach (['In weiten Teilen Deutschlands', 'Spenden', 'Eigener Block', 'Letzter Absatz'] as $keep) {
			$check(str_contains($out, $keep), "bleibt: $keep");
		}
		foreach (['Abo-Kasten', 'Teilen-Knopf', 'Abo-Knopf', 'Danke fürs Lesen'] as $drop) {
			$check(!str_contains($out, $drop), "entfernt: $drop");
		}
		$check(($meta['excerpt'] ?? null) === 'Der Untertitel', 'Teaser ist der Untertitel');
		$check(array_column($meta['authors'] ?? [], 'bio') === ['Bio von Anna', 'Bio von Ben'], 'Bio je Person');
		$check(array_column($meta['authors'] ?? [], 'image') === ['https://substackcdn.com/anna.jpg', 'https://substackcdn.com/ben.jpg'], 'Foto je Person');
	}

	echo "Seite ohne Substack-Assets\n";
	[$out] = $run('fremd.example', $page('https://cdn.example'));
	$check(str_contains($out, 'Abo-Kasten'), 'Substack-Filter greift nicht');

	echo "Eigener Filter der Domain ergänzt den Substack-Filter\n";
	$store->xml['admin|eigene.example'] = '<domain name="eigene.example"><pre-filter><remove class="teaser"/></pre-filter>'
		. '<metadata><excerpt xpath="//h1"/></metadata></domain>';
	[$out, $meta] = $run('eigene.example', $substack);
	$check(!str_contains($out, 'Eigener Block') && !str_contains($out, 'Abo-Kasten'), 'Regeln beider Filter greifen');
	$check(($meta['excerpt'] ?? null) === 'Titel', 'eigene Metadaten-Regel hat Vorrang');

	echo "Admin-Anpassung des Substack-Filters gilt auch unter eigener Domain\n";
	$store->xml = ['admin|_.substack.com' => '<domain name="*.substack.com"><pre-filter><remove class="teaser"/></pre-filter></domain>'];
	[$out] = $run('eigene.example', $substack);
	$check(!str_contains($out, 'Eigener Block'), 'Admin-Regel greift');

	echo "WordPress\n";
	$store->xml = [];
	$wp = static fn (string $head): string => '<html><head>' . $head . '</head><body><article>'
		. '<div class="wp-caption alignleft"><img src="a.jpg"><p class="wp-caption-text">Bildtext</p></div>'
		. '<div class="sharedaddy">Teilen-Leiste</div><div id="jp-relatedposts">Ähnliche Beiträge</div>'
		. '<div class="wp-block-jetpack-subscriptions">Abo-Kasten</div><p>Absatz</p></article></body></html>';
	$heads = [
		'REST-Verweis'     => '<link rel="https://api.w.org/" href="https://blog.example/wp-json/">',
		'Theme-Stylesheet' => '<link rel="stylesheet" href="https://blog.example/wp-content/themes/x/style.css">',
	];
	foreach ($heads as $label => $head) {
		[$out] = $run('blog.example', $wp($head));
		$check(str_contains($out, 'Absatz') && !str_contains($out, 'Teilen-Leiste')
			&& !str_contains($out, 'Ähnliche') && !str_contains($out, 'Abo-Kasten'), "erkannt am $label");
	}
	$check(count($repo()->getMerged('_.wordpress.com')->images->caption) === 1, 'Regel für Bildunterschriften vorhanden');
	[$out] = $run('blog.example', $wp('<link rel="stylesheet" href="/style.css">'));
	$check(str_contains($out, 'Teilen-Leiste'), 'ohne WordPress-Merkmal greift der Filter nicht');

	echo "Medium\n";
	$pre = static fn (string $head, string $body): string => $run('blog.example', "<html><head>$head</head><body><article>$body<p>Absatz</p></article></body></html>")[0];
	$out = $pre('<meta property="al:android:package" content="com.medium.reader">', '<h2>Related</h2>');
	$check(!str_contains($out, 'Related') && str_contains($out, 'Absatz'), 'erkannt am App-Verweis');

	echo "beehiiv\n";
	$out = $pre('', '<div id="content-blocks"><div class="_1gqvddm0"><p>Haupttext</p></div><img src="https://media.beehiiv.com/a.png"></div>');
	$check(str_contains($out, 'Haupttext'), 'Artikeltext im Abschnitts-Kasten bleibt');
	$check(array_key_exists('_.beehiiv.com', $repo()->getPlatforms()), 'Plattform eingetragen');

	echo "Ghost\n";
	$out = $pre('<meta name="generator" content="Ghost 6.84">',
		'<div class="kg-card kg-signup-card">Anmelden</div>'
		. '<div class="kg-card kg-button-card"><a href="#/portal/signup">Abo-Knopf</a></div>'
		. '<div class="kg-card kg-button-card"><a href="https://spenden.example">Spenden</a></div>'
		. '<div class="kg-audio-player-container"><div class="kg-audio-player"><span>0:00</span></div></div>');
	foreach (['Anmelden', 'Abo-Knopf', '0:00'] as $drop) {
		$check(!str_contains($out, $drop), "entfernt: $drop");
	}
	$check(str_contains($out, 'Spenden') && str_contains($out, 'Absatz'), 'eigene Knöpfe und Text bleiben');

	echo "Abo-Seite\n";
	$store->xml = [];
	foreach (['eigene.example', 'anna.substack.com'] as $domain) {
		$check($subscribe($domain, $substack) === "https://$domain/subscribe", "Substack: $domain");
	}
	$ghost = '<html><head><meta name="generator" content="Ghost 6.84">%s</head><body></body></html>';
	$check($subscribe('g.example', sprintf($ghost, '<script src="/portal.min.js" data-ghost="x"></script>')) === 'https://g.example/#/portal/signup', 'Ghost mit Mitgliedschaften');
	$check($subscribe('g.example', sprintf($ghost, '')) === null, 'Ghost ohne Mitgliedschaften');
	$check($subscribe('fremd.example', $page('https://cdn.example')) === null, 'sonstige Seite');

	if ($failures > 0) {
		echo "\n{$failures} Prüfung(en) fehlgeschlagen.\n";
		exit(1);
	}
	echo "\nAlle Prüfungen bestanden.\n";
}
