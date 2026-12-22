<?php

declare(strict_types=1);

/**
 * Testharness für content-filters/rbb24.de.xml.
 *
 * Aufruf: php core/tests/test-rbb24-podcast.php
 *
 * Die Überschrift eines Podcast-Players darf nicht allein im Text stehen bleiben.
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
	public function isUnsupportedDomain(string $urlDomain): bool {
		return false;
	}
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
	'<html><body><div><h4 class="texttitle">Podcast "Muster"</h4><script></script>'
		. '<iframe src="https://www.ardsounds.de/embed/episode/urn:ard:episode:1/"></iframe>'
		. '<h4 class="texttitle">Zwischentitel</h4><p>Erster Absatz</p></div></body></html>',
	'rbb24.de'
);

$ok = !str_contains($out, 'Podcast') && str_contains($out, 'Zwischentitel') && str_contains($out, 'Erster Absatz');
echo ($ok ? '  ok   ' : '  FAIL ') . "Podcast-Überschrift entfernt, andere bleiben\n";
exit($ok ? 0 : 1);
