<?php

declare(strict_types=1);

/**
 * Testharness für <pre-filter><collect> am Beispiel content-filters/finanztip.de.xml.
 *
 * Aufruf: php core/tests/test-collect-rules.php
 *
 * Die Newsletter-Ausgaben bestehen aus Layout-Tabellen; der Text muss daraus in
 * Dokumentreihenfolge zusammengesetzt werden, andere Seiten bleiben unberührt.
 */

require __DIR__ . '/autoload.php';

use Merlin\Core\Extraction\ContentExtractorService;
use Merlin\Core\Port\ContentFilterSource;

$filters = new class implements ContentFilterSource {
	public function getMerged(string $domain, ?string $userId = null): ?\SimpleXMLElement {
		return simplexml_load_file(__DIR__ . '/../../content-filters/finanztip.de.xml') ?: null;
	}
	public function normalizeUrlDomain(string $url): string {
		return 'finanztip.de';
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
$filter = static fn (string $html): string => (string) (new ReflectionMethod(ContentExtractorService::class, 'applyPreFilters'))
	->invoke($extractor, $html, 'finanztip.de');

$newsletter = $filter('<html><body><main>'
	. '<div class="chief-editor"><table><tr><td><p>Editorial</p></td></tr></table></div>'
	. '<div class="toc-section"><p>Inhalt</p></div>'
	. '<div class="plr-16"><table><tr><td class="newsletter-header-title">Thema</td></tr>'
	. '<tr><td><p>Erster Absatz</p><ul><li><p>Punkt</p></li></ul></td></tr></table></div>'
	. '<div class="step-by-step-container"><table><tr><td><div class="step-by-step-name">Schritt</div>'
	. '<p>Anleitung</p></td></tr></table></div>'
	. '</main><footer><p>Fußzeile</p></footer></body></html>');
$text = preg_replace('/\s+/', '', $newsletter);

$other = $filter('<html><body><main><div class="plr-16"><p>Ratgeber</p></div></main><footer><p>Fußzeile</p></footer></body></html>');

$checks = [
	'Text in Dokumentreihenfolge, Liste nicht doppelt' => str_contains($text,
		'<article><p>Editorial</p><h2>Thema</h2><p>ErsterAbsatz</p><ul><li><p>Punkt</p></li></ul><h4>Schritt</h4><p>Anleitung</p></article>'),
	'Inhaltsverzeichnis und Fußzeile fallen weg' => !str_contains($newsletter, 'Inhalt<') && !str_contains($newsletter, 'Fußzeile') && !str_contains($newsletter, 'Fu&szlig;zeile'),
	'Seite ohne Newsletter-Block bleibt unverändert' => str_contains($other, 'Ratgeber') && !str_contains($other, '<article>') && str_contains($other, '<footer>'),
];
$failed = 0;
foreach ($checks as $name => $ok) {
	echo ($ok ? '  ok   ' : '  FAIL ') . $name . "\n";
	$failed += $ok ? 0 : 1;
}
exit($failed === 0 ? 0 : 1);
