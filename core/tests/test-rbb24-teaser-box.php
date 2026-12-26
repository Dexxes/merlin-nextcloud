<?php

declare(strict_types=1);

/**
 * Testharness für die Teaser-Kästen in content-filters/rbb24.de.xml.
 *
 * Aufruf: php core/tests/test-rbb24-teaser-box.php
 *
 * Kästen mit Verweisen auf andere Artikel (Dachzeile je Teaser) fliegen raus,
 * normale Infokästen bleiben.
 */

require __DIR__ . '/autoload.php';

use Merlin\Core\Extraction\ContentExtractorService;
use Merlin\Core\Port\ContentFilterSource;

$filters = new class implements ContentFilterSource {
	public function getMerged(string $domain, ?string $userId = null): ?\SimpleXMLElement {
		return simplexml_load_file(__DIR__ . '/../../content-filters/rbb24.de.xml') ?: null;
	}
	public function normalizeUrlDomain(string $url): string {
		return 'rbb24.de';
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
	'<html><body><div><p>Erster Absatz</p></div>'
		. '<div><article class="infobox"><div class="infobox__text"><p>Steckbrief</p></div></article></div>'
		. '<div><article class="infobox"><h3 class="infobox__title">Alle Beiträge</h3>'
		. '<div><span class="infobox__roofline">An der Tanke</span><h4 class="infobox__subtitle">Teaser</h4></div>'
		. '</article></div></body></html>',
	'rbb24.de'
);

$ok = !str_contains($out, 'Teaser') && !str_contains($out, 'Alle Beiträge')
	&& str_contains($out, 'Steckbrief') && str_contains($out, 'Erster Absatz');
echo ($ok ? '  ok   ' : '  FAIL ') . "Teaser-Kasten entfernt, Infokasten bleibt\n";
exit($ok ? 0 : 1);
