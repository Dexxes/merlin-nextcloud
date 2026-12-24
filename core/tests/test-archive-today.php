<?php

declare(strict_types=1);

/**
 * Testharness für ArchiveTodayLayout.
 *
 * Aufruf: php core/tests/test-archive-today.php
 *
 * Absätze, die der Schnappschuss als <div> mit Links und Icons ausliefert,
 * werden wieder <p> und liegen nebeneinander. Andere Seiten bleiben gleich.
 */

require __DIR__ . '/autoload.php';

use Merlin\Core\Extraction\ArchiveTodayLayout;

$html = '<html><body><div id="CONTENT"><div>'
	. '<div><div><span style="display:block"></span>Erster <a href="#">Link<svg aria-hidden="true"><use href="#i"></use></svg></a> weiter.</div></div>'
	. '<div><div></div></div>'
	. '<div><div>Zweiter Absatz.</div></div>'
	. '</div></div></body></html>';

$layout = new ArchiveTodayLayout();
$out = $layout->flatten($html, 'https://archive.ph/abc12');

$ok = str_contains($out, '<div id="CONTENT"><p>Erster <a href="#">Link</a> weiter.</p><p>Zweiter Absatz.</p></div>')
	&& $layout->flatten($html, 'https://example.org/abc12') === $html;
echo ($ok ? '  ok   ' : '  FAIL ') . "Absätze wiederhergestellt, andere Seiten unverändert\n";
if (!$ok) {
	echo $out;
}
exit($ok ? 0 : 1);
