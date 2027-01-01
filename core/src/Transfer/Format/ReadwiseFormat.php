<?php

declare(strict_types=1);

namespace Merlin\Core\Transfer\Format;

use Merlin\Core\Transfer\TransferItem;

/**
 * Readwise Reader: Bibliotheks-CSV mit Title, URL, Document tags, Saved date
 * und Location (new, later, shortlist, archive, feed). Feed-Einträge sind
 * nicht gespeichert und werden übergangen. Der Artikeltext fehlt.
 */
final class ReadwiseFormat extends CsvFormat {
	public function id(): string {
		return 'readwise';
	}

	public function label(): string {
		return 'Readwise Reader';
	}

	protected function matches(array $columns): bool {
		return in_array('url', $columns, true)
			&& (in_array('document tags', $columns, true) || in_array('reading progress', $columns, true));
	}

	protected function item(array $row): ?TransferItem {
		$location = strtolower($row['location'] ?? '');
		if ($location === 'feed') {
			return null;
		}
		return new TransferItem(
			url: $row['url'] ?? '',
			title: $row['title'] ?? '',
			createdAt: self::date($row['saved date'] ?? ''),
			isArchived: $location === 'archive',
			isFavorite: $location === 'shortlist',
			tags: self::tags($row['document tags'] ?? ''),
		);
	}

	protected function header(): array {
		return ['Title', 'URL', 'Document tags', 'Saved date', 'Location'];
	}

	protected function row(TransferItem $item): array {
		return [
			$item->title,
			$item->url,
			$item->tags === [] ? '' : json_encode($item->tags, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
			$item->createdAt?->format('Y-m-d H:i:sP') ?? '',
			$item->isArchived ? 'archive' : 'later',
		];
	}
}
