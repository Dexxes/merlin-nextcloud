<?php

declare(strict_types=1);

/**
 * Testharness für die Hero-Bild-Behandlung in Step 12 von
 * ContentExtractorService::processHtml(): stripLeadingImages(),
 * scanForLeadingImages(), resolveLeadingImage(), isSkippableLeadIn(),
 * firstNonWhitespaceElementChild(), firstImageInPicture(), imagesMatchForDedup().
 *
 * Aufruf (auf dem Server, im App-Verzeichnis):
 *   php tools/test-hero-image-dedup.php
 *
 * Hintergrund: #27/#28 hatten contentStartsWithMatchingImage() eingeführt und
 * nachgebessert (WordPress-Größenvarianten, <picture>-Wrapper, AEM-Renditions),
 * damit ein bereits im Content vorhandenes, zum Hero-Bild passendes Bild nicht
 * ein zweites Mal vorangestellt wird. Das Grundproblem blieb: jede neue,
 * bisher unbekannte CDN-/Resize-URL-Form unterläuft den Ähnlichkeitsabgleich
 * erneut, und ein Bild hinter einer kurzen Autorenzeile wurde nie erkannt, da
 * nur der buchstäblich erste Content-Knoten geprüft wurde.
 *
 * stripLeadingImages() ersetzt diese Erkennen-und-ggf.-verzichten-Heuristik
 * durch bedingungsloses Entfernen aller Leitbilder bis zum ersten
 * substantiellen Absatz - das Hero-Bild wird in Step 12 danach IMMER separat
 * eingefügt. imagesMatchForDedup() entscheidet nur noch, welche der dabei
 * gesammelten Captions zum Hero-Bild passt; ein Fehltreffer kostet dadurch
 * höchstens eine fehlende statt einer falschen oder sichtbar doppelten
 * Bild-Anzeige.
 *
 * Der Service wird ohne Konstruktor instanziiert (newInstanceWithoutConstructor):
 * die geprüften Methoden nutzen weder Logger noch Repository, ein
 * Nextcloud-Bootstrap ist deshalb nicht nötig. Composer-Autoload wird von
 * ContentExtractorService.php selbst geladen.
 *
 * Exit-Code 0 = alle Prüfungen bestanden, 1 = mindestens eine fehlgeschlagen.
 */

use Merlin\Core\Extraction\ContentExtractorService;

require_once __DIR__ . '/../vendor/autoload.php';

$service = (new ReflectionClass(ContentExtractorService::class))->newInstanceWithoutConstructor();

$stripLeadingImages = new ReflectionMethod(ContentExtractorService::class, 'stripLeadingImages');
$stripLeadingImages->setAccessible(true);

$imagesMatchForDedup = new ReflectionMethod(ContentExtractorService::class, 'imagesMatchForDedup');
$imagesMatchForDedup->setAccessible(true);

$removeDuplicateHeroImage = new ReflectionMethod(ContentExtractorService::class, 'removeDuplicateHeroImage');
$removeDuplicateHeroImage->setAccessible(true);

$passed   = 0;
$failures = [];

$baseUrl = 'https://example.com/blog/some-article/';

/**
 * Prüft stripLeadingImages(): $expectedRemovedCount Bilder sollen aus $html
 * entfernt werden. Optional: Teilstring, der im verbleibenden Content stehen
 * bleiben bzw. fehlen muss, sowie src/Caption des ERSTEN entfernten Bildes.
 * $expectedFirstCaption=false bedeutet "nicht geprüft" (Caption selbst ist
 * ?string, daher kein string/null-Wert als Sentinel verwendbar).
 */
