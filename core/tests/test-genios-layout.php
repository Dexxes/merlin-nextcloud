<?php

declare(strict_types=1);

/**
 * Testharness für GeniosLayout (Artikel aus der GENIOS eBib, *.genios.de).
 *
 * Aufruf: php core/tests/test-genios-layout.php
 */

require __DIR__ . '/autoload.php';

use Merlin\Core\Extraction\GeniosLayout;

$page = '<html><head><title>GENIOS eBIB - Alle</title></head><body><div>Trefferliste</div><div id="content">'
	. '<pre class="gray">Beispielblatt vom 24.12.2026, 15:13:00 / Plus</pre><pre class="text">Ressort/Fach' . "\n" . 'Dachzeile</pre>'
	. '<pre class="boldLarge">Überschrift</pre><pre class="bold">Der Vorspann.</pre>'
	. "<pre class=\"text\">Klicken Sie hier, um sich Artikel zu merken.\n\nMehr erfahren\n\nErster &lt;Absatz&gt;.\n\n<b>Zwischentitel</b>\n\nEine Zeile ohne Punkt\n\n<div class=\"doc-box\"><b>Zum Autor</b>\n\n<em class=\"hlt1\">Erika</em> schreibt .</div>\n\n<div class=\"doc-image\"><div>Bildtext ohne Bild.</div></div>\n\nSchluss. Erika Muster<b>berichtet.</b></pre>"
	. '<pre class="italic">Erika Muster</pre><pre class="text"> </pre><pre class="gray">Bildunterschrift: Bildtext ohne Bild.</pre>'
	. '<p><span class="moduleDocumentRights">Alle Rechte vorbehalten</span></p></div></body></html>';

$result = (new GeniosLayout())->convert($page, 'https://bib-voebb.genios.de/document/x');
$out = $result['html'] ?? '';

$failures = 0;
$check = static function (bool $ok, string $label) use (&$failures): void {
	echo ($ok ? '  ok   ' : '  FAIL ') . $label . "\n";
	if (!$ok) {
		$failures++;
	}
};

$check(($result['source'] ?? '') === 'Beispielblatt', 'Quelle');
foreach ([
	'content="Dachzeile: Überschrift"', 'content="Der Vorspann."', 'content="Erika Muster"', 'content="2026-12-24T15:13:00+01:00"',
	'<p>Erster &lt;Absatz&gt;.</p>', '<h2>Zwischentitel</h2>', '<h2>Eine Zeile ohne Punkt</h2>', '<div class="merlin-infobox"><p><strong>Zum Autor</strong></p>', '<p>Erika schreibt.</p></div>', 'Erika Muster <strong>berichtet.</strong>', '<em>Alle Rechte vorbehalten</em>',
] as $keep) {
	$check(str_contains($out, $keep), "enthält: {$keep}");
}
foreach (['Trefferliste', 'Bildtext', 'Ressort', 'Klicken Sie', 'Mehr erfahren', '<pre'] as $drop) {
	$check(!str_contains($out, $drop), "entfernt: {$drop}");
}
$check((new GeniosLayout())->convert($page, 'https://example.org/a') === null, 'andere Domain bleibt');
$check((new GeniosLayout())->convert('<html><body><p>Anmeldung</p></body></html>', 'https://bib-voebb.genios.de/a') === null, 'Seite ohne Artikel bleibt');

if ($failures > 0) {
	echo "\n{$failures} Prüfung(en) fehlgeschlagen.\n";
	exit(1);
}
echo "\nAlle Prüfungen bestanden.\n";
