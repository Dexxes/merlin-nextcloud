<?php

declare(strict_types=1);

namespace Merlin\Core\Transfer\Format;

use Merlin\Core\Transfer\ExportFormat;
use Merlin\Core\Transfer\ImportFormat;
use Merlin\Core\Transfer\TransferItem;

/**
 * Instapaper: CSV mit URL,Title,Selection,Folder,Timestamp,Tags (ältere
 * Exporte nur die ersten vier Spalten). Tags ist eine JSON-Liste, Timestamp
 * sind Unix-Sekunden. Der Artikeltext fehlt. Selection enthält auch bloße
 * Anrisstexte und wird deshalb nur als Auszug übernommen.
 */
final class InstapaperFormat implements ImportFormat, ExportFormat {
	private const HEADER = ['URL', 'Title', 'Selection', 'Folder', 'Timestamp', 'Tags'];

	public function id(): string {
		return 'instapaper';
	}

	public function label(): string {
		return 'Instapaper';
	}

	public function extension(): string {
		return 'csv';
	}

	public function importExtension(): string {
		return 'csv';
	}

	public function contentType(): string {
		return 'text/csv; charset=utf-8';
	}

	public function detects(string $path): bool {
		$head = (string) file_get_contents($path, length: 200);
		$head = str_starts_with($head, "\xEF\xBB\xBF") ? substr($head, 3) : $head;
		return str_starts_with(str_replace('"', '', $head), 'URL,Title,Selection,Folder');
	}

	public function read(string $path): iterable {
		$handle = fopen($path, 'rb');
		if ($handle === false) {
			return;
		}
		try {
			fgetcsv($handle, null, ',', '"', ''); // Kopfzeile
			while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
				if ($row === [null]) {
					continue; // Leerzeile
				}
				$folder = trim((string) ($row[3] ?? ''));
				$tags = [];
				if (!in_array($folder, ['', 'Unread', 'Archive', 'Starred'], true)) {
					$tags[] = $folder;
				}
				$decoded = json_decode((string) ($row[5] ?? ''), true);
				foreach (is_array($decoded) ? $decoded : [] as $tag) {
					if (is_string($tag)) {
						$tags[] = $tag;
					}
				}
				$timestamp = (string) ($row[4] ?? '');
				$selection = trim((string) ($row[2] ?? ''));
				yield new TransferItem(
					url: trim((string) $row[0]),
					title: trim((string) ($row[1] ?? '')),
					excerpt: $selection === '' ? null : $selection,
					createdAt: ctype_digit($timestamp) ? new \DateTimeImmutable('@' . $timestamp) : null,
					isArchived: $folder === 'Archive',
					isFavorite: $folder === 'Starred',
					tags: $tags,
				);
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
		$line(self::HEADER);
		foreach ($items as $item) {
			$line([
				$item->url,
				$item->title,
				'',
				// Ein Ordner je Eintrag: Favorit geht vor Archiv.
				$item->isFavorite ? 'Starred' : ($item->isArchived ? 'Archive' : 'Unread'),
				$item->createdAt?->getTimestamp() ?? '',
				json_encode($item->tags, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
			]);
		}
		fclose($buffer);
	}
}
