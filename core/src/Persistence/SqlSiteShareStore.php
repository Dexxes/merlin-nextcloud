<?php

declare(strict_types=1);

namespace Merlin\Core\Persistence;

use Merlin\Core\Port\Connection;
use Merlin\Core\Port\SiteShareStore;

/** SiteShareStore-Port in SQL (Tabelle merlin_site_shares). */
final class SqlSiteShareStore implements SiteShareStore {
	private const TABLE = 'merlin_site_shares';

	public function __construct(private Connection $db) {
	}

	public function add(string $ownerId, string $domain, string $recipientId): int {
		return $this->db->insert(self::TABLE, [
			'owner_user_id' => $ownerId,
			'domain' => $domain,
			'recipient_user_id' => $recipientId,
			'created_at' => SqlValue::dateTime(new \DateTimeImmutable()),
		]);
	}

	public function findById(int $id): ?array {
		$row = $this->db->fetchRow('SELECT * FROM *PREFIX*merlin_site_shares WHERE id = :id', ['id' => $id]);
		return $row === null ? null : self::toShare($row);
	}

	public function findByOwner(string $ownerId): array {
		return array_map(self::toShare(...), $this->db->fetchAll(
			'SELECT * FROM *PREFIX*merlin_site_shares WHERE owner_user_id = :owner ORDER BY domain ASC, id ASC',
			['owner' => $ownerId],
		));
	}

	public function findByRecipient(string $recipientId): array {
		return array_map(self::toShare(...), $this->db->fetchAll(
			'SELECT * FROM *PREFIX*merlin_site_shares WHERE recipient_user_id = :recipient ORDER BY domain ASC, id ASC',
			['recipient' => $recipientId],
		));
	}

	public function delete(int $id): void {
		$this->db->execute('DELETE FROM *PREFIX*merlin_site_shares WHERE id = :id', ['id' => $id]);
	}

	public function deleteByOwnerAndDomain(string $ownerId, string $domain): void {
		$this->db->execute(
			'DELETE FROM *PREFIX*merlin_site_shares WHERE owner_user_id = :owner AND domain = :domain',
			['owner' => $ownerId, 'domain' => $domain],
		);
	}

	public function deleteAllForUser(string $userId): void {
		$this->db->execute(
			'DELETE FROM *PREFIX*merlin_site_shares WHERE owner_user_id = :owner OR recipient_user_id = :recipient',
			['owner' => $userId, 'recipient' => $userId],
		);
	}

	/** @param array<string, mixed> $row */
	private static function toShare(array $row): array {
		return [
			'id' => (int) $row['id'],
			'ownerId' => (string) $row['owner_user_id'],
			'domain' => (string) $row['domain'],
			'recipientId' => (string) $row['recipient_user_id'],
		];
	}
}
