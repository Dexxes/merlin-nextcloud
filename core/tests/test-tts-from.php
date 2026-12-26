<?php

declare(strict_types=1);

/** „Ab hier vorlesen“: Kürzen des Vorlesetexts. php core/tests/test-tts-from.php */

require __DIR__ . '/autoload.php';

use Merlin\Core\Service\TtsStreamService;

$service = new TtsStreamService();
$extract = (new ReflectionClass($service))->getMethod('extractPlainText');
$extract->setAccessible(true);
$html = '<p>Der Hund läuft.</p><figure><img src="x"><figcaption>Ein Bild</figcaption></figure>'
	. '<p>Die Katze schläft, z. B. im Garten.</p><h2>Danach</h2><p>Der Hund läuft weiter.</p>';

$run = static fn (string $from, float $pos) => $extract->invoke($service, 'Titel', $html, 'de', $from, $pos);

$failed = 0;
$check = static function (string $name, string $expected, string $actual) use (&$failed): void {
	$ok = str_starts_with($actual, $expected);
	$failed += $ok ? 0 : 1;
	echo ($ok ? 'ok   ' : 'FAIL ') . $name . ($ok ? '' : ': ' . $actual) . "\n";
};

$check('ohne Stelle', 'Der Hund läuft.', $run('', 0.0));
$check('Wort mitten im Text', 'Katze schläft, zum Beispiel', $run('Katze schläft, z. B. im Garten.', 0.3));
$check('über Absatzgrenze ohne Leerzeichen', 'Garten.', $run('Garten.DanachDer Hund', 0.6));
$check('erstes Vorkommen', 'Der Hund läuft.', $run('Der Hund', 0.0));
$check('zweites Vorkommen', 'Der Hund läuft weiter.', $run('Der Hund', 0.8));
$check('Box im Reader, nicht im Vorlesetext', 'Die Katze schläft', $run('Die Katze schläft Jetzt unterstützen und dabei sein', 0.3));
$check('nicht gefunden: nach Lage', 'weiter.', $run('xyzxyz', 0.93));

exit($failed === 0 ? 0 : 1);
