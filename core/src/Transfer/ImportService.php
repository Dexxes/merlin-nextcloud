<?php

declare(strict_types=1);

namespace Merlin\Core\Transfer;

use Merlin\Core\Domain\Article;
use Merlin\Core\Domain\Comment;
use Merlin\Core\Domain\Highlight;
use Merlin\Core\Domain\Tag;
use Merlin\Core\Extraction\ContentExtractorService;
use Merlin\Core\Port\ArticleStore;
use Merlin\Core\Port\DuplicateEntryException;
use Merlin\Core\Port\HighlightStore;
use Merlin\Core\Port\TagStore;
use Merlin\Core\Service\CommentRules;
use Merlin\Core\Service\CommentService;
use Psr\Log\LoggerInterface;

/**
 * Import unabhängig vom Dienst: hochgeladene Datei analysieren, dann
 * paketweise anlegen (Dubletten, Bereinigen, Schlagworte, Markierungen).
 */
final class ImportService {
	/** Höchstens so viele Artikel und Sekunden je Aufruf von run(). */
	private const BATCH_ITEMS = 25;
	private const BATCH_SECONDS = 5.0;
	private const TAG_NAME_MAX = 100;

	public function __construct(
		private FormatRegistry $formats,
		private ImportUploads $uploads,
		private ArticleStore $articles,
		private TagStore $tags,
		private HighlightStore $highlights,
		private CommentService $comments,
		private ContentExtractorService $extractor,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * Liest die ganze Datei einmal und merkt sich die Artikel.
	 *
	 * @return array{format: string, total: int, archived: int, favorites: int, tags: int, highlights: int, withoutContent: int}
	 */
	public function analyze(string $userId, string $uploadId): array {
		$path = $this->uploads->uploadPath($userId, $uploadId);
		$format = $this->formats->detect($path);
		if ($format === null) {
			throw new TransferException('import_unknown_format');
		}
		$summary = ['format' => $format->id(), 'total' => 0, 'archived' => 0, 'favorites' => 0, 'tags' => 0, 'highlights' => 0, 'withoutContent' => 0];
		$tags = [];
		$itemsPath = $this->uploads->itemsPath($userId, $uploadId);
		$items = fopen($itemsPath, 'wb');
		if ($items === false) {
			throw new TransferException('import_storage_failed', 500);
		}
		try {
			foreach ($format->read($path) as $item) {
				fwrite($items, json_encode($item->toArray(), JSON_INVALID_UTF8_SUBSTITUTE) . "\n");
				$summary['total']++;
				$summary['archived'] += (int) $item->isArchived;
				$summary['favorites'] += (int) $item->isFavorite;
				$summary['highlights'] += count($item->highlights);
				$summary['withoutContent'] += (int) ($item->content === null);
				foreach ($item->tags as $tag) {
					$tags[mb_strtolower(trim($tag))] = true;
				}
			}
		} catch (\Throwable $e) {
			fclose($items);
			@unlink($itemsPath);
			throw $e;
		}
		fclose($items);
		unset($tags['']);
		$summary['tags'] = count($tags);
		return $summary;
	}

	/**
	 * Legt das nächste Paket an. $offset ist 0 oder das nextOffset der
	 * vorigen Antwort.
	 *
	 * @return array{imported: int, skipped: int, failed: int, highlightsMissed: int, fetch: list<int>, nextOffset: int, done: bool}
	 */
	public function run(string $userId, string $uploadId, int $offset): array {
		$path = $this->uploads->itemsPath($userId, $uploadId);
		if (!is_file($path)) {
			throw new TransferException('import_not_found', 404);
		}
		$handle = fopen($path, 'rb');
		fseek($handle, max(0, $offset));
		$result = ['imported' => 0, 'skipped' => 0, 'failed' => 0, 'highlightsMissed' => 0, 'fetch' => [], 'nextOffset' => 0, 'done' => false];
		$tagIds = [];
		foreach ($this->tags->findAll($userId) as $tag) {
			$tagIds[mb_strtolower($tag->getName())] = (int) $tag->getId();
		}
		$started = microtime(true);
		for ($count = 0; $count < self::BATCH_ITEMS && microtime(true) - $started < self::BATCH_SECONDS; $count++) {
			$position = ftell($handle);
			$line = fgets($handle);
			if ($line === false) {
				$result['done'] = true;
				break;
			}
			$data = json_decode($line, true);
			try {
				$this->importItem($userId, TransferItem::fromArray(is_array($data) ? $data : []), $position, $tagIds, $result);
			} catch (\Throwable $e) {
				$this->logger->warning('Merlin: import of one entry failed', ['exception' => $e]);
				$result['failed']++;
			}
		}
		$result['nextOffset'] = (int) ftell($handle);
		$result['done'] = $result['done'] || $result['nextOffset'] >= filesize($path);
		fclose($handle);
		if ($result['done']) {
			$this->uploads->delete($userId);
		}
		return $result;
	}

	/**
	 * @param int $position Lage in der Datei: hält ohne Datum die Reihenfolge
	 * @param array<string, int> $tagIds Name (klein) => ID, wird ergänzt
	 * @param array<string, mixed> $result
	 */
	private function importItem(string $userId, TransferItem $item, int $position, array &$tagIds, array &$result): void {
		$url = $item->url;
		// Nur Webadressen: die URL wird als Link angezeigt und abgerufen.
		if (preg_match('#^https?://[^\s/]+#i', $url) !== 1) {
			$result['failed']++;
			return;
		}
		$existing = $this->articles->findByUrl($userId, $url);
		if ($existing !== null) {
			$result['skipped']++;
			// Abgebrochener Import: Texte, die noch fehlen, nachholen.
			if ($item->content === null && $existing->getContent() === '' && !$existing->getIsProcessing()) {
				$result['fetch'][] = (int) $existing->getId();
			}
			return;
		}

		$content = $item->content === null ? '' : $this->extractor->sanitizeImportedHtml($item->content);
		$text = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $content)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
		$host = (string) (parse_url($url, PHP_URL_HOST) ?: '');
		$utc = new \DateTimeZone('UTC');
		$createdAt = $item->createdAt !== null
			? \DateTime::createFromImmutable($item->createdAt->setTimezone($utc))
			// Ohne Datum: jetzt, frühere Zeilen der Datei etwas neuer.
			: new \DateTime('@' . (time() - $position % 86400));

		$article = new Article();
		$article->setUserId($userId);
		$article->setUrl($url);
		$article->setTitle($item->title !== '' ? $item->title : ($host ?: $url));
		$article->setContent($content);
		$article->setExcerpt(mb_substr($item->excerpt ?? ($text !== '' ? $text : $item->note), 0, 300));
		$article->setAuthor($item->author ?? '');
		$article->setSiteName($host);
		$article->setImageUrl(preg_match('#^https?://#i', (string) $item->imageUrl) === 1 ? $item->imageUrl : '');
		$article->setReadingTime($text === '' ? 0 : max(1, (int) ceil(count(preg_split('/\s+/u', $text)) / 200)));
		if ($item->publishedAt !== null) {
			$article->setPublishedAt(\DateTime::createFromImmutable($item->publishedAt->setTimezone($utc)));
		}
		$article->setIsRead(0);
		$article->setIsFavorite($item->isFavorite ? clone $createdAt : null);
		// archived_at = jetzt: die Löschfrist zählt ab dem Import.
		$article->applyArchived($item->isArchived);
		$article->setIsProcessing(0);
		$article->setCreatedAt($createdAt);
		$article->setUpdatedAt(new \DateTime());
		$article = $this->articles->insert($article);
		$id = (int) $article->getId();
		$result['imported']++;

		$this->addTags($userId, $id, $item->tags, $tagIds);
		// Als Kommentar zum Artikel: der Auszug wird beim Abrufen ersetzt.
		$this->addNote($userId, $id, $item->note, null);
		if ($content === '') {
			$result['fetch'][] = $id;
			$result['highlightsMissed'] += count($item->highlights);
		} elseif ($item->highlights !== []) {
			$result['highlightsMissed'] += $this->addHighlights($userId, $id, $content, $item->highlights);
		}
	}

