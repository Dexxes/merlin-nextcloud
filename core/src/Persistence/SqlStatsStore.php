<?php

declare(strict_types=1);

namespace Merlin\Core\Persistence;

use Merlin\Core\Port\Connection;
use Merlin\Core\Port\DuplicateEntryException;
use Merlin\Core\Port\StatsStore;

/** StatsStore-Port in SQL (merlin_events, merlin_places), für beide Varianten. */
final class SqlStatsStore implements StatsStore {
	/** Feld => Spalte in merlin_events. */
	private const COLUMNS = [
		'articleId' => 'article_id', 'type' => 'type', 'occurredAt' => 'occurred_at', 'tzOffset' => 'tz_offset',
		'client' => 'client', 'clientKey' => 'client_key', 'domain' => 'domain', 'mediaType' => 'media_type',
		'wordsMin' => 'words_min', 'paywalled' => 'paywalled', 'duration' => 'duration_s', 'progress' => 'progress',
		'lat' => 'lat', 'lon' => 'lon', 'accuracy' => 'accuracy',
	];

	private const ARTICLE_COLUMNS = 'id, url, created_at, archived_at, is_archived, is_read, is_favorite, reading_time,'
		. ' published_at, category, file_mime, author, is_paywalled, scroll_progress';

	public function __construct(private Connection $db) {
	}

	public function insertEvent(string $userId, array $event): bool {
		$values = ['user_id' => $userId];
		foreach (self::COLUMNS as $field => $column) {
			if (array_key_exists($field, $event)) {
				$values[$column] = $event[$field];
			}
		}
		$values = array_map(static fn (mixed $v) => is_float($v) ? (string) $v : $v, $values);
		$values['occurred_at'] = self::dateTime((int) $event['occurredAt']);
		try {
			$this->db->insert('merlin_events', $values);
		} catch (DuplicateEntryException) {
			return false;
		}
		return true;
	}

	public function events(string $userId): array {
		$rows = $this->db->fetchAll(
			'SELECT * FROM *PREFIX*merlin_events WHERE user_id = :user_id ORDER BY occurred_at ASC, id ASC',
			['user_id' => $userId],
		);
		return array_map(static fn (array $row) => [
			'articleId' => (int) $row['article_id'],
			'type' => (string) $row['type'],
			'occurredAt' => self::timestamp($row['occurred_at']) ?? 0,
			'tzOffset' => $row['tz_offset'] === null ? null : (int) $row['tz_offset'],
			'client' => $row['client'] === null ? null : (string) $row['client'],
			'domain' => (string) ($row['domain'] ?? ''),
			'mediaType' => (string) ($row['media_type'] ?? ''),
			'wordsMin' => (int) ($row['words_min'] ?? 0),
			'paywalled' => (bool) (int) ($row['paywalled'] ?? 0),
			'duration' => $row['duration_s'] === null ? null : (int) $row['duration_s'],
			'progress' => $row['progress'] === null ? null : (float) $row['progress'],
			'lat' => $row['lat'] === null ? null : (float) $row['lat'],
			'lon' => $row['lon'] === null ? null : (float) $row['lon'],
			'accuracy' => $row['accuracy'] === null ? null : (int) $row['accuracy'],
		], $rows);
	}

	public function articles(string $userId, ?array $ids = null): array {
		$sql = 'SELECT ' . self::ARTICLE_COLUMNS . ' FROM *PREFIX*merlin_articles WHERE user_id = :user_id';
		$rows = [];
		foreach ($ids === null ? [null] : array_chunk($ids, 500) as $chunk) {
			$params = ['user_id' => $userId];
			$where = '';
			if ($chunk !== null) {
				[$in, $inParams] = SqlValue::inList('id', $chunk);
				$where = ' AND id IN ' . $in;
				$params += $inParams;
			}
			$rows = array_merge($rows, $this->db->fetchAll($sql . $where, $params));
		}
		return array_map(static fn (array $row) => [
			'id' => (int) $row['id'],
			'url' => (string) $row['url'],
			'createdAt' => self::timestamp($row['created_at']),
			'archivedAt' => self::timestamp($row['archived_at']),
			'isArchived' => (bool) (int) $row['is_archived'],
			'isRead' => (bool) (int) $row['is_read'],
			'isFavorite' => $row['is_favorite'] !== null && $row['is_favorite'] !== '',
			'readingTime' => (int) ($row['reading_time'] ?? 0),
			'publishedAt' => self::timestamp($row['published_at']),
			'category' => (string) ($row['category'] ?? ''),
			'fileMime' => (string) ($row['file_mime'] ?? ''),
			'author' => (string) ($row['author'] ?? ''),
			'isPaywalled' => (bool) (int) $row['is_paywalled'],
			'scrollProgress' => (float) ($row['scroll_progress'] ?? 0),
		], $rows);
	}

	public function eventTypes(string $userId, ?array $articleIds = null): array {
		$sql = 'SELECT DISTINCT article_id, type FROM *PREFIX*merlin_events WHERE user_id = :user_id';
		$params = ['user_id' => $userId];
		if ($articleIds !== null) {
			[$in, $inParams] = SqlValue::inList('id', $articleIds);
			$sql .= ' AND article_id IN ' . $in;
			$params += $inParams;
		}
		$types = [];
		foreach ($this->db->fetchAll($sql, $params) as $row) {
			$types[(int) $row['article_id']][] = (string) $row['type'];
		}
		return $types;
	}

