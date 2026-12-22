<?php

declare(strict_types=1);

/**
 * Testharness für restoreYoutubeThumbnailEmbeds(): Video-Platzhalter aus
 * Vorschaubild und data-video-id (smithsonianmag.com) werden wieder zum Embed.
 *
 * Aufruf: php core/tests/test-youtube-thumbnail.php
 */

require __DIR__ . '/autoload.php';

use Merlin\Core\Extraction\ContentExtractorService;

$extractor = (new ReflectionClass(ContentExtractorService::class))->newInstanceWithoutConstructor();
$restore = static fn (string $html): string => (string) (new ReflectionMethod(ContentExtractorService::class, 'restoreYoutubeThumbnailEmbeds'))
	->invoke($extractor, $html);

$failures = 0;
$check = static function (bool $ok, string $label) use (&$failures): void {
	echo ($ok ? '  ok   ' : '  FAIL ') . $label . "\n";
	if (!$ok) {
		$failures++;
	}
};

$embed = 'https://www.youtube-nocookie.com/embed/OHcAOlamgDc';

$out = $restore('<html><body><figure class="video"><div><a href="#">Watch on</a>'
	. '<img src="https://i.ytimg.com/vi/OHcAOlamgDc/maxresdefault.jpg" data-video-id="OHcAOlamgDc" alt="Über Papageien">'
	. '<iframe src=""></iframe></div></figure></body></html>');
$check(str_contains($out, 'src="' . $embed . '"'), 'Platzhalter wird zum Embed');
$check(!str_contains($out, 'Watch on') && !str_contains($out, 'ytimg.com'), 'Beiwerk und Vorschaubild sind weg');
$check(!str_contains($out, '?xml'), 'keine Encoding-PI im Ergebnis');

$other = '<html><body><img src="https://i.ytimg.com/vi/AAAAAAAAAAA/hq.jpg" data-video-id="OHcAOlamgDc"></body></html>';
$check($restore($other) === $other, 'Vorschaubild eines anderen Videos bleibt ein Bild');

if ($failures > 0) {
	echo "\n{$failures} Prüfung(en) fehlgeschlagen.\n";
	exit(1);
}
echo "\nAlle Prüfungen bestanden.\n";
