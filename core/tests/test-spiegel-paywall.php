<?php

declare(strict_types=1);

/**
 * Testharness für die Paywall-Erkennung in content-filters/spiegel.de.xml.
 *
 * Aufruf: php core/tests/test-spiegel-paywall.php
 *
 * SPIEGEL+-Artikel ohne Plus-Hinweis im Kopf (Kolumnen) müssen an der
 * Bezahlschranke im Text erkannt werden, freie Artikel trotz
 * isAccessibleForFree=false nicht.
 */

require __DIR__ . '/autoload.php';

use Merlin\Core\Extraction\ContentExtractorService;
use Merlin\Core\Port\ContentFilterSource;
use Merlin\Core\Service\SiteCredentialService;

$filters = new class implements ContentFilterSource {
	public function getMerged(string $domain, ?string $userId = null): ?\SimpleXMLElement {
		return simplexml_load_file(__DIR__ . '/../../content-filters/spiegel.de.xml') ?: null;
	}
	public function normalizeUrlDomain(string $url): string {
		return 'spiegel.de';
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
		return (string) file_get_contents(__DIR__ . '/../../content-filters/spiegel.de.xml');
	}
	public function listFilters(): array {
		return [];
	}
};

$credentials = (new ReflectionClass(SiteCredentialService::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(SiteCredentialService::class, 'filterRepository'))->setValue($credentials, $filters);

$extractor = (new ReflectionClass(ContentExtractorService::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(ContentExtractorService::class, 'contentFilters'))->setValue($extractor, $filters);
(new ReflectionProperty(ContentExtractorService::class, 'siteCredentials'))->setValue($extractor, $credentials);
$detect = new ReflectionMethod(ContentExtractorService::class, 'detectPaywall');

$page = static fn(string $body): string => '<html><head><script type="application/ld+json">{"isAccessibleForFree":false}</script></head>'
	. '<body><article><header data-area="intro"><h2>Titel</h2></header><div data-area="body">' . $body . '</div></article></body></html>';

$cases = [
	'Bezahlschranke im Text' => [$page('<div data-area="paywall" data-target-id="article-paywall-primary-sale-web"></div>'), true],
	'Freier Artikel' => [$page('<p>Text</p>'), false],
];

$failed = 0;
foreach ($cases as $name => [$html, $expected]) {
	$ok = $detect->invoke($extractor, $html, 'spiegel.de')['isPaywalled'] === $expected;
	$failed += $ok ? 0 : 1;
	echo ($ok ? '  ok   ' : '  FAIL ') . $name . "\n";
}
exit($failed === 0 ? 0 : 1);
