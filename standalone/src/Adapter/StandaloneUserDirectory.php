<?php

declare(strict_types=1);

namespace Merlin\Standalone\Adapter;

use Merlin\Core\Port\Connection;
use Merlin\Core\Port\UserDirectory;

/**
 * UserDirectory-Port über die Tabelle users (in Nextcloud: IUserManager).
 * Die Nutzer-ID des Kerns ist users.id als String; angezeigt wird der
 * Benutzername.
 */
final class StandaloneUserDirectory implements UserDirectory {
	/** @var array<string, string> */
	private array $cache = [];

	public function __construct(private Connection $db) {
	}

	public function displayName(string $userId): string {
		if (!ctype_digit($userId)) {
			return '';
		}
		return $this->cache[$userId] ??= (string) ($this->db->fetchValue(
			'SELECT username FROM *PREFIX*users WHERE id = :id',
			['id' => (int) $userId],
		) ?? '');
	}

	public function isAdmin(string $userId): bool {
		return ctype_digit($userId) && $this->db->fetchValue(
			'SELECT role FROM *PREFIX*users WHERE id = :id',
			['id' => (int) $userId],
		) === 'admin';
	}

	/** Erst der Benutzername, dann die E-Mail-Adresse; nur aktive Konten. */
	public function findByLogin(string $identifier): ?string {
		foreach (['username', 'email'] as $column) {
			$rows = $this->db->fetchAll(
				"SELECT id FROM *PREFIX*users WHERE LOWER({$column}) = LOWER(:value) AND is_active = 1",
				['value' => $identifier],
			);
			if (count($rows) === 1) {
				return (string) $rows[0]['id'];
			}
		}
		return null;
	}

	public function canShare(string $ownerId, string $recipientId): bool {
		return $this->isActive($ownerId) && $this->isActive($recipientId);
	}

	private function isActive(string $userId): bool {
		return ctype_digit($userId) && (int) $this->db->fetchValue(
			'SELECT is_active FROM *PREFIX*users WHERE id = :id',
			['id' => (int) $userId],
		) === 1;
	}
}
