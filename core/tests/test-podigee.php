<?php

declare(strict_types=1);

/**
 * Testharness für <source type="podigee"> in content-filters/heise.de.xml.
 *
 * Aufruf: php core/tests/test-podigee.php
 */

require __DIR__ . '/autoload.php';

use Merlin\Core\Extraction\Media\MediaContext;
use Merlin\Core\Extraction\Media\MediaHttpClient;
use Merlin\Core\Extraction\Media\Provider\PodigeeProvider;

$http = new class extends MediaHttpClient {
	/** @var list<string> */
	public array $requested = [];

	public function getJson(string $url, array $extraHeaders = []): ?array {
		$this->requested[] = $url;
		return ['episode' => ['media' => ['mp3' => 'https://audio.podigee-cdn.net/1-m-a.mp3?source=webplayer']]];
	}
};

$source = simplexml_load_file(__DIR__ . '/../../content-filters/heise.de.xml')->xpath('//media/source[@type="podigee"]')[0];
$html = '<html><body><div class="a-article-header__podcast-teaser"><a-opt-in type="Podigee"><noscript><div>'
	. '<a-iframe src="https://player.podigee-cdn.net/podcast-player/podigee-podcast-player.html?configuration=%20https%3A%2F%2Fkiupdate.podigee.io%2F702/embed?context=external"></a-iframe>'
	. '</div></noscript></a-opt-in></div></body></html>';

$result = (new PodigeeProvider($http))->resolve(new MediaContext('https://www.heise.de/news/x.html', $source, $html));
$none = (new PodigeeProvider($http))->resolve(new MediaContext('https://www.heise.de/news/y.html', $source, '<html><body><p>Text</p></body></html>'));

$ok = $result !== null && $result->kind === 'audio'
	&& $result->defaultUrl() === 'https://audio.podigee-cdn.net/1-m-a.mp3?source=webplayer'
	&& $http->requested === ['https://kiupdate.podigee.io/702/embed?context=external']
	&& $none === null;
echo ($ok ? '  ok   ' : '  FAIL ') . "Folge aus dem Embed im Artikelkopf, sonst kein Audio\n";
exit($ok ? 0 : 1);
