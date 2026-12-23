<?php

declare(strict_types=1);

/**
 * Testharness für content-filters/uebermedien.de.xml.
 *
 * Aufruf: php core/tests/test-uebermedien-filter.php
 *
 * Der Biokasten gehört in die Autorenbox, nicht in den Text; Teaser und die
 * Erklärungen der Glossar-Tooltips haben dort auch nichts zu suchen.
 */

require __DIR__ . '/autoload.php';

use Merlin\Core\Extraction\ContentExtractorService;
use Merlin\Core\Port\ContentFilterSource;

$filters = new class implements ContentFilterSource {
	public function getMerged(string $domain, ?string $userId = null): ?\SimpleXMLElement {
		return simplexml_load_file(__DIR__ . '/../../content-filters/uebermedien.de.xml') ?: null;
	}
	public function normalizeUrlDomain(string $url): string {
		return 'uebermedien.de';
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
$call = static fn (string $method, mixed ...$args): mixed => (new ReflectionMethod(ContentExtractorService::class, $method))
	->invoke($extractor, ...$args);

$tooltip = '<span class="glossary-tooltip"><span class="glossary-link"><a href="#">Journalist</a></span>'
	. '<span class="hidden glossary-tooltip-content clearfix">Person, die recherchiert</span></span>';
$html = '<html><body><div class="entry-content"><p>Erster Absatz</p>'
	. '<div class="entry-content-info-box posts-more half right"><h4>Mehr über X</h4></div>'
	. '<div class="entry-content-info-box author full"><h4>Die Autorin</h4>'
	. '<figure class="author__figure half left"><img src="https://example.org/foto.webp" alt=""></figure>'
	. '<p><strong>Erika Muster </strong>ist ' . $tooltip . '.</p>'
	. '<div class="author__contact"><a class="author__more" href="#">Mehr Artikel</a></div></div>'
	. '</div></body></html>';

$out = (string) $call('applyPreFilters', $html, 'uebermedien.de');

$dom = new DOMDocument();
@$dom->loadHTML('<?xml encoding="utf-8" ?>' . $html);
$xpath = new DOMXPath($dom);
$meta = simplexml_load_file(__DIR__ . '/../../content-filters/uebermedien.de.xml')->metadata;
$image = $xpath->query((string) $meta->{'author-image'}['xpath'])->item(0);
$bio = $xpath->query((string) $meta->{'author-bio'}['xpath'])->item(0);
$bio = $bio === null ? null : $call('cleanAuthorBio', $call('authorBioFromNode', $bio));

$checks = [
	'Biokasten entfernt' => !str_contains($out, 'Die Autorin') && !str_contains($out, 'Erika Muster'),
	'Teaser entfernt, Text bleibt' => !str_contains($out, 'Mehr über') && str_contains($out, 'Erster Absatz'),
	'Foto für die Autorenbox' => $image instanceof DOMElement && $image->getAttribute('src') === 'https://example.org/foto.webp',
	'Bio ohne Glossar-Erklärung' => $bio === 'Erika Muster ist Journalist.',
];
$failed = 0;
foreach ($checks as $name => $ok) {
	echo ($ok ? '  ok   ' : '  FAIL ') . $name . "\n";
	$failed += $ok ? 0 : 1;
}
exit($failed === 0 ? 0 : 1);
