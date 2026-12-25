<?php

declare(strict_types=1);

/**
 * Testharness für Typo3Layout (Artikel aus mehreren TYPO3-Inhaltselementen,
 * z. B. kontextwochenzeitung.de). Aufruf: php core/tests/test-typo3-layout.php
 */

use Merlin\Core\Extraction\Typo3Layout;

require_once __DIR__ . '/autoload.php';

$failures = [];
$ok = static function (bool $condition, string $label) use (&$failures): void {
	echo ($condition ? '  ✓ ' : '  ✗ ') . $label . "\n";
	if (!$condition) {
		$failures[] = $label;
	}
};

$section = static fn (int $n): string => '<article id="c' . $n . '"><div class="container frame"><div class="ce-textpic">'
	. '<div class="ce-gallery"><div class="ce-row"><div class="ce-column"><figure class="image"><img src="/b' . $n . '.jpg"><figcaption>Bild ' . $n . '</figcaption></figure></div></div></div>'
	. '<div class="ce-bodytext"><p>Absatz ' . $n . '</p></div></div></div></article>';

$html = '<html><body><p itemprop="description">Vorspann</p><div itemprop="articleBody">'
	. $section(1) . $section(2) . '</div></body></html>';

$result = (new Typo3Layout())->flatten($html);
$dom = new DOMDocument();
$dom->loadHTML($result, LIBXML_NOERROR);
$xpath = new DOMXPath($dom);
$children = [];
foreach ($xpath->query("//*[@itemprop='articleBody']/*") as $node) {
	$children[] = $node->nodeName . ':' . trim($node->textContent);
}
$ok($children === ['p:Vorspann', 'figure:Bild 1', 'p:Absatz 1', 'figure:Bild 2', 'p:Absatz 2'], 'Vorspann, Bilder und Absätze stehen direkt im Artikeltext');

$single = '<html><body><div itemprop="articleBody">' . $section(1) . '</div></body></html>';
$ok((new Typo3Layout())->flatten($single) === $single, 'nur ein Inhaltselement: unverändert');

$other = '<html><body><div itemprop="articleBody"><article><p>a</p></article><article><p>b</p></article></div></body></html>';
$ok((new Typo3Layout())->flatten($other) === $other, 'ohne TYPO3-Markup: unverändert');

exit($failures === [] ? 0 : 1);