	/**
	 * @param list<string> $names
	 * @param array<string, int> $tagIds
	 */
	private function addTags(string $userId, int $articleId, array $names, array &$tagIds): void {
		$added = [];
		foreach ($names as $name) {
			$name = trim(mb_substr(trim((string) $name), 0, self::TAG_NAME_MAX));
			$key = mb_strtolower($name);
			if ($name === '' || isset($added[$key])) {
				continue;
			}
			$added[$key] = true;
			try {
				if (!isset($tagIds[$key])) {
					$tag = new Tag();
					$tag->setUserId($userId);
					$tag->setName($name);
					$tag->setCreatedAt(new \DateTime());
					$tagIds[$key] = (int) $this->tags->insert($tag)->getId();
				}
				$this->tags->addToArticle($articleId, $tagIds[$key]);
			} catch (DuplicateEntryException $e) {
				$this->logger->info('Merlin: tag not added on import', ['exception' => $e]);
			}
		}
	}

	/**
	 * @param list<array{quote: string, note: string}> $highlights
	 * @return int Anzahl nicht übernommener Markierungen
	 */
	private function addHighlights(string $userId, int $articleId, string $content, array $highlights): int {
		$locator = new QuoteLocator($content);
		$missed = 0;
		foreach ($highlights as $entry) {
			$quote = (string) ($entry['quote'] ?? '');
			$anchor = $locator->locate($quote);
			$text = CommentRules::normalizeHighlightText($quote);
			if ($anchor === null || CommentRules::validateHighlight($text, $anchor['startXpath'], $anchor['startOffset'],
				$anchor['endXpath'], $anchor['endOffset'], CommentRules::OWNER_HIGHLIGHT_TEXT_MAX) !== null) {
				$missed++;
				continue;
			}
			$highlight = new Highlight();
			$highlight->setUserId($userId);
			$highlight->setArticleId($articleId);
			$highlight->setHighlightedText($text);
			$highlight->setStartXpath($anchor['startXpath']);
			$highlight->setStartOffset($anchor['startOffset']);
			$highlight->setEndXpath($anchor['endXpath']);
			$highlight->setEndOffset($anchor['endOffset']);
			$highlight->setColor('yellow');
			$highlight->setCreatedAt(new \DateTime());
			$highlight = $this->highlights->insert($highlight);

			$this->addNote($userId, $articleId, (string) ($entry['note'] ?? ''), $highlight->getId());
		}
		return $missed;
	}

	private function addNote(string $userId, int $articleId, string $note, ?int $highlightId): void {
		$note = mb_substr(trim($note), 0, CommentRules::BODY_MAX);
		if ($note === '') {
			return;
		}
		try {
			$this->comments->createComment($articleId, $userId, Comment::AUTHOR_OWNER,
				$this->comments->ownerDisplayName($userId), $note, $highlightId, null);
		} catch (\Throwable $e) {
			$this->logger->warning('Merlin: note not added on import', ['exception' => $e]);
		}
	}
}
