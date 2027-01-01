<?php

declare(strict_types=1);

namespace Merlin\Core\Transfer\Format;

use Merlin\Core\Transfer\TransferItem;

/**
 * Raindrop.io: Export mit id, title, note, excerpt, url, folder, tags,
 * created, cover, highlights, favorite; der Import nimmt url, folder, title,
 * note, tags, created. Raindrop kennt kein Archiv: ein Ordner „Archive“ steht
 * dafür, andere Ordner werden Schlagworte. Der Artikeltext fehlt.
 */
final class RaindropFormat extends CsvFormat {
	private const ARCHIVE = 'Archive';

	public function id(): string {
		return 'raindrop';
	}

	public function label(): string {
		return 'Raindrop.io';
	}

	protected function matches(array $columns): bool {
		return array_diff(['url', 'folder', 'title', 'created'], $columns) === [];
	}

	protected function item(array $row): TransferItem {
		$tags = self::tags($row['tags'] ?? '');
		$archived = false;
		$folders = array_values(array_filter(array_map('trim', explode('/', $row['folder'] ?? ''))));
		foreach ($folders as $i => $folder) {
			if (strcasecmp($folder, self::ARCHIVE) === 0) {
				$archived = true;
				unset($folders[$i]);
			}
		}
		$folder = (string) (end($folders) ?: '');
		if ($folder !== '' && strcasecmp($folder, 'Unsorted') !== 0) {
			array_unshift($tags, $folder);
		}
		return new TransferItem(
			url: $row['url'] ?? '',
			title: $row['title'] ?? '',
			excerpt: ($row['excerpt'] ?? '') ?: null,
			createdAt: self::date($row['created'] ?? ''),
			isArchived: $archived,
			isFavorite: strtolower($row['favorite'] ?? '') === 'true',
			tags: $tags,
			imageUrl: ($row['cover'] ?? '') ?: null,
			note: $row['note'] ?? '',
		);
	}

	protected function header(): array {
		return ['url', 'folder', 'title', 'note', 'tags', 'created'];
	}

	protected function row(TransferItem $item): array {
		return [
			$item->url,
			$item->isArchived ? self::ARCHIVE : '',
			$item->title,
			'',
			implode(', ', $item->tags),
			$item->createdAt?->format(\DateTimeInterface::ATOM) ?? '',
		];
	}
}
