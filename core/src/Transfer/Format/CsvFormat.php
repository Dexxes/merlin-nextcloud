<?php

declare(strict_types=1);

namespace Merlin\Core\Transfer\Format;

use Merlin\Core\Transfer\TransferItem;
use Merlin\Core\Transfer\ExportFormat;
use Merlin\Core\Transfer\ImportFormat;

/**
 * Gemeinsames für Dienste mit CSV-Datei: Spalten werden am Namen erkannt
 * (Groß-/Kleinschreibung und Reihenfolge egal), unbekannte übergangen.
 */
abstract class CsvFormat implements ImportFormat, ExportFormat {
	public function extension(): string {
		return 'csv';
	}

	public function importExtension(): string {
		return 'csv';
	}

	public function contentType(): string {
		return 'text/csv; charset=utf-8';
	}

	/** @param list<string> $columns Kopfzeile, klein geschrieben */
	abstract protected function matches(array $columns): bool;

	/**
	 * @param array<string, string> $row Spaltenname (klein) => Wert
	 * @return TransferItem|null null = Zeile gehört nicht zur Leseliste
	 */
	abstract protected function item(array $row): ?TransferItem;

	/** @return list<string> */
	abstract protected function header(): array;

	/** @return list<string|int> Werte in der Reihenfolge von header() */
	abstract protected function row(TransferItem $item): array;

	public function detects(string $path): bool {
		$head = (string) file_get_contents($path, length: 4096);
		$line = (string) strtok($head, "\r\n");
		return $this->matches(self::columns(str_getcsv($line, ',', '"', '')));
	}

	public function read(string $path): iterable {
		$handle = fopen($path, 'rb');
		if ($handle === false) {
			return;
		}
		try {
			$columns = self::columns(fgetcsv($handle, null, ',', '"', '') ?: []);
			while (($values = fgetcsv($handle, null, ',', '"', '')) !== false) {
				if ($values === [null]) {
					continue; // Leerzeile
				}
				$row = [];
				foreach ($columns as $i => $column) {
					$row[$column] = trim((string) ($values[$i] ?? ''));
				}
				$item = $this->item($row);
				if ($item !== null) {
					yield $item;
				}
			}
		} finally {
			fclose($handle);
		}
	}

	public function write(iterable $items, callable $out): void {
		$buffer = fopen('php://temp', 'w+b');
		$line = static function (array $row) use ($buffer, $out): void {
			rewind($buffer);
			ftruncate($buffer, 0);
			fputcsv($buffer, $row, ',', '"', '', "\r\n");
			rewind($buffer);
			$out((string) stream_get_contents($buffer));
		};
		$line($this->header());
		foreach ($items as $item) {
			$line($this->row($item));
		}
		fclose($buffer);
	}

	/** Unix-Sekunden oder ein Datumstext; ohne Zeitzone gilt UTC. */
	protected static function date(string $value): ?\DateTimeImmutable {
		if ($value === '') {
			return null;
		}
		try {
			return ctype_digit($value)
				? new \DateTimeImmutable('@' . $value)
				: new \DateTimeImmutable($value, new \DateTimeZone('UTC'));
		} catch (\Exception) {
			return null;
		}
	}

	/**
	 * Schlagworte aus einer Zelle: eine Liste in eckigen Klammern (JSON oder
	 * in einfachen Anführungszeichen) oder durch $separators getrennt.
	 *
	 * @return list<string>
	 */
	protected static function tags(string $value, string $separators = ','): array {
		if (str_starts_with($value, '[') && str_ends_with($value, ']')) {
			preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"|\'((?:[^\'\\\\]|\\\\.)*)\'/', $value, $matches, PREG_SET_ORDER);
			$tags = array_map(static fn (array $m): string => stripslashes($m[2] ?? $m[1]), $matches);
		} else {
			$tags = preg_split('/[' . preg_quote($separators, '/') . ']/', $value) ?: [];
		}
		return array_values(array_filter(array_map('trim', $tags), static fn (string $t): bool => $t !== ''));
	}

	/**
	 * @param array<int, string|null> $row
	 * @return list<string>
	 */
	private static function columns(array $row): array {
		return array_values(array_map(static function (?string $name): string {
			$name = (string) $name;
			$name = str_starts_with($name, "\xEF\xBB\xBF") ? substr($name, 3) : $name;
			return strtolower(trim($name, " \t\""));
		}, $row));
	}
}
