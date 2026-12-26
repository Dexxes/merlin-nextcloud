<?php

declare(strict_types=1);

namespace Merlin\Core\Persistence;

use Merlin\Core\Port\Connection;
use Merlin\Core\Port\DuplicateEntryException;
use Merlin\Core\Port\ReminderStore;

/** ReminderStore-Port in SQL (Tabelle merlin_reminders), für beide Varianten. */
final class SqlReminderStore implements ReminderStore {
	public function __construct(private Connection $db) {
	}

	public function findSince(string $userId, int $since): array {
		$rows = $this->db->fetchAll(
			'SELECT r.article_id, r.remind_at, r.updated_at, a.title, a.url FROM *PREFIX*merlin_reminders r'
			. ' INNER JOIN *PREFIX*merlin_articles a ON a.id = r.article_id AND a.user_id = r.user_id'
			. ' WHERE r.user_id = :user_id AND r.remind_at >= :since ORDER BY r.remind_at ASC, r.article_id ASC',
			['user_id' => $userId, 'since' => $since],
		);
		return array_map(static fn (array $row) => [
			'articleId' => (int) $row['article_id'],
			'title' => (string) $row['title'],
			'url' => (string) $row['url'],
			'remindAt' => (int) $row['remind_at'],
			'updatedAt' => (int) $row['updated_at'],
		], $rows);
	}

	public function put(string $userId, int $articleId, int $remindAt, int $now): void {
		$params = ['user_id' => $userId, 'article_id' => $articleId, 'remind_at' => $remindAt, 'updated_at' => $now];
		if ($this->update($params) > 0) {
			return;
		}
		try {
			$this->db->insert('merlin_reminders', $params);
		} catch (DuplicateEntryException) {
			// Zwischen UPDATE und INSERT angelegt, oder MySQL hat beim UPDATE
			// ohne Änderung 0 Zeilen gemeldet.
			$this->update($params);
		}
	}

	public function delete(string $userId, int $articleId, ?int $remindAt = null): void {
		$sql = 'DELETE FROM *PREFIX*merlin_reminders WHERE user_id = :user_id AND article_id = :article_id';
		$params = ['user_id' => $userId, 'article_id' => $articleId];
		if ($remindAt !== null) {
			$sql .= ' AND remind_at = :remind_at';
			$params['remind_at'] = $remindAt;
		}
		$this->db->execute($sql, $params);
	}

	public function deleteBefore(string $userId, int $before): void {
		$this->db->execute(
			'DELETE FROM *PREFIX*merlin_reminders WHERE user_id = :user_id AND remind_at < :before',
			['user_id' => $userId, 'before' => $before],
		);
	}

	/** @param array<string, mixed> $params */
	private function update(array $params): int {
		return $this->db->execute(
			'UPDATE *PREFIX*merlin_reminders SET remind_at = :remind_at, updated_at = :updated_at'
			. ' WHERE user_id = :user_id AND article_id = :article_id',
			$params,
		);
	}
}
