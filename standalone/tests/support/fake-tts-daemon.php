<?php

declare(strict_types=1);

/**
 * Ersatz für den Piper-Daemon (standalone/tests/test-tts-download.php):
 * liefert 10 000 Byte in Stücken. Enthält der Text „KAPUTT“, bricht die
 * Übertragung mitten im Stream ab.
 */

if ($_SERVER['REQUEST_URI'] === '/synthesize') {
	$text = (string) (json_decode((string) file_get_contents('php://input'), true)['text'] ?? '');
	$id = bin2hex(random_bytes(8)) . (str_contains($text, 'KAPUTT') ? 'x' : '');
	http_response_code(201);
	header('Content-Type: application/json');
	echo json_encode(['session_id' => $id]);
	return;
}

header('Content-Type: audio/mpeg');
if (str_ends_with($_SERVER['REQUEST_URI'], 'x')) {
	// Angekündigte Länge nicht erfüllen: curl meldet einen Fehler.
	header('Content-Length: 10000');
	echo 'AUDIO';
	return;
}
for ($i = 0; $i < 20; $i++) {
	echo str_repeat('AUDIO', 100);
	flush();
}