$checkStrip = function (
	string $label,
	string $html,
	int $expectedRemovedCount,
	?string $expectedRestContains = null,
	?string $expectedRestNotContains = null,
	?string $expectedFirstSrc = null,
	string|false|null $expectedFirstCaption = false
) use ($service, $stripLeadingImages, $baseUrl, &$passed, &$failures): void {
	$result      = $stripLeadingImages->invoke($service, $html, $baseUrl);
	$actualCount = count($result['images']);

	$ok = $actualCount === $expectedRemovedCount;
	if ($ok && $expectedRestContains !== null) {
		$ok = str_contains($result['content'], $expectedRestContains);
	}
	if ($ok && $expectedRestNotContains !== null) {
		$ok = !str_contains($result['content'], $expectedRestNotContains);
	}
	if ($ok && $expectedFirstSrc !== null) {
		$ok = ($result['images'][0]['src'] ?? null) === $expectedFirstSrc;
	}
	if ($ok && $expectedFirstCaption !== false) {
		$ok = ($result['images'][0]['caption'] ?? null) === $expectedFirstCaption;
	}

	if ($ok) {
		$passed++;
		echo "  \033[32m✓\033[0m " . $label . "\n";
		return;
	}
	$failures[] = $label;
	echo "  \033[31m✗ " . $label . "\033[0m\n";
	echo '      erwartet: removedCount=' . $expectedRemovedCount
		. ($expectedRestContains !== null ? ', restContains=' . var_export($expectedRestContains, true) : '')
		. ($expectedRestNotContains !== null ? ', restNotContains=' . var_export($expectedRestNotContains, true) : '')
		. ($expectedFirstSrc !== null ? ', firstSrc=' . var_export($expectedFirstSrc, true) : '')
		. ($expectedFirstCaption !== false ? ', firstCaption=' . var_export($expectedFirstCaption, true) : '')
		. "\n";
	echo '      erhalten: ' . json_encode($result['images'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
	echo '      verbleibender Content: ' . $result['content'] . "\n";
};

/**
 * Prüft imagesMatchForDedup() direkt mit zwei bereits normalisierten URLs -
 * genau die Fälle, die jetzt über die Caption-Zuordnung in Step 12 statt über
 * die (frühere) Entfernungs-Entscheidung laufen.
 */
$checkMatch = function (string $label, string $urlA, string $urlB, bool $expected) use (
	$service, $imagesMatchForDedup, &$passed, &$failures
): void {
	$actual = $imagesMatchForDedup->invoke($service, $urlA, $urlB);

	if ($actual === $expected) {
		$passed++;
		echo "  \033[32m✓\033[0m " . $label . "\n";
		return;
	}
	$failures[] = $label;
	echo "  \033[31m✗ " . $label . "\033[0m\n";
	echo '      erwartet: ' . var_export($expected, true) . "\n";
	echo '      erhalten: ' . var_export($actual, true) . "\n";
};

echo "\n\033[1mstripLeadingImages(): erkannte Wrapper-Formen (Bild wird entfernt)\033[0m\n";

$checkStrip(
	'Einfacher WordPress-Wrapper <p><a><img>',
	'<p><a href="x"><img src="https://example.com/wp-content/uploads/2024/foto.jpg"></a></p><p>Text.</p>',
	1,
	'<p>Text.</p>',
	'<img'
);

$checkStrip(
	'Readability-Wrapper-Div mit mehreren Geschwister-Absätzen bleibt bis auf das Bild erhalten',
	'<div><p><a href="x"><img src="https://example.com/wp-content/uploads/2024/foto.jpg"></a></p><p>Absatz 2</p><p>Absatz 3</p></div>',
	1,
	'<p>Absatz 2</p><p>Absatz 3</p>',
	'<img'
);

$checkStrip(
	'Gutenberg-Bildblock <figure> verschachtelt in Readability-Wrapper-Div',
	'<div><figure><img src="https://example.com/wp-content/uploads/2024/foto.jpg"></figure><p>Text.</p></div>',
	1,
	'<p>Text.</p>',
	'<img'
);

$checkStrip(
	'Altes WP-[caption]-Shortcode-Div: <a><img> plus Geschwister-<p>',
	'<div><a href="x"><img src="https://example.com/wp-content/uploads/2024/foto.jpg"></a><p>Bildunterschrift</p></div><p>Text.</p>',
	1
);

$checkStrip(
	'Geschütztes Leerzeichen (&nbsp;) vor dem verpackten Bild',
	"<div>\u{00A0}<p><a href=\"x\"><img src=\"https://example.com/wp-content/uploads/2024/foto.jpg\"></a></p></div>",
	1
);

$checkStrip(
	'<picture>-Wrapper mit mehreren <source>-Geschwistern vor <img> (responsive Bilder)',
	'<div><picture><source srcset="foto.webp" type="image/webp"><source srcset="foto.avif" type="image/avif"><img src="https://example.com/wp-content/uploads/2024/foto.jpg"></picture></div>',
	1
);

$checkStrip(
	'<picture> mit NICHT selbst-schließenden <source>-Tags (libxml2-Verschachtelung, siehe firstImageInPicture())',
	'<figure><picture>
 <source srcset="a.webp" type="image/webp" width="960" height="540" media="(max-width:768px)">
 <source srcset="b.jpg" type="image/jpeg" width="960" height="540" media="(max-width:768px)">
 <img src="https://example.com/wp-content/uploads/2024/foto.jpg" width="1376" height="774">
</picture></figure>',
	1
);

$checkStrip(
	'Protokoll-relative src wird beim Einsammeln absolut gemacht',
	'<p><a href="x"><img src="//example.com/wp-content/uploads/2024/foto.jpg"></a></p><p>Text.</p>',
	1,
	null,
	null,
	'https://example.com/wp-content/uploads/2024/foto.jpg'
);

$checkStrip(
	'Figcaption wird zusammen mit dem Bild eingesammelt',
	'<figure><img src="https://example.com/foto.jpg"><figcaption>Ein schönes Foto</figcaption></figure><p>Text.</p>',
	1,
	null,
	null,
	null,
	'Ein schönes Foto'
);

echo "\n\033[1mByline/Überschrift vor dem Bild wird übersprungen, nicht entfernt\033[0m\n";

$checkStrip(
	'Kurze Autorenzeile vor dem Bild blockiert die Suche nicht',
	'<p>Von Max Mustermann</p><figure><img src="https://example.com/foto.jpg"></figure><p>' . str_repeat('Echter Fließtext. ', 6) . '</p>',
	1,
	'Von Max Mustermann',
	'<img'
);

$checkStrip(
	'Zwischenüberschrift vor dem Bild blockiert die Suche nicht, unabhängig von der Länge',
	'<h2>Eine ziemlich lange Zwischenüberschrift, länger als achtzig Zeichen sein könnte</h2><figure><img src="https://example.com/foto.jpg"></figure><p>' . str_repeat('Echter Fließtext. ', 6) . '</p>',
	1,
	'<h2>Eine ziemlich lange Zwischenüberschrift'
);

$checkStrip(
	'Mehrere Leitbilder vor dem ersten Absatz werden alle entfernt',
	'<figure><img src="https://example.com/a.jpg"></figure><figure><img src="https://example.com/b.jpg"></figure><p>' . str_repeat('Echter Fließtext. ', 6) . '</p>',
	2
);

echo "\n\033[1mSubstanzieller Absatz vor dem Bild beendet die Suche (Bild bleibt im Content)\033[0m\n";

$checkStrip(
	'Ausreichend langer erster Absatz verhindert das Entfernen eines späteren Bildes',
	'<p>' . str_repeat('Echter Fließtext. ', 6) . '</p><figure><img src="https://example.com/foto.jpg"></figure>',
	0,
	'<img'
);

$checkStrip(
	'Text vor dem Bild innerhalb desselben Wrapper-Elements wird nicht entfernt',
	'<p>Ein Foto: <img src="https://example.com/wp-content/uploads/2024/foto.jpg"></p>',
	0
);

$checkStrip(
	'Nicht unterstützter Wrapper-Tag (z. B. <aside>) wird nicht entpackt',
	'<aside><img src="https://example.com/wp-content/uploads/2024/foto.jpg"></aside><p>Text.</p>',
	0
);

$checkStrip(
	'<section> mit einem <img> als einzigem Kind wird transparent durchstiegen',
	'<section><img src="https://example.com/wp-content/uploads/2024/foto.jpg"></section><p>Text.</p>',
	1,
	'<p>Text.</p>',
	'<img'
);

$checkStrip(
	'<article> mit langer Bildunterschrift blockiert die Suche nicht (rbb24.de-Regression)',
	'<div><article><figure><img src="https://example.com/foto.jpg"><figcaption>' . str_repeat('Lange Bildunterschrift. ', 5) . '</figcaption></figure></article></div>'
		. '<div><p>' . str_repeat('Echter Fließtext. ', 6) . '</p></div>',
	1,
	null,
	null,
	null,
	trim(str_repeat('Lange Bildunterschrift. ', 5))
);

$checkStrip(
	'<main><article><section><div><figure> wird transparent durchstiegen (spiegel.de-Regression)',
	'<main><article><section><div><figure><img src="https://example.com/foto.jpg"></figure></div>'
		. '<div><p>' . str_repeat('Echter Fließtext. ', 6) . '</p></div></section></article></main>',
	1
);

$checkStrip(
	'Leerer src wird nicht als Bild gewertet',
	'<p><a href="x"><img src=""></a></p><p>Text.</p>',
	0
);

$checkStrip(
	'Kein Bild vorhanden - nichts zu entfernen',
	'<p>' . str_repeat('Echter Fließtext. ', 6) . '</p>',
	0
);

$checkStrip(
	'Mehr als MAX_LEAD_IN_NODES kurze Absätze in Folge brechen die Suche sicher ab',
	str_repeat('<p>Kurz.</p>', 25) . '<figure><img src="https://example.com/foto.jpg"></figure>',
	0
);

$checkStrip(
	'Leere <ul> (z. B. Themen-Labels) vor dem Bild blockiert die Suche nicht, unabhängig vom Tag (deutschlandfunkkultur.de-Regression)',
	'<ul></ul><figure><img src="https://example.com/foto.jpg"></figure><p>' . str_repeat('Echter Fließtext. ', 6) . '</p>',
	1,
	null,
	null,
	null,
	null
);

$checkStrip(
	'Kurze Social-Share-Liste (<ul> mit wenig Text) vor dem Bild blockiert die Suche nicht',
	'<ul><li>Teilen</li></ul><figure><img src="https://example.com/foto.jpg"></figure><p>' . str_repeat('Echter Fließtext. ', 6) . '</p>',
	1
);

$checkStrip(
	'Echte Liste mit substantiellem Inhalt vor dem Bild beendet die Suche weiterhin',
	'<ul><li>' . str_repeat('Ein ausführlicher Listeneintrag mit echtem Inhalt. ', 3) . '</li></ul><figure><img src="https://example.com/foto.jpg"></figure>',
	0
);

echo "\n\033[1mimagesMatchForDedup(): URL-Ähnlichkeit für die Caption-Zuordnung in Step 12\033[0m\n";

$checkMatch(
	'WordPress-Größenvariante im Content ("-1024x576") vs. Originaldatei als og:image',
	'https://example.com/wp-content/uploads/2024/foto-1024x576.jpg',
	'https://example.com/wp-content/uploads/2024/foto.jpg',
	true
);

$checkMatch(
	'WordPress-"-scaled"-Datei als og:image (netzpolitik.org) vs. Größenvariante des Originals im Content',
	'https://cdn.netzpolitik.org/wp-upload/2026/09/imago0061783399h-860x484.jpg',
	'https://cdn.netzpolitik.org/wp-upload/2026/09/imago0061783399h-scaled.jpg',
	true
);

$checkMatch(
	'WordPress-"-rotated"-Datei als og:image vs. Größenvariante des Originals im Content',
	'https://example.com/wp-content/uploads/2024/foto-1024x576.jpg',
	'https://example.com/wp-content/uploads/2024/foto-rotated.jpg',
	true
);

$checkMatch(
	'CDN-Resize-Query-String (Jetpack-Photon-Stil) unterscheidet sich nur per "?"',
	'https://example.com/wp-content/uploads/2024/foto.jpg?resize=780%2C439&ssl=1',
	'https://example.com/wp-content/uploads/2024/foto.jpg',
	true
);

$checkMatch(
	'AEM-Bildserver-Renditions (ARD/rbb-Stil): unterschiedliche quality=/size=-Segmente, gleiches Basis-Bild',
	'https://example.com/content/dam/foto.jpg.jpg/quality=160/size=1376x774.jpg',
	'https://example.com/content/dam/foto.jpg.jpg/size=1280x720.jpg',
	true
);

$checkMatch(
	'Domain-Alias derselben Redaktion (rbb24.de vs. altes rbb-online.de), identischer Pfad → Pfad-Fallback greift',
	'https://www.rbb24.de/content/dam/rbb/rbb/rbb24/2026/2026_09/dpa-account/foto.jpg.jpg/quality=160/size=1376x774.jpg',
	'https://www.rbb-online.de/content/dam/rbb/rbb/rbb24/2026/2026_09/dpa-account/foto.jpg.jpg/size=1280x720.jpg',
	true
);

$checkMatch(
	'Komplett anderes Bild (unterschiedlicher Basis-Dateiname) matcht nicht',
	'https://example.com/wp-content/uploads/2024/anderes-foto.jpg',
	'https://example.com/wp-content/uploads/2024/foto.jpg',
	false
);

$checkMatch(
	'Unterschiedlicher Host UND unterschiedlicher Pfad matcht nicht (Pfad-Fallback ist kein Freifahrtschein)',
	'https://cdn-a.example.com/wp-content/uploads/2024/foto.jpg',
	'https://cdn-b.example.com/assets/2024/anderes-foto.jpg',
	false
);

$checkMatch(
	'Größenvariante eines ANDEREN Bildes matcht nicht',
	'https://example.com/wp-content/uploads/2024/anderes-foto-1024x576.jpg',
	'https://example.com/wp-content/uploads/2024/foto.jpg',
	false
);

$checkMatch(
	'TYPO3-Bildserver-Renditions (lto.de-Stil): unterschiedlicher Crop-Hash hinter "csm_<id>", gleiches Basis-Bild',
	'https://www.lto.de/fileadmin/_processed_/3/d/csm_585333926_c7e56823e5.jpg',
	'https://www.lto.de/fileadmin/_processed_/3/d/csm_585333926_caaa07ccb1.jpg',
	true
);

$checkMatch(
	'TYPO3-Bildserver-Rendition eines ANDEREN Basis-Bilds (andere "csm_<id>") matcht nicht',
	'https://www.lto.de/fileadmin/_processed_/3/d/csm_585333926_c7e56823e5.jpg',
	'https://www.lto.de/fileadmin/_processed_/3/d/csm_111222333_caaa07ccb1.jpg',
	false
);

$checkMatch(
	'taz.de-Bildserver: Lazy-Load-Platzhalter im Content ("/14/…webp") vs. og:image ("/1200/…jpeg"), gleiche Basis-ID',
	'https://taz.de/picture/8594055/14/41632941.webp',
	'https://taz.de/picture/8594055/1200/41632941.jpeg',
	true
);

$checkMatch(
	'taz.de-Bildserver-Rendition eines ANDEREN Artikelbilds (andere Basis-ID) matcht nicht',
	'https://taz.de/picture/8594055/14/41632941.webp',
	'https://taz.de/picture/8594055/1200/99999999.jpeg',
	false
);

$checkMatch(
	'taz.de-Bildserver: sprechender Dateiname mit Bindestrichen statt numerischem Hash matcht',
	'https://taz.de/picture/8591408/14/Jugendzentrum-La-Casa-Hellersdorf-Berlin.webp',
	'https://taz.de/picture/8591408/1200/Jugendzentrum-La-Casa-Hellersdorf-Berlin.jpeg',
	true
);

$checkMatch(
	'taz.de-Bildserver: sprechender Dateiname mit eingebetteten Punkten matcht',
	'https://taz.de/picture/8589465/14/TRS.IMG-8042.KevinMazur.webp',
	'https://taz.de/picture/8589465/1200/TRS.IMG-8042.KevinMazur.jpeg',
	true
);

$checkMatch(
	'taz.de-Bildserver: unterschiedliche sprechende Dateinamen (anderes Bild) matcht nicht',
	'https://taz.de/picture/8591408/14/Jugendzentrum-La-Casa-Hellersdorf-Berlin.webp',
	'https://taz.de/picture/8591408/1200/Ein-anderes-Bild.jpeg',
	false
);

$checkMatch(
	'nd-aktuell.de-Bildserver: og:image ("/2400/…") vs. kleinste <picture>-Variante im Content ("/640/…"), gleiche Bild-ID',
	'https://www.nd-aktuell.de/img/jpeg/640/325646',
	'https://www.nd-aktuell.de/img/jpeg/2400/325646',
	true
);

$checkMatch(
	'nd-aktuell.de-Bildserver-Rendition eines ANDEREN Artikelbilds (andere Bild-ID) matcht nicht',
	'https://www.nd-aktuell.de/img/jpeg/640/325646',
	'https://www.nd-aktuell.de/img/jpeg/2400/999999',
	false
);

$checkMatch(
	'spiegel.de-Bildserver: unterschiedliche Breite/Seitenverhältnis-Rendition, gleiche Bild-UUID',
	'https://cdn.prod.www.spiegel.de/images/8ee2a471-d444-4707-83d0-a2f7e3ed4d49_w960_r1.5_fpx29_fpy41.jpg',
	'https://cdn.prod.www.spiegel.de/images/8ee2a471-d444-4707-83d0-a2f7e3ed4d49_w1200_r1.778_fpx29_fpy41.jpg',
	true
);

$checkMatch(
	'spiegel.de-Bildserver: Fokuspunkt mit Nachkommastellen ("_fpx68.62_fpy44.99"), gleiche Bild-UUID',
	'https://cdn.prod.www.spiegel.de/images/042cc0ee-33e8-46ea-94c2-3e1639ee46bb_w960_r1.5_fpx68.62_fpy44.99.jpg',
	'https://cdn.prod.www.spiegel.de/images/042cc0ee-33e8-46ea-94c2-3e1639ee46bb_w1200_r1.778_fpx68.62_fpy44.99.jpg',
	true
);

$checkMatch(
	'spiegel.de-Bildserver-Rendition eines ANDEREN Bilds (andere UUID) matcht nicht',
	'https://cdn.prod.www.spiegel.de/images/11111111-1111-1111-1111-111111111111_w960_r1.5_fpx29_fpy41.jpg',
	'https://cdn.prod.www.spiegel.de/images/22222222-2222-2222-2222-222222222222_w1200_r1.778_fpx29_fpy41.jpg',
	false
);

$checkMatch(
	'tagesspiegel.de-CDN "alternates"-Renditions: og:image ("BASE_16_9_W1400") vs. Content-<figure> ("BASE_21_9_W1000"), gleicher Basispfad',
	'https://www.tagesspiegel.de/images/16093924/alternates/BASE_21_9_W1000/1790325574000/bearb1-223137136.jpeg',
	'https://www.tagesspiegel.de/images/16093924/alternates/BASE_16_9_W1400/1790325574000/bearb1-223137136.jpeg',
	true
);

$checkMatch(
	'tagesspiegel.de-CDN "alternates"-Renditions mit unterschiedlichem Crop-Zeitstempel, gleiche Bild-ID',
	'https://www.tagesspiegel.de/images/16173503/alternates/BASE_21_9_W1000/1792300160000/press-conference-on-a-possible-coalition-government-for-berlin-s-house-of-representatives.jpeg',
	'https://www.tagesspiegel.de/images/16173503/alternates/BASE_16_9_W1400/1792265949000/press-conference-on-a-possible-coalition-government-for-berlin-s-house-of-representatives.jpeg',
	true
);

$checkMatch(
	'tagesspiegel.de-CDN-Rendition eines ANDEREN Artikelbilds (andere Bild-ID) matcht nicht',
	'https://www.tagesspiegel.de/images/16093924/alternates/BASE_21_9_W1000/1790325574000/bearb1-223137136.jpeg',
	'https://www.tagesspiegel.de/images/99999999/alternates/BASE_16_9_W1400/1790325574000/anderes-foto.jpeg',
	false
);

$checkMatch(
	'Ghost-CMS-Bildserver (storage.ghost.io, jacobin.de-Stil): Lazy-Load-Platzhalter im Content ("size/w30") vs. og:image ("size/w1200"), gleiches Basis-Bild',
	'https://storage.ghost.io/c/1b/9d/1b9d5475-fc8b-4167-bce4-6d6bd12ae6ab/content/images/size/w30/2026/09/imago0193356615h.jpg',
	'https://storage.ghost.io/c/1b/9d/1b9d5475-fc8b-4167-bce4-6d6bd12ae6ab/content/images/size/w1200/2026/09/imago0193356615h.jpg',
	true
);

$checkMatch(
	'Ghost-CMS-Bildserver: größte srcset-Variante mit zusätzlichem "format/webp"-Segment matcht ebenfalls',
	'https://storage.ghost.io/c/1b/9d/1b9d5475-fc8b-4167-bce4-6d6bd12ae6ab/content/images/size/w2000/format/webp/2026/09/imago0193356615h.jpg',
	'https://storage.ghost.io/c/1b/9d/1b9d5475-fc8b-4167-bce4-6d6bd12ae6ab/content/images/size/w1200/2026/09/imago0193356615h.jpg',
	true
);

$checkMatch(
	'Ghost-CMS-Bildserver-Rendition eines ANDEREN Artikelbilds (anderer Dateiname) matcht nicht',
	'https://storage.ghost.io/c/1b/9d/1b9d5475-fc8b-4167-bce4-6d6bd12ae6ab/content/images/size/w30/2026/09/anderes-foto.jpg',
	'https://storage.ghost.io/c/1b/9d/1b9d5475-fc8b-4167-bce4-6d6bd12ae6ab/content/images/size/w1200/2026/09/imago0193356615h.jpg',
	false
);

$checkMatch(
	'beck-aktuell.de (Drupal-Bildstile): og:image-Original vs. "styles/<stil>/public"-Rendition mit angehängter .webp-Endung, gleicher Basispfad',
	'https://www.beck-aktuell.de/sites/default/files/styles/1280w720h-webp-80/public/media/2026-08/Sicherheit.jpeg.webp?itok=AGI5d1OB-aN6t6DMi-A8NnMDWd',
	'https://www.beck-aktuell.de/sites/default/files/media/2026-08/Sicherheit.jpeg',
	true
);

$checkMatch(
	'Drupal-Bildstil-Rendition eines ANDEREN Artikelbilds (anderer Dateiname) matcht nicht',
	'https://www.beck-aktuell.de/sites/default/files/styles/1280w720h-webp-80/public/media/2026-08/Sicherheit.jpeg.webp?itok=AGI5d1OB-aN6t6DMi-A8NnMDWd',
	'https://www.beck-aktuell.de/sites/default/files/media/2026-08/Anderes-Bild.jpeg',
	false
);

$checkMatch(
	'beck-aktuell.de: <picture>-Fallback-<img> mit LEEREM Stilnamen ("styles//public/…", vom picturefill-Polyfill erst clientseitig per JS befüllt) matcht trotzdem',
	'https://www.beck-aktuell.de/sites/default/files/styles//public/media/2026-08/Sicherheit.jpeg?itok=',
	'https://www.beck-aktuell.de/sites/default/files/media/2026-08/Sicherheit.jpeg',
	true
);

$checkMatch(
	'medium.com: og:image (resize:fit:1200) vs. <picture>-Variante (resize:fit:1400/format:webp), gleiche Bild-ID',
	'https://miro.medium.com/v2/resize:fit:1400/format:webp/1*Ab3dE_fG.jpeg',
	'https://miro.medium.com/v2/resize:fit:1200/1*Ab3dE_fG.jpeg',
	true
);

$checkMatch(
	'medium.com: andere Bild-ID matcht nicht',
	'https://miro.medium.com/v2/resize:fit:1400/format:webp/1*Ab3dE_fG.jpeg',
	'https://miro.medium.com/v2/resize:fit:1200/1*Xy9zZ_qQ.jpeg',
	false
);

$checkMatch(
	'zeit.de-Bildserver: Fullwidth-Kopfbild "super__767x511" vs. og:image "wide__1300x731" derselben Aufnahme',
	'https://img.zeit.de/feuilleton/2026-07/uwe-steimler-afd-diskursverchiebung-bild/super__767x511',
	'https://img.zeit.de/feuilleton/2026-07/uwe-steimler-afd-diskursverchiebung-bild/wide__1300x731',
	true
);

$checkMatch(
	'zeit.de-Bildserver: srcset-Variante mit "__desktop__scale_2"-Zusatz matcht og:image',
	'https://img.zeit.de/digital/2026-10/openai-entlassung-experten-hacking-ki-sicherheit-foto-1/wide__820x461__desktop__scale_2',
	'https://img.zeit.de/digital/2026-10/openai-entlassung-experten-hacking-ki-sicherheit-foto-1/wide__1300x731',
	true
);

$checkMatch(
	'zeit.de-Bildserver: Rendition eines ANDEREN Bildordners (Autorenporträt) matcht nicht',
	'https://img.zeit.de/autoren/R/Anne_Rabe/anne-rabe/square__999999__110x110',
	'https://img.zeit.de/feuilleton/2026-07/uwe-steimler-afd-diskursverchiebung-bild/wide__1300x731',
	false
);

$thumbor = 'https://th-thumbnailer.cdn-si-edu.com/';
$origin  = '/filters:focal(550x367:551x368)/https://tf-cmsv2-smithsonianmag-media.s3.amazonaws.com/filer_public/4d/41/';
$checkMatch(
	'smithsonianmag.com: Thumbor-Renditions derselben Originaldatei',
	$thumbor . 'mWzJVcISrVbV0d4fhK8LXo8lC5c=/1026x684' . $origin . 'foto.jpg',
	$thumbor . 'uOstnxdjLXCcL7YG4YAPgcTnrBI=/fit-in/1600x0' . $origin . 'foto.jpg',
	true,
);
$checkMatch(
	'smithsonianmag.com: andere Originaldatei matcht nicht',
	$thumbor . 'QK7VE0jJrEoR1hddW52u2Zn4GyU=/fit-in/1072x0' . $origin . 'anderes.jpg',
	$thumbor . 'uOstnxdjLXCcL7YG4YAPgcTnrBI=/fit-in/1600x0' . $origin . 'foto.jpg',
	false,
);

echo "\n\033[1mremoveDuplicateHeroImage(): Duplikat HINTER substantiellem Text wird entfernt\033[0m\n";

$checkRemoveDuplicate = function (
	string $label,
	string $html,
	string $normalizedImageUrl,
	?string $expectedRestNotContains,
	?string $expectedRestContains = null
) use ($service, $removeDuplicateHeroImage, $baseUrl, &$passed, &$failures): void {
	$result = $removeDuplicateHeroImage->invoke($service, $html, $normalizedImageUrl, $baseUrl);

	$ok = $expectedRestNotContains === null || !str_contains($result, $expectedRestNotContains);
	if ($ok && $expectedRestContains !== null) {
		$ok = str_contains($result, $expectedRestContains);
	}

	if ($ok) {
		$passed++;
		echo "  \033[32m✓\033[0m " . $label . "\n";
		return;
	}
	$failures[] = $label;
	echo "  \033[31m✗ " . $label . "\033[0m\n";
	echo '      erhalten: ' . $result . "\n";
};

$checkRemoveDuplicate(
	'fsfe.org-Regression: Intro-Absatz vor og:image-identischer Feature-Grafik - Duplikat wird entfernt',
	'<p>' . str_repeat('Intro-Absatz mit echtem Fließtext. ', 6) . '</p>'
		. '<figure><img src="https://pics.fsfe.org/uploads/medium/47/f0/22cea1e170761aa7ecebc4c16c82.jpg" alt=""></figure>'
		. '<p>' . str_repeat('Weiterer Fließtext. ', 6) . '</p>',
	'https://pics.fsfe.org/uploads/medium/47/f0/22cea1e170761aa7ecebc4c16c82.jpg',
	'<img',
	'Weiterer Fließtext.'
);

$checkRemoveDuplicate(
	'Bild ohne umschließende <figure> wird ebenfalls entfernt, umgebender Text bleibt',
	'<p>' . str_repeat('Intro. ', 6) . '</p><p>Ein Foto: <img src="https://example.com/foto.jpg"> Ende.</p>',
	'https://example.com/foto.jpg',
	'<img',
	'Ein Foto:  Ende.'
);

$checkRemoveDuplicate(
	'beck-aktuell.de-Regression: <picture>-Fallback-<img> (leerer Stilname, per picturefill erst clientseitig befüllt) hinter einer langen Meta-<ul> (Badge/Autor/Rubrik/Datum/Lesezeit > 80 Zeichen, stoppt stripLeadingImages() vorher) wird trotzdem entfernt',
	'<p>Kicker</p>'
		. '<ul><li>NJW</li><li>Forum von Stephan Göcken</li><li>Berufsrecht der Rechtsanwälte und Notare</li><li>18. August 2026</li><li>2 Min.</li></ul>'
		. '<figure><picture><source srcset="https://www.beck-aktuell.de/sites/default/files/styles/1280w720h-webp-80/public/media/2026-08/Sicherheit.jpeg.webp?itok=AGI5d1OB-aN6t6DMi-A8NnMDWd 1x"><img src="https://www.beck-aktuell.de/sites/default/files/styles//public/media/2026-08/Sicherheit.jpeg?itok="></picture><figcaption>© nomadnes/adobe</figcaption></figure>'
		. '<p>' . str_repeat('Weiterer Fließtext. ', 6) . '</p>',
	'https://www.beck-aktuell.de/sites/default/files/media/2026-08/Sicherheit.jpeg',
	'<img',
	'Weiterer Fließtext.'
);

$checkRemoveDuplicate(
	'Nicht passendes Bild bleibt unangetastet',
	'<p>' . str_repeat('Intro. ', 6) . '</p><figure><img src="https://example.com/anderes-foto.jpg"></figure>',
	'https://example.com/foto.jpg',
	null,
	'<img'
);

echo "\n\033[1mfindFigcaptionForImage(): Caption der zur imageUrl passenden Figure im Roh-HTML\033[0m\n";

$findFigcaptionForImage = new ReflectionMethod(ContentExtractorService::class, 'findFigcaptionForImage');
$findFigcaptionForImage->setAccessible(true);

$checkFigcaption = function (string $label, string $html, string $imageUrl, ?string $expected) use (
	$service, $findFigcaptionForImage, &$passed, &$failures
): void {
	$actual = $findFigcaptionForImage->invoke($service, $html, $imageUrl, 'https://example.com/');
	if ($actual === $expected) {
		$passed++;
		echo "  \033[32m✓\033[0m " . $label . "\n";
		return;
	}
	$failures[] = $label;
	echo "  \033[31m✗ " . $label . "\033[0m\n";
	echo '      erwartet: ' . var_export($expected, true) . "\n";
	echo '      erhalten: ' . var_export($actual, true) . "\n";
};

// netzpolitik.org (WordPress-Block-Theme): Autoren-Avatar-Figure steht vor
// dem Beitragsbild, extractHeroImageFromHtml() greift deshalb die falsche
// Figure und die Caption des Beitragsbilds ging verloren.
$netzpolitikHtml = '<html><head><meta charset="utf-8"></head><body><main>'
	. '<figure class="author-avatar"><img src="https://cdn.netzpolitik.org/wp-upload/2024/01/Leonard_Pitz_rund-484x484.jpg" alt="Leonhard Pitz"><figcaption>Leonhard Pitz</figcaption></figure>'
	. '<figure class="alignwide wp-block-post-featured-image"><img width="2560" height="1700" src="https://cdn.netzpolitik.org/wp-upload/2026/09/imago0061783399h-scaled.jpg" srcset="https://cdn.netzpolitik.org/wp-upload/2026/09/imago0061783399h-scaled.jpg 2560w, https://cdn.netzpolitik.org/wp-upload/2026/09/imago0061783399h-729x484.jpg 729w">'
	. '<figcaption class="wp-element-caption">Auch die Deutsche Nationalbibliothek archiviert deutsche Websites. <span class="media-license-caption"> – Alle Rechte vorbehalten: IMAGO / Stefan Noebel-Heise</span></figcaption></figure>'
	. '<div class="entry-content"><p>' . str_repeat('Fließtext. ', 20) . '</p></div>'
	. '</main></body></html>';

$checkFigcaption(
	'Vorangestellte Avatar-Figure wird übersprungen, Caption des passenden Beitragsbilds gefunden (netzpolitik.org)',
	$netzpolitikHtml,
	'https://cdn.netzpolitik.org/wp-upload/2026/09/imago0061783399h-scaled.jpg',
	'Auch die Deutsche Nationalbibliothek archiviert deutsche Websites.  – Alle Rechte vorbehalten: IMAGO / Stefan Noebel-Heise'
);

// theguardian.com: typografische Anführungszeichen im <title> stehen vor
// <meta charset>, libxml las das Dokument dann als Latin-1 ("lifeâs").
$checkFigcaption(
	'UTF-8 bleibt erhalten, wenn vor <meta charset> schon Nicht-ASCII steht (theguardian.com)',
	'<!doctype html><html><head><title>‘People’s dignity’</title><meta charset="utf-8"></head><body>'
		. '<figure><img src="https://i.guim.co.uk/img/media/weber.jpg"><figcaption>Making life’s necessities affordable.</figcaption></figure></body></html>',
	'https://i.guim.co.uk/img/media/weber.jpg',
	'Making life’s necessities affordable.'
);

$checkFigcaption(
	'Treffer über srcset-Variante, wenn src ein Lazy-Load-Platzhalter ist',
	'<html><body><figure><img src="data:image/gif;base64,R0lGOD" srcset="https://example.com/foto-800x450.jpg 800w"><figcaption>Foto: Jane Doe</figcaption></figure></body></html>',
	'https://example.com/foto.jpg',
	'Foto: Jane Doe'
);

$checkFigcaption(
	'Keine passende Figure → keine Caption',
	$netzpolitikHtml,
	'https://example.com/ganz-anderes-bild.jpg',
	null
);

// kontextwochenzeitung.de: TYPO3-Renditions mit Dateiname statt Asset-ID.
if ($imagesMatchForDedup->invoke(
	$service,
	'https://www.kontextwochenzeitung.de/fileadmin/_processed_/0/4/csm_GKN_Scatti_Celeri-20240519-WA0043_116316e878.jpg',
	'https://www.kontextwochenzeitung.de/fileadmin/_processed_/0/4/csm_GKN_Scatti_Celeri-20240519-WA0043_d82b9fe93c.jpg'
)) {
	$passed++;
} else {
	$failures[] = 'TYPO3-Renditions mit Dateiname gelten als gleiches Bild (kontextwochenzeitung.de)';
}

echo "\n" . str_repeat('─', 72) . "\n";
if ($failures === []) {
	echo "\033[32mAlle " . $passed . " Prüfungen bestanden.\033[0m\n";
	exit(0);
}
echo "\033[31m" . count($failures) . ' von ' . ($passed + count($failures)) . " Prüfungen fehlgeschlagen:\033[0m\n";
foreach ($failures as $failure) {
	echo '  · ' . $failure . "\n";
}
exit(1);
