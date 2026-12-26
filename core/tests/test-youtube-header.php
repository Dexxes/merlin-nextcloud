<?php

declare(strict_types=1);

/**
 * Testharness für <source type="youtube-embed" xpath="…"> in content-filters/heise.de.xml.
 *
 * Aufruf: php core/tests/test-youtube-header.php
 */

require __DIR__ . '/autoload.php';

use Merlin\Core\Extraction\Media\MediaContext;
use Merlin\Core\Extraction\Media\Provider\YoutubeEmbedProvider;

$source = simplexml_load_file(__DIR__ . '/../../content-filters/heise.de.xml')->media->source[0];
$url = 'https://www.heise.de/news/x.html';
$page = static fn (string $head, string $body = ''): string => '<html><body><header class="a-article-header">'
	. $head . '</header><div class="article-content">' . $body . '</div></body></html>';
$iframe = static fn (string $src): string => '<a-opt-in type="Youtube"><noscript><figure><a-iframe name="Youtube" src="' . $src . '"></a-iframe></figure></noscript></a-opt-in>';
$resolve = static fn (?string $html) => (new YoutubeEmbedProvider())->resolve(new MediaContext($url, $source, $html));

$result = $resolve($page($iframe('//www.youtube-nocookie.com/embed/qc1AUe7GXjQ')));
$ok = $result !== null && $result->kind === 'video' && $result->delivery === 'embed'
	&& $result->defaultUrl() === 'https://www.youtube-nocookie.com/embed/qc1AUe7GXjQ'
	&& $resolve($page('', $iframe('//www.youtube-nocookie.com/embed/qc1AUe7GXjQ'))) === null
	&& $resolve($page($iframe('https://example.org/embed/qc1AUe7GXjQ'))) === null
	&& $resolve(null) === null;
echo ($ok ? '  ok   ' : '  FAIL ') . "Video aus dem Artikelkopf, nicht aus dem Text oder von fremden Hosts\n";
exit($ok ? 0 : 1);
