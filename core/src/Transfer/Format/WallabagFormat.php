<?php

declare(strict_types=1);

namespace Merlin\Core\Transfer\Format;

use Merlin\Core\Transfer\ExportFormat;
use Merlin\Core\Transfer\ImportFormat;
use Merlin\Core\Transfer\JsonArrayReader;
use Merlin\Core\Transfer\TransferItem;

/**
 * Wallabag: JSON-Export, ein Array von Einträgen. Der Export von Merlin ist
 * die Form, die Wallabag unter „wallabag v2“ importiert (Markierungen liest
 * Wallabag dabei nicht, sie werden deshalb nicht geschrieben).
 */
final class WallabagFormat implements ImportFormat, ExportFormat {
	/** Platzhalter, den Wallabag statt eines Inhalts speichert. */
	private const FETCH_ERROR = "wallabag can't retrieve contents";

	public function id(): string {
		return 'wallabag';
	}

	public function label(): string {
		return 'Wallabag';
	}

	public function extension(): string {
		return 'json';
	}

	public function importExtension(): string {
		return 'json';
	}

	public function contentType(): string {
		return 'application/json; charset=utf-8';
	}

	public function detects(string $path): bool {
		$head = (string) file_get_contents($path, length: 65536);
		$head = ltrim(str_starts_with($head, "\xEF\xBB\xBF") ? substr($head, 3) : $head);
		return str_starts_with($head, '[')
			&& preg_match('/"(is_archived|is_starred|url|content)"\s*:/', $head) === 1;
	}

	public function read(string $path): iterable {
		foreach (JsonArrayReader::objects($path) as $entry) {
			$content = is_string($entry['content'] ?? null) ? trim($entry['content']) : '';
			if (str_starts_with(strip_tags($content), self::FETCH_ERROR)) {
				$content = '';
			}
			$tags = [];
			foreach ((array) ($entry['tags'] ?? []) as $tag) {
				$tag = is_array($tag) ? ($tag['label'] ?? null) : $tag;
				if (is_string($tag)) {
					$tags[] = $tag;
				}
			}
			$highlights = [];
			foreach ((array) ($entry['annotations'] ?? []) as $annotation) {
				if (is_array($annotation) && is_string($annotation['quote'] ?? null) && trim($annotation['quote']) !== '') {
					$highlights[] = ['quote' => $annotation['quote'], 'note' => (string) ($annotation['text'] ?? '')];
				}
			}
			$authors = array_filter((array) ($entry['published_by'] ?? []), 'is_string');
			yield new TransferItem(
				url: self::string($entry, 'url'),
				title: self::string($entry, 'title'),
				content: $content === '' ? null : $content,
				createdAt: self::date($entry['created_at'] ?? null),
				isArchived: !empty($entry['is_archived']),
				isFavorite: !empty($entry['is_starred']),
				tags: $tags,
				imageUrl: self::string($entry, 'preview_picture') ?: null,
				author: $authors === [] ? null : implode(', ', $authors),
				publishedAt: self::date($entry['published_at'] ?? null),
				highlights: $highlights,
			);
		}
	}

	public function write(iterable $items, callable $out): void {
		$out('[');
		$separator = "\n";
		foreach ($items as $item) {
			$out($separator . json_encode([
				'url' => $item->url,
				'title' => $item->title,
				'content' => $item->content ?? '',
				'mimetype' => 'text/html',
				'is_archived' => $item->isArchived ? 1 : 0,
				'is_starred' => $item->isFavorite ? 1 : 0,
				'tags' => $item->tags,
				'created_at' => $item->createdAt?->format(\DateTimeInterface::ATOM),
				'preview_picture' => $item->imageUrl,
			], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
			$separator = ",\n";
		}
		$out("\n]\n");
	}

	/** @param array<mixed> $entry */
	private static function string(array $entry, string $key): string {
		return is_string($entry[$key] ?? null) ? trim($entry[$key]) : '';
	}

	private static function date(mixed $value): ?\DateTimeImmutable {
		if (!is_string($value) || $value === '') {
			return null;
		}
		try {
			return new \DateTimeImmutable($value);
		} catch (\Exception) {
			return null;
		}
	}
}
