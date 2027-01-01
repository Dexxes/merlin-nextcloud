<?php

declare(strict_types=1);

namespace Merlin\Core\Transfer;

use Merlin\Core\Domain\Article;
use Merlin\Core\Port\ArticleStore;
use Merlin\Core\Port\TagStore;

/** Alle Webartikel eines Nutzers im gemeinsamen Format, seitenweise gelesen. */
final class TransferExportService {
	private const PAGE = 100;

	public function __construct(
		private ArticleStore $articles,
		private TagStore $tags,
	) {
	}

	/** @return \Generator<int, TransferItem> */
	public function items(string $userId): \Generator {
		for ($offset = 0; ; $offset += self::PAGE) {
			// Ohne Datei-Einträge („Merlin Dateien“): die haben keine Webadresse.
			$page = $this->articles->findAll($userId, ['has_file' => false], self::PAGE, $offset);
			$tags = $this->tags->findByArticleIds(array_map(static fn (Article $a) => (int) $a->getId(), $page));
			foreach ($page as $article) {
				$createdAt = $article->getCreatedAt();
				yield new TransferItem(
					url: $article->getUrl(),
					title: $article->getTitle(),
					content: $article->getContent(),
					excerpt: $article->getExcerpt(),
					createdAt: $createdAt === null ? null : \DateTimeImmutable::createFromInterface($createdAt),
					isArchived: (bool) $article->getIsArchived(),
					isFavorite: $article->getIsFavorite() !== null,
					tags: array_values(array_map(static fn ($t) => $t->getName(), $tags[(int) $article->getId()] ?? [])),
					imageUrl: $article->getImageUrl() ?: null,
					author: $article->getAuthor() ?: null,
				);
			}
			if (count($page) < self::PAGE) {
				return;
			}
		}
	}
}
