<?php

declare(strict_types=1);

namespace Merlin\Core\Transfer\Format;

use Merlin\Core\Transfer\ExperimentalFormat;
use Merlin\Core\Transfer\TransferItem;

/**
 * Matter: CSV mit URL, Title, Author, Tags, In Queue, Favorited und
 * Last Interaction Date. Matter beschreibt die Spalten nirgends; die Namen
 * stammen nicht aus einer geprüften Exportdatei. Der Artikeltext fehlt.
 */
final class MatterFormat extends CsvFormat implements ExperimentalFormat {
	public function id(): string {
		return 'matter';
	}

	public function label(): string {
		return 'Matter';
	}

	protected function matches(array $columns): bool {
		return in_array('url', $columns, true)
			&& (in_array('in queue', $columns, true) || in_array('last interaction date', $columns, true));
	}

	protected function item(array $row): TransferItem {
		return new TransferItem(
			url: $row['url'] ?? '',
			title: $row['title'] ?? '',
			createdAt: self::date($row['last interaction date'] ?? ''),
			// Nicht mehr in der Warteschlange = archiviert.
			isArchived: in_array(strtolower($row['in queue'] ?? ''), ['false', 'no', '0'], true),
			isFavorite: in_array(strtolower($row['favorited'] ?? ''), ['true', 'yes', '1'], true),
			tags: self::tags($row['tags'] ?? '', ';,'),
			author: ($row['author'] ?? '') ?: null,
		);
	}

	protected function header(): array {
		return ['Title', 'Author', 'URL', 'Tags', 'In Queue', 'Favorited', 'Last Interaction Date'];
	}

	protected function row(TransferItem $item): array {
		return [
			$item->title,
			$item->author ?? '',
			$item->url,
			implode(';', $item->tags),
			$item->isArchived ? 'False' : 'True',
			$item->isFavorite ? 'True' : 'False',
			$item->createdAt?->format('Y-m-d H:i:sP') ?? '',
		];
	}
}
