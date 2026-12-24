<?php

declare(strict_types=1);

/**
 * Testharness für das Entfernen der Domain am Titelende.
 *
 * Aufruf: php core/tests/test-title-suffix.php
 */

require __DIR__ . '/autoload.php';

use Merlin\Core\Extraction\ContentExtractorService;

$extractor = (new ReflectionClass(ContentExtractorService::class))->newInstanceWithoutConstructor();
$strip = new ReflectionMethod(ContentExtractorService::class, 'stripDomainSuffix');

$cases = [
	['Streit beigelegt - Golem.de', 'golem.de', 'Streit beigelegt'],
	['Streit beigelegt | www.golem.de', 'golem.de', 'Streit beigelegt'],
	['Berlin - Brandenburg', 'golem.de', 'Berlin - Brandenburg'],
	['Was ist neu bei Golem.de', 'golem.de', 'Was ist neu bei Golem.de'],
	['Golem.de', 'golem.de', 'Golem.de'],
];

$failed = 0;
foreach ($cases as [$title, $domain, $expected]) {
	$ok = $strip->invoke($extractor, $title, $domain) === $expected;
	$failed += $ok ? 0 : 1;
	echo ($ok ? '  ok   ' : '  FAIL ') . $title . "\n";
}
exit($failed === 0 ? 0 : 1);
