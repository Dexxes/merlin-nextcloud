<?php

declare(strict_types=1);

/**
 * Testharness für die Zitatkästen von taz.de (content-filters/taz.de.xml).
 *
 * Aufruf: php core/tests/test-taz-quote.php
 *
 * Der Name des Zitatgebers steht bei taz im Zitatkasten selbst
 * (p.typo-fotocredit) und muss als Quelle erscheinen, nicht als Zitattext.
 */

require __DIR__ . '/autoload.php';

use Merlin\Core\Extraction\ContentExtractorService;
use Merlin\Core\Port\ContentFilterSource;

$filters = new class implements ContentFilterSource {
	public function getMerged(string $domain, ?string $userId = null): ?\SimpleXMLElement {
		return simplexml_load_file(__DIR__ . '/../../content-filters/taz.de.xml') ?: null;
	}
	public function normalizeUrlDomain(string $url): string {
		return 'taz.de';
	}
	public function getUnsupportedDomains(): array { return []; }
	public function isUnsupportedDomain(string $urlDomain): bool {
		return false;
	}
	public function getPlatforms(): array { return []; }
	public function getCaptionCreditPrefixes(): array {
		return [];
	}
	public function readBundle(string $domain): ?string {
		return null;
	}
	public function listFilters(): array {
		return [];
	}
};

$extractor = (new ReflectionClass(ContentExtractorService::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(ContentExtractorService::class, 'contentFilters'))->setValue($extractor, $filters);
$normalize = static fn (string $html): string => (string) (new ReflectionMethod(ContentExtractorService::class, 'normalizeQuotes'))
	->invoke($extractor, $html, 'taz.de');

$failures = 0;
$check = static function (bool $ok, string $label) use (&$failures): void {
	echo ($ok ? '  ok   ' : '  FAIL ') . $label . "\n";
	if (!$ok) {
		$failures++;
	}
};

/** @return array{text: string, source: ?string} erstes Zitat im Ergebnis */
$quote = static function (string $html): array {
	$dom = new DOMDocument();
	@$dom->loadHTML('<?xml encoding="utf-8" ?>' . $html);
	$xpath = new DOMXPath($dom);
	$clean = static fn (string $t): string => trim((string) preg_replace('/\s+/u', ' ', $t));
	$source = $xpath->query('//blockquote/cite[@class="merlin-quote__source"]')->item(0);
	return [
		'text'   => $clean($xpath->query('//blockquote/p[@class="merlin-quote__text"]')->item(0)?->textContent ?? ''),
		'source' => $source === null ? null : $clean($source->textContent),
	];
};

$box = static fn (string $inner): string => '<html><body><div class="typo-r-quote  has-text-text  column">'
	. $inner . '</div></body></html>';

echo "1. Kasten mit Zitatgeber\n";
$out = $normalize($box("\n  Güter müssen gemeinnützig bereitgestellt werden\n  <p class=\"typo-fotocredit pt-xsmall\">\n  Tom Krebs\n  </p>\n"));
$q = $quote($out);
$check($q['text'] === 'Güter müssen gemeinnützig bereitgestellt werden', 'Zitattext ohne den Namen');
$check($q['source'] === 'Tom Krebs', 'Name ist die Quelle');

echo "2. Kasten ohne Zitatgeber\n";
$q = $quote($normalize($box('Nur ein Zitat')));
$check($q['text'] === 'Nur ein Zitat' && $q['source'] === null, 'Zitat ohne Quelle bleibt unverändert');

if ($failures > 0) {
	echo "\n{$failures} Prüfung(en) fehlgeschlagen.\n";
	exit(1);
}
echo "\nAlle Prüfungen bestanden.\n";