	public function snapshot(string $userId, int $articleId, string $domain, string $mediaType, int $wordsMin, bool $paywalled): void {
		$this->db->execute(
			'UPDATE *PREFIX*merlin_events SET domain = :domain, media_type = :media_type, words_min = :words_min,'
			. ' paywalled = :paywalled WHERE user_id = :user_id AND article_id = :article_id',
			['user_id' => $userId, 'article_id' => $articleId, 'domain' => $domain, 'media_type' => $mediaType,
				'words_min' => $wordsMin, 'paywalled' => $paywalled],
		);
	}

	public function setLocation(string $userId, int $articleId, string $type, float $lat, float $lon, ?int $accuracy): void {
		$id = $this->db->fetchValue(
			'SELECT MAX(id) FROM *PREFIX*merlin_events WHERE user_id = :user_id AND article_id = :article_id'
			. ' AND type = :type AND lat IS NULL',
			['user_id' => $userId, 'article_id' => $articleId, 'type' => $type],
		);
		if ($id === null || $id === false) {
			return;
		}
		$this->db->execute(
			'UPDATE *PREFIX*merlin_events SET lat = :lat, lon = :lon, accuracy = :accuracy WHERE id = :id',
			['id' => (int) $id, 'lat' => (string) $lat, 'lon' => (string) $lon, 'accuracy' => $accuracy],
		);
	}

	public function tagNames(string $userId): array {
		$rows = $this->db->fetchAll(
			'SELECT at.article_id, t.name FROM *PREFIX*merlin_article_tags at'
			. ' INNER JOIN *PREFIX*merlin_tags t ON t.id = at.tag_id WHERE t.user_id = :user_id',
			['user_id' => $userId],
		);
		$names = [];
		foreach ($rows as $row) {
			$names[(int) $row['article_id']][] = (string) $row['name'];
		}
		return $names;
	}

	public function annotationCounts(string $userId): array {
		$counts = [];
		$queries = [
			'highlights' => 'SELECT article_id, COUNT(*) AS n FROM *PREFIX*merlin_highlights'
				. " WHERE user_id = :user_id AND author_type = 'owner' GROUP BY article_id",
			'comments' => 'SELECT article_id, COUNT(*) AS n FROM *PREFIX*merlin_comments'
				. " WHERE user_id = :user_id AND author_type = 'owner' AND deleted_at IS NULL GROUP BY article_id",
		];
		foreach ($queries as $kind => $sql) {
			foreach ($this->db->fetchAll($sql, ['user_id' => $userId]) as $row) {
				$id = (int) $row['article_id'];
				$counts[$id] ??= ['highlights' => 0, 'comments' => 0];
				$counts[$id][$kind] = (int) $row['n'];
			}
		}
		return $counts;
	}

	public function deleteEvents(string $userId): void {
		$this->db->execute('DELETE FROM *PREFIX*merlin_events WHERE user_id = :user_id', ['user_id' => $userId]);
	}

	public function clearLocations(string $userId): void {
		$this->db->execute(
			'UPDATE *PREFIX*merlin_events SET lat = NULL, lon = NULL, accuracy = NULL WHERE user_id = :user_id',
			['user_id' => $userId],
		);
	}

	public function places(string $userId): array {
		$rows = $this->db->fetchAll(
			'SELECT id, name, lat, lon, radius_m FROM *PREFIX*merlin_places WHERE user_id = :user_id ORDER BY name ASC, id ASC',
			['user_id' => $userId],
		);
		return array_map(static fn (array $row) => [
			'id' => (int) $row['id'],
			'name' => (string) $row['name'],
			'lat' => (float) $row['lat'],
			'lon' => (float) $row['lon'],
			'radius' => (int) $row['radius_m'],
		], $rows);
	}

	public function addPlace(string $userId, string $name, float $lat, float $lon, int $radius): int {
		return $this->db->insert('merlin_places', [
			'user_id' => $userId, 'name' => $name, 'lat' => (string) $lat, 'lon' => (string) $lon, 'radius_m' => $radius,
		]);
	}

	public function updatePlace(string $userId, int $id, string $name, float $lat, float $lon, int $radius): bool {
		$params = ['user_id' => $userId, 'id' => $id];
		if ($this->db->fetchValue('SELECT id FROM *PREFIX*merlin_places WHERE id = :id AND user_id = :user_id', $params) === null) {
			return false;
		}
		$this->db->execute(
			'UPDATE *PREFIX*merlin_places SET name = :name, lat = :lat, lon = :lon, radius_m = :radius'
			. ' WHERE id = :id AND user_id = :user_id',
			$params + ['name' => $name, 'lat' => (string) $lat, 'lon' => (string) $lon, 'radius' => $radius],
		);
		return true;
	}

	public function deletePlace(string $userId, int $id): void {
		$this->db->execute('DELETE FROM *PREFIX*merlin_places WHERE id = :id AND user_id = :user_id',
			['user_id' => $userId, 'id' => $id]);
	}

	public function deletePlaces(string $userId): void {
		$this->db->execute('DELETE FROM *PREFIX*merlin_places WHERE user_id = :user_id', ['user_id' => $userId]);
	}

	private static function dateTime(int $timestamp): string {
		return (string) SqlValue::dateTime(new \DateTimeImmutable('@' . $timestamp));
	}

	private static function timestamp(mixed $value): ?int {
		return SqlValue::toDateTime($value)?->getTimestamp();
	}
}
