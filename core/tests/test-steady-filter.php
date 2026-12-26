<?php

declare(strict_types=1);

/**
 * Testharness für content-filters/steady.page.xml.
 *
 * Aufruf: php core/tests/test-steady-filter.php
 *
 * Werbeblock, Mitglied-Knopf und die Screenreader-Texte ("Öffnet in neuem
 * Fenster") dürfen nicht im Artikel landen, Text, Links und Bildunterschriften
 * müssen bleiben.
 */

require __DIR__ . '/autoload.php';

use Merlin\Core\Extraction\ContentExtractorService;
use Merlin\Core\Port\ContentFilterSource;

$filters = new class implements ContentFilterSource {
	public function getMerged(string $domain, ?string $userId = null): ?\SimpleXMLElement {
		return simplexml_load_file(__DIR__ . '/../../content-filters/steady.page.xml') ?: null;
	}
	public function normalizeUrlDomain(string $url): string {
		return 'steady.page';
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

$out = (string) (new ReflectionMethod(ContentExtractorService::class, 'applyPreFilters'))->invoke(
	$extractor,
	'<html><body><article class="post__article"><header class="post__header"><div class="post__date_row">'
		. '<div class="post_meta"><span class="sr_only">7 High-Fives</span></div></div></header>'
		. '<div class="post__body post_content">'
		. '<p>Erster Absatz mit <a href="https://example.org/x">Link<span class="sr_only"> (Öffnet in neuem Fenster)</span></a></p>'
		. '<figure><img src="https://example.org/a.jpg" alt=""><figcaption>Bildunterschrift</figcaption></figure>'
		. '<hr><div class="post_content__title_line"><span>Sponsor</span></div>'
		. '<a href="https://sam.steadyhq.com/r/abc"><img src="https://example.org/ad.jpg" alt="Werbeanzeige"></a><hr>'
		. '<div class="post_content__title_line"><span>Zwischentitel</span></div>'
		. '<p>Zweiter Absatz</p><div class="editor__cta_button"><a href="/about">Mitglied werden</a></div>'
		. '</div></article><div class="post__foot"><h2>Neueste Posts</h2></div>'
		. '<section class="post_recommendations"><h2>Empfehlungen</h2></section></body></html>',
	'steady.page'
);

$failures = 0;
$check = static function (bool $ok, string $label) use (&$failures): void {
	echo ($ok ? '  ok   ' : '  FAIL ') . $label . "\n";
	if (!$ok) {
		$failures++;
	}
};

foreach (['Erster Absatz', 'Zweiter Absatz', 'href="https://example.org/x"', 'Bildunterschrift', 'Zwischentitel'] as $keep) {
	$check(str_contains($out, $keep), "bleibt: {$keep}");
}
foreach (['neuem Fenster', 'High-Fives', 'Sponsor', 'sam.steadyhq.com', 'ad.jpg', 'Mitglied werden', 'Neueste Posts', 'Empfehlungen'] as $drop) {
	$check(!str_contains($out, $drop), "entfernt: {$drop}");
}
$check(substr_count($out, '<hr') === 1, 'nur eine Trennlinie bleibt');

if ($failures > 0) {
	echo "\n{$failures} Prüfung(en) fehlgeschlagen.\n";
	exit(1);
}
echo "\nAlle Prüfungen bestanden.\n";
