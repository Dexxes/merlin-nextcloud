<?php

declare(strict_types=1);

/**
 * Testharness für die Kurzbiografie von nd-aktuell.de: auf der Autorenseite
 * steht sie als loser Text neben Foto und "Folgen"-Leiste.
 *
 * Aufruf: php core/tests/test-author-bio.php
 */

require __DIR__ . '/autoload.php';

use Merlin\Core\Extraction\ContentExtractorService;

$dom = new DOMDocument();
@$dom->loadHTML('<?xml encoding="utf-8" ?><div class="Redaktion"><h1>Erika Muster</h1><div class="Content">'
	. '<div class="Image Left"><figure><img src="/x.jpg" alt="Erika Muster"></figure></div>'
	. ' Erika Muster schreibt aus Köln. Im Netz bei <a href="#">Mastodon</a> unterwegs. <div class="Clear"></div>'
	. '<div class="Author-Follow"><div>Folgen:</div><ul><li>RSS-Feed</li></ul></div></div></div>');

$filter = simplexml_load_file(__DIR__ . '/../../content-filters/nd-aktuell.de.xml');
$rule = '';
foreach ($filter->metadata->{'author-bio'} as $bio) {
	$rule = (string) $bio['xpath'];
}
$node = (new DOMXPath($dom))->query($rule)->item(0);

$extractor = (new ReflectionClass(ContentExtractorService::class))->newInstanceWithoutConstructor();
$call = static fn (string $method, mixed $arg): mixed => (new ReflectionMethod(ContentExtractorService::class, $method))
	->invoke($extractor, $arg);
$bio = $node === null ? null : $call('cleanAuthorBio', $call('authorBioFromNode', $node));

$ok = $bio === 'Erika Muster schreibt aus Köln. Im Netz bei Mastodon unterwegs.';
echo ($ok ? '  ok   ' : '  FAIL ') . 'Biografie ohne Folgen-Leiste: ' . var_export($bio, true) . "\n";
exit($ok ? 0 : 1);
