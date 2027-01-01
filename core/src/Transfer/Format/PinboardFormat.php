<?php

declare(strict_types=1);

namespace Merlin\Core\Transfer\Format;

use Merlin\Core\Transfer\TransferItem;
use Merlin\Core\Transfer\ExportFormat;
use Merlin\Core\Transfer\ImportFormat;
use Merlin\Core\Transfer\JsonArrayReader;

/**
 * Pinboard: Import aus dem JSON-Backup (href, description = Titel, extended =
 * Notiz, tags durch Leerzeichen, toread). Export als Lesezeichen-HTML
 * (Netscape), das nimmt Pinboard beim Import an. „toread“ entspricht „nicht
 * archiviert“; Favoriten kennen beide Dateien nicht.
 */
final class PinboardFormat implements ImportFormat, ExportFormat {
	public function id(): string {
		return 'pinboard';
	}

	public function label(): string {
		return 'Pinboard';
	}

	public function extension(): string {
		return 'html';
	}

	public function importExtension(): string {
		return 'json';
	}

	public function contentType(): string {
		return 'text/html; charset=utf-8';
	}

	public function detects(string $path): bool {
		$head = (string) file_get_contents($path, length: 65536);
		$head = ltrim(str_starts_with($head, "\xEF\xBB\xBF") ? substr($head, 3) : $head);
		return str_starts_with($head, '[')
			&& preg_match('/"href"\s*:/', $head) === 1
			&& preg_match('/"(toread|extended)"\s*:/', $head) === 1;
	}

	public function read(string $path): iterable {
		foreach (JsonArrayReader::objects($path) as $entry) {
			$string = static fn (string $key): string => is_string($entry[$key] ?? null) ? trim($entry[$key]) : '';
			try {
				$createdAt = $string('time') === '' ? null : new \DateTimeImmutable($string('time'));
			} catch (\Exception) {
				$createdAt = null;
			}
			yield new TransferItem(
				url: $string('href'),
				title: $string('description'),
				createdAt: $createdAt,
				isArchived: $string('toread') !== 'yes',
				tags: preg_split('/\s+/', $string('tags'), -1, PREG_SPLIT_NO_EMPTY) ?: [],
				note: $string('extended'),
			);
		}
	}

	public function write(iterable $items, callable $out): void {
		$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$out("<!DOCTYPE NETSCAPE-Bookmark-file-1>\n"
			. "<META HTTP-EQUIV=\"Content-Type\" CONTENT=\"text/html; charset=UTF-8\">\n"
			. "<TITLE>Bookmarks</TITLE>\n<H1>Bookmarks</H1>\n<DL><p>\n");
		foreach ($items as $item) {
			// Pinboard trennt Schlagworte durch Leerzeichen.
			$tags = array_map(static fn (string $t): string => (string) preg_replace('/[\s,]+/u', '-', trim($t)), $item->tags);
			$out('<DT><A HREF="' . $escape($item->url) . '"'
				. ($item->createdAt === null ? '' : ' ADD_DATE="' . $item->createdAt->getTimestamp() . '"')
				. ' PRIVATE="1" TOREAD="' . ($item->isArchived ? '0' : '1') . '"'
				. ' TAGS="' . $escape(implode(',', $tags)) . '">'
				. $escape($item->title !== '' ? $item->title : $item->url) . "</A>\n");
		}
		$out("</DL><p>\n");
	}
}
