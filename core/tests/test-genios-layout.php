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

// Aufzählung im <pre>: Der Text dahinter darf nicht verloren gehen.
$heise = '<html><body><div id="content"><pre class="gray">Heise Online, heise online vom 23.12.2026 / Meinung</pre><pre class="text">Journal</pre>'
	. '<pre class="boldLarge">Überschrift</pre>'
	. "<pre class=\"text\">Davor.\nWeiterlesen nach der Anzeige\n<div class=\"sub-header h-3\">Zum Thema</div>\n<ul>\n<li><em class=\"hlt1\">Erster</em> Punkt\n</li><li>Zweiter Punkt\n</li></ul>\nDahinter.\n"
	. "<div class=\"sub-header h-2\">Empfohlener redaktioneller Inhalt</div>\n\nPreisvergleich jetzt laden\nMehr dazu in unserer\nDatenschutzerklärung.\nNach dem Fremdinhalt.\n"
	. '<div class="sub-header h-3">Lesen Sie auch</div><div class="doc-image"><img src="/x" alt=""><div class="doc-image-text"></div></div><div class="sub-header h-3">Anderer Artikel</div>heise+ exklusiv</pre>'
	. '<pre class="italic">Erika Muster</pre></div></body></html>';
$out = (new GeniosLayout())->convert($heise, 'https://bib-voebb.genios.de/document/y')['html'] ?? '';
foreach (['<title>Überschrift</title>', '<p>Davor.</p>', '<h2>Zum Thema</h2>', '<ul><li>Erster Punkt</li><li>Zweiter Punkt</li></ul>', '<p>Dahinter.</p>', '<p>Nach dem Fremdinhalt.</p>', 'content="Erika Muster"'] as $keep) {
	$check(str_contains($out, $keep), "enthält: {$keep}");
}
foreach (['Weiterlesen', 'Preisvergleich', 'Lesen Sie auch', 'Anderer Artikel', 'exklusiv'] as $drop) {
	$check(!str_contains($out, $drop), "entfernt: {$drop}");
}

// Doppelt gelieferte Seite: die Wiederholung fällt weg, ein einzelner gleicher Absatz bleibt.
$twice = "Eins.\nZwei.\nDrei.\n";
$repeated = '<html><body><div id="content"><pre class="boldLarge">Titel</pre><pre class="text">' . $twice . $twice . "Vier.\nEins.\n" . '</pre></div></body></html>';
$out = (new GeniosLayout())->convert($repeated, 'https://bib-voebb.genios.de/document/z')['html'] ?? '';
$check(substr_count($out, '<h2>Eins.</h2>') + substr_count($out, '<p>Eins.</p>') === 2, 'Wiederholung entfernt, einzelner Absatz bleibt');
$check(substr_count($out, 'Drei.') === 1 && str_contains($out, 'Vier.'), 'Text um die Wiederholung bleibt');

if ($failures > 0) {
	echo "\n{$failures} Prüfung(en) fehlgeschlagen.\n";
	exit(1);
}
echo "\nAlle Prüfungen bestanden.\n";
