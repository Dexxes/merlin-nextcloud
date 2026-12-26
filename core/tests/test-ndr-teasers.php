<?php

declare(strict_types=1);

/**
 * Testharness für die Teaserlisten in content-filters/ndr.de.xml.
 *
 * Aufruf: php core/tests/test-ndr-teasers.php
 *
 * Die Listen unter dem Beitrag fliegen raus, der Beitragstext bleibt.
 */

require __DIR__ . '/autoload.php';

use Merlin\Core\Extraction\ContentExtractorService;
use Merlin\Core\Port\ContentFilterSource;

$filters = new class implements ContentFilterSource {
	public function getMerged(string $domain, ?string $userId = null): ?\SimpleXMLElement {
		return simplexml_load_file(__DIR__ . '/../../content-filters/ndr.de.xml') ?: null;
	}
	public function normalizeUrlDomain(string $url): string {
		return 'ndr.de';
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
	'<html><body><article><div class="longdescription"><p>Beitragstext</p></div></article>'
		. '<div class="container"><section class="teasergroup list mediacollection">'
		. '<h1><span>Aus dieser Sendung</span></h1><div class="teaser"><h2>Teaser</h2></div>'
		. '</section></div></body></html>',
	'ndr.de'
);

$ok = !str_contains($out, 'Teaser') && !str_contains($out, 'Aus dieser Sendung')
	&& str_contains($out, 'Beitragstext');
echo ($ok ? '  ok   ' : '  FAIL ') . "Teaserlisten entfernt, Beitragstext bleibt\n";
exit($ok ? 0 : 1);
