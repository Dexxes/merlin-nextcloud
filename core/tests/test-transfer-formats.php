<?php

declare(strict_types=1);

/**
 * Import-/Export-Formate (core/src/Transfer): Erkennen, Lesen, Schreiben,
 * das stückweise JSON-Lesen und das Wiederfinden von Zitaten.
 *
 *   php core/tests/test-transfer-formats.php
 */

require_once __DIR__ . '/autoload.php';

use Merlin\Core\Transfer\Format\InstapaperFormat;
use Merlin\Core\Transfer\Format\WallabagFormat;
use Merlin\Core\Transfer\FormatRegistry;
use Merlin\Core\Transfer\JsonArrayReader;
use Merlin\Core\Transfer\QuoteLocator;
use Merlin\Core\Transfer\TransferException;
use Merlin\Core\Transfer\TransferItem;

$failures = 0;
function check(bool $ok, string $label, mixed $detail = null): void {
	global $failures;
	echo ($ok ? 'ok   ' : 'FAIL ') . $label . ($ok || $detail === null ? '' : ' (' . json_encode($detail) . ')') . "\n";
	$failures += (int) !$ok;
}

$tmp = static function (string $content): string {
	$file = (string) tempnam(sys_get_temp_dir(), 'merlin-transfer-');
	file_put_contents($file, $content);
	return $file;
};
$written = static function (object $format, array $items): string {
	$out = '';
	$format->write($items, static function (string $bytes) use (&$out): void {
		$out .= $bytes;
	});
	return $out;
};
$registry = new FormatRegistry();

// ── Instapaper: Form des echten Exports (CRLF, 6 Spalten) ────────────────────
$csv = $tmp("URL,Title,Selection,Folder,Timestamp,Tags\r\n"
	. "https://blog.instapaper.com/a,Welcome to Instapaper!,\"Instapaper is the best way, really...\",Unread,1798821070,[]\r\n"
	. "https://example.org/b,\"B, mit \"\"Zitat\"\"\",,Archive,1700000000,\"[\"\"go\"\",\"\"web\"\"]\"\r\n"
	. "https://example.org/c,C,,Starred,,\r\n"
	. "https://example.org/d,D,,Rezepte,1700000001,[]\r\n");
check($registry->detect($csv)?->id() === 'instapaper', 'Instapaper erkannt');
$items = iterator_to_array((new InstapaperFormat())->read($csv), false);
check(count($items) === 4, 'vier Einträge', count($items));
check($items[0]->createdAt?->getTimestamp() === 1798821070 && $items[0]->content === null && !$items[0]->isArchived
	&& $items[0]->excerpt === 'Instapaper is the best way, really...' && $items[0]->highlights === [], 'Anrisstext wird Auszug, keine Markierung');
check($items[1]->isArchived && $items[1]->title === 'B, mit "Zitat"' && $items[1]->tags === ['go', 'web'], 'Archiv und Tags', $items[1]->toArray());
check($items[2]->isFavorite && !$items[2]->isArchived && $items[2]->createdAt === null, 'Starred: Favorit, nicht archiviert');
check($items[3]->tags === ['Rezepte'], 'eigener Ordner wird Schlagwort');
$old = $tmp("URL,Title,Selection,Folder\nhttps://example.org/alt,Alt,,Unread\n");
check(iterator_to_array((new InstapaperFormat())->read($old), false)[0]->title === 'Alt', 'alte Form mit vier Spalten');

$again = iterator_to_array((new InstapaperFormat())->read($tmp($written(new InstapaperFormat(), $items))), false);
check(array_map(static fn (TransferItem $i) => [$i->url, $i->title, $i->isArchived, $i->isFavorite, $i->createdAt?->getTimestamp()], $again)
	=== array_map(static fn (TransferItem $i) => [$i->url, $i->title, $i->isArchived, $i->isFavorite, $i->createdAt?->getTimestamp()], $items),
	'Instapaper: Export lässt sich wieder lesen');
check(str_starts_with($written(new InstapaperFormat(), []), "URL,Title,Selection,Folder,Timestamp,Tags\r\n"), 'Kopfzeile wie bei Instapaper');

