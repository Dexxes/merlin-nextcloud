<?php

declare(strict_types=1);

namespace Merlin\Core\Transfer;

/**
 * Merlins gemeinsames Format für Import und Export: ein Artikel, unabhängig
 * vom Dienst. Die Formate (Format/) übersetzen nur zwischen ihrer Datei und
 * diesem Objekt; alles andere kennt keine Dienste.
 */
final class TransferItem {
	/**
	 * @param string|null $content HTML aus der Datei (ungeprüft!), null = muss abgerufen werden
	 * @param list<string> $tags
	 * @param list<array{quote: string, note: string}> $highlights
	 * @param string $note eigene Notiz zum Artikel
	 */
	public function __construct(
		public readonly string $url,
		public readonly string $title = '',
		public readonly ?string $content = null,
		public readonly ?string $excerpt = null,
		public readonly ?\DateTimeImmutable $createdAt = null,
		public readonly bool $isArchived = false,
		public readonly bool $isFavorite = false,
		public readonly array $tags = [],
		public readonly ?string $imageUrl = null,
		public readonly ?string $author = null,
		public readonly ?\DateTimeImmutable $publishedAt = null,
		public readonly array $highlights = [],
		public readonly string $note = '',
	) {
	}

	/** @return array<string, mixed> für die Zwischendatei (eine Zeile je Artikel) */
	public function toArray(): array {
		return [
			'url' => $this->url,
			'title' => $this->title,
			'content' => $this->content,
			'excerpt' => $this->excerpt,
			'createdAt' => $this->createdAt?->getTimestamp(),
			'isArchived' => $this->isArchived,
			'isFavorite' => $this->isFavorite,
			'tags' => $this->tags,
			'imageUrl' => $this->imageUrl,
			'author' => $this->author,
			'publishedAt' => $this->publishedAt?->getTimestamp(),
			'highlights' => $this->highlights,
			'note' => $this->note,
		];
	}

	/** @param array<string, mixed> $data wie toArray() */
	public static function fromArray(array $data): self {
		$time = static fn (mixed $ts): ?\DateTimeImmutable => is_int($ts) ? new \DateTimeImmutable('@' . $ts) : null;
		return new self(
			url: (string) ($data['url'] ?? ''),
			title: (string) ($data['title'] ?? ''),
			content: isset($data['content']) ? (string) $data['content'] : null,
			excerpt: isset($data['excerpt']) ? (string) $data['excerpt'] : null,
			createdAt: $time($data['createdAt'] ?? null),
			isArchived: !empty($data['isArchived']),
			isFavorite: !empty($data['isFavorite']),
			tags: (array) ($data['tags'] ?? []),
			imageUrl: isset($data['imageUrl']) ? (string) $data['imageUrl'] : null,
			author: isset($data['author']) ? (string) $data['author'] : null,
			publishedAt: $time($data['publishedAt'] ?? null),
			highlights: (array) ($data['highlights'] ?? []),
			note: (string) ($data['note'] ?? ''),
		);
	}
}
