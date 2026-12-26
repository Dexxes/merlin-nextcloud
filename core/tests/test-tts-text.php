<?php

declare(strict_types=1);

// Vorlesetext: die Medien-Fallback-Links ("Zum Video"/"Zum Audio") dürfen
// nicht mitgesprochen werden. Aufruf: php core/tests/test-tts-text.php

require __DIR__ . '/../src/Service/TtsStreamService.php';

use Merlin\Core\Service\TtsStreamService;

$extract = new ReflectionMethod(TtsStreamService::class, 'extractPlainText');
$service = new TtsStreamService();

$html = '<div class="merlin-media" data-media-kind="video">'
	. '<a href="https://example.org/v.mp4" class="merlin-media-fallback-link merlin-video-fallback-link">Zum Video</a></div>'
	. '<a href="https://example.org/a" class="merlin-video-fallback-link">Zum Video</a>'
	. '<figure class="merlin-hero-image"><img src="x.jpg"><figcaption>Bild</figcaption></figure>'
	. '<p>Erster Absatz.</p>'
	. '<figure class="merlin-inline-media"><div class="merlin-inline-media-source">'
	. '<a href="https://example.org/a.mp3" class="merlin-inline-media-fallback-link">Zum Audio</a></div></figure>'
	. '<p>Ein <a href="https://example.org">normaler Link</a> bleibt.</p>';

$text = $extract->invoke($service, 'Titel', $html, 'de');

$failed = 0;
foreach ([
	'kein "Zum Video"'        => !str_contains($text, 'Zum Video'),
	'kein "Zum Audio"'        => !str_contains($text, 'Zum Audio'),
	'Text bleibt erhalten'    => str_contains($text, 'Erster Absatz.'),
	'normale Links bleiben'   => str_contains($text, 'Ein normaler Link bleibt.'),
] as $name => $ok) {
	echo ($ok ? 'ok   ' : 'FAIL ') . $name . PHP_EOL;
	$failed += $ok ? 0 : 1;
}

exit($failed === 0 ? 0 : 1);
