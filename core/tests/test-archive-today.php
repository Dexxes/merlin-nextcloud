<?php

declare(strict_types=1);

/**
 * Testharness für ArchiveTodayLayout.
 *
 * Aufruf: php core/tests/test-archive-today.php
 *
 * Absätze, die der Schnappschuss als <div> mit Links und Icons ausliefert,
 * werden wieder <p> und liegen nebeneinander. Andere Seiten bleiben gleich.
 */

require __DIR__ . '/autoload.php';

use Merlin\Core\Extraction\ArchiveTodayLayout;

$html = '<html><body><div id="CONTENT"><div>'
	. '<div><div><span style="display:block"></span>Erster <a href="#">Link<svg aria-hidden="true"><use href="#i"></use></svg></a> weiter.</div></div>'
	. '<div><div></div></div>'
	. '<div><div>Zweiter Absatz.</div></div>'
	. '</div></div></body></html>';

$layout = new ArchiveTodayLayout();
$out = $layout->flatten($html, 'https://archive.ph/abc12');

$ok = str_contains($out, '<div id="CONTENT"><p>Erster <a href="#">Link</a> weiter.</p><p>Zweiter Absatz.</p></div>')
	&& $layout->flatten($html, 'https://example.org/abc12') === $html;
echo ($ok ? '  ok   ' : '  FAIL ') . "Absätze wiederhergestellt, andere Seiten unverändert\n";
if (!$ok) {
	echo $out;
}

// Herausgestellte Zitate, mit und ohne Quelle; große Schrift ohne Anführungszeichen bleibt.
$quotes = '<html><body><div id="CONTENT">'
	. '<section><div><div style="font-family:serif;font-size:28px">»Ein Zitat.«</div>'
	. '<div style="font-size:14px"><div>Name, Funktion</div></div></div></section>'
	. '<section><div style="font-size:28px">»Ohne Quelle.«</div></section>'
	. '<div style="font-size:28px">Große Zahl</div>'
	. '</div></body></html>';
$quoteOut = html_entity_decode($layout->flatten($quotes, 'https://archive.is/abc12'), ENT_NOQUOTES | ENT_HTML5, 'UTF-8');

$quoteOk = str_contains($quoteOut, '<blockquote><p>»Ein Zitat.«</p><cite>Name, Funktion</cite></blockquote>')
	&& str_contains($quoteOut, '<blockquote><p>»Ohne Quelle.«</p></blockquote>')
	&& substr_count($quoteOut, '<blockquote>') === 2;
echo ($quoteOk ? '  ok   ' : '  FAIL ') . "Herausgestellte Zitate erkannt\n";
if (!$quoteOk) {
	echo $quoteOut;
}

// Bildunterschrift hinter der <figure>, Name der Quelle als eigener Block.
$figure = '<html><body><div id="CONTENT"><section><figure><img src="a.jpg"></figure>'
	. '<figcaption><div>Ein Bild</div><span>' . "\n" . 'Foto: <div>Name / Agentur</div></span></figcaption></section></div></body></html>';
$figureOut = $layout->flatten($figure, 'https://archive.ph/abc12');

$figureOk = str_contains($figureOut, '<figure><img src="a.jpg"><figcaption><p>Ein Bild</p><span> Foto: Name / Agentur</span></figcaption></figure>');
echo ($figureOk ? '  ok   ' : '  FAIL ') . "Bildunterschrift und Quelle zusammengesetzt\n";
if (!$figureOk) {
	echo $figureOut;
}
exit($ok && $quoteOk && $figureOk ? 0 : 1);