// ── Wallabag ─────────────────────────────────────────────────────────────────
$json = $tmp(json_encode([
	['is_archived' => 1, 'is_starred' => 0, 'url' => 'https://example.org/w', 'title' => 'W', 'content' => '<p>Text { mit } [Klammern] und "Anführung" \\ Ende</p>',
		'created_at' => '2024-03-01T12:00:00+0100', 'published_by' => ['Erika'], 'tags' => ['a', 'b'],
		'annotations' => [['quote' => 'Text', 'text' => 'Notiz', 'ranges' => [['start' => '/p[1]']]]], 'preview_picture' => 'https://example.org/p.jpg'],
	['is_archived' => 0, 'is_starred' => 1, 'url' => 'https://example.org/x', 'title' => 'X', 'content' => "wallabag can't retrieve contents for this article.", 'tags' => []],
], JSON_PRETTY_PRINT));
check($registry->detect($json)?->id() === 'wallabag', 'Wallabag erkannt');
$items = iterator_to_array((new WallabagFormat())->read($json), false);
check(count($items) === 2 && $items[0]->isArchived && $items[0]->tags === ['a', 'b'] && $items[0]->author === 'Erika'
	&& $items[0]->createdAt?->getTimestamp() === strtotime('2024-03-01T11:00:00Z')
	&& $items[0]->highlights === [['quote' => 'Text', 'note' => 'Notiz']], 'Wallabag: Felder', $items[0]->toArray());
check(str_contains((string) $items[0]->content, '\\ Ende'), 'Inhalt mit Klammern und Backslash');
check($items[1]->isFavorite && $items[1]->content === null, 'Fehlertext von Wallabag gilt als kein Inhalt');
$again = iterator_to_array((new WallabagFormat())->read($tmp($written(new WallabagFormat(), $items))), false);
check($again[0]->content === $items[0]->content && $again[0]->tags === $items[0]->tags && $again[1]->isFavorite, 'Wallabag: Export lässt sich wieder lesen');
check(json_decode($written(new WallabagFormat(), []), true) === [], 'leerer Export ist gültiges JSON');

// Objekte über die Lesegrenze hinweg
$big = [];
for ($i = 0; $i < 300; $i++) {
	$big[] = ['url' => "https://example.org/{$i}", 'content' => str_repeat('ä"{\\]', 200)];
}
check(iterator_to_array(JsonArrayReader::objects($tmp(json_encode($big, JSON_UNESCAPED_UNICODE))), false) === $big, 'große Datei wird vollständig gelesen');
foreach (['[{"a":1},{"b":', '{"a":1}', ''] as $broken) {
	try {
		iterator_to_array(JsonArrayReader::objects($tmp($broken)), false);
		check(false, "beschädigt abgelehnt: {$broken}");
	} catch (TransferException $e) {
		check($e->error === 'import_invalid_file', "beschädigt abgelehnt: {$broken}");
	}
}
check($registry->detect($tmp('<html></html>')) === null, 'fremde Datei: kein Format');

// ── Zitate ───────────────────────────────────────────────────────────────────
$locator = new QuoteLocator('<p>Erster 😀 Absatz.</p><p>Zweiter <em>sehr wichtiger</em> Absatz.</p>');
check($locator->locate('Absatz') === ['startXpath' => 'p[1]/text()[1]', 'startOffset' => 10, 'endXpath' => 'p[1]/text()[1]', 'endOffset' => 16],
	'Offsets in UTF-16 wie im Browser', $locator->locate('Absatz'));
check($locator->locate("sehr\n wichtiger Absatz") === ['startXpath' => 'p[2]/em[1]/text()[1]', 'startOffset' => 0, 'endXpath' => 'p[2]/text()[2]', 'endOffset' => 7],
	'Zitat über Elemente hinweg', $locator->locate("sehr\n wichtiger Absatz"));
check($locator->locate('gibt es nicht') === null, 'nicht gefunden');

if ($failures > 0) {
	echo "\n{$failures} Fehler\n";
	exit(1);
}
echo "\nalle Prüfungen ok\n";
