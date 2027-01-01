<?php

declare(strict_types=1);

namespace Merlin\Core\Transfer;

/**
 * Liest die Objekte eines JSON-Arrays ([{…}, {…}]) einzeln aus einer Datei,
 * damit große Exporte nicht als Ganzes in den Speicher müssen.
 */
final class JsonArrayReader {
	private const CHUNK = 65536;

	/** @return \Generator<int, array<mixed>> */
	public static function objects(string $path): \Generator {
		$handle = fopen($path, 'rb');
		if ($handle === false) {
			throw new TransferException('import_invalid_file');
		}
		try {
			$depth = 0;
			$inString = false;
			$escaped = false;
			$object = '';
			$closed = false;
			$first = true;
			while (($chunk = fread($handle, self::CHUNK)) !== false && $chunk !== '') {
				if ($first) {
					$chunk = ltrim(str_starts_with($chunk, "\xEF\xBB\xBF") ? substr($chunk, 3) : $chunk);
					if (($chunk[0] ?? '') !== '[') {
						throw new TransferException('import_invalid_file');
					}
					$chunk = substr($chunk, 1);
					$first = false;
				}
				$length = strlen($chunk);
				$start = 0; // Anfang des noch nicht übernommenen Teils eines Objekts
				for ($i = 0; $i < $length; $i++) {
					if ($escaped) {
						$escaped = false;
						continue;
					}
					// Alles ohne Bedeutung für die Klammerung überspringen.
					$i += strcspn($chunk, $inString ? '"\\' : '"{}[]', $i);
					if ($i >= $length) {
						break;
					}
					$char = $chunk[$i];
					if ($inString) {
						if ($char === '\\') {
							$escaped = true;
						} else {
							$inString = false;
						}
					} elseif ($char === '"') {
						$inString = true;
					} elseif ($char === '{' || $char === '[') {
						if ($depth === 0) {
							$start = $i;
						}
						$depth++;
					} elseif ($depth === 0) {
						$closed = $char === ']';
						break 2;
					} elseif (--$depth === 0) {
						$object .= substr($chunk, $start, $i - $start + 1);
						$decoded = json_decode($object, true);
						if (!is_array($decoded)) {
							throw new TransferException('import_invalid_file');
						}
						yield $decoded;
						$object = '';
					}
				}
				if ($depth > 0) {
					$object .= substr($chunk, $start);
				}
			}
			if (!$closed) {
				throw new TransferException('import_invalid_file'); // abgeschnitten
			}
		} finally {
			fclose($handle);
		}
	}
}
