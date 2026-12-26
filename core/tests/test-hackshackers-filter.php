<?php

declare(strict_types=1);

/**
 * Testharness für content-filters/hackshackers.com.xml.
 *
 * Aufruf: php core/tests/test-hackshackers-filter.php
 *
 * Der Artikelkopf (Schlagwort-Link und Aufmacherbild) darf nicht im Text
 * landen, sonst steht das Bild doppelt unter dem Hero-Bild.
 */

require __DIR__ . '/autoload.php';

use Merlin\Core\Extraction\ContentExtractorService;
use Merlin\Core\Port\ContentFilterSource;

$filters = new class implements ContentFilterSource {
	public function getMerged(string $domain, ?string $userId = null): ?\SimpleXMLElement {
		return simplexml_load_file(__DIR__ . '/../../content-filters/hackshackers.com.xml') ?: null;
	}
	public function normalizeUrlDomain(string $url): string {
		return 'hackshackers.com';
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
	'<html><body><article class="gh-article"><header class="gh-article-header gh-canvas">'
		. '<a class="gh-article-tag" href="/tag/x/">Schlagwort</a>'
		. '<figure class="gh-article-image"><img src="https://example.org/anim.webp" alt=""></figure>'
		. '</header><section class="gh-content"><p>Erster Absatz</p></section></article></body></html>',
	'hackshackers.com'
);

$ok = !str_contains($out, 'anim.webp') && !str_contains($out, 'Schlagwort') && str_contains($out, 'Erster Absatz');
echo ($ok ? '  ok   ' : '  FAIL ') . "Artikelkopf entfernt, Text bleibt\n";
exit($ok ? 0 : 1);
