<?php

declare(strict_types=1);

namespace Merlin\Core\Port;

/**
 * Konten der Plattform (Nextcloud: IUserManager).
 */
interface UserDirectory {
	/** Anzeigename des Kontos, '' wenn es das Konto nicht gibt oder es keinen hat. */
	public function displayName(string $userId): string;

	/** Ob das Konto die Instanz verwaltet. */
	public function isAdmin(string $userId): bool;

	/**
	 * Aktives Konto zu genau diesem Anmeldenamen oder dieser E-Mail-Adresse,
	 * null ohne eindeutigen Treffer.
	 */
	public function findByLogin(string $identifier): ?string;

	/**
	 * Ob $ownerId etwas mit $recipientId teilen darf: beide Konten aktiv,
	 * Nextcloud zusätzlich nach den Teilen-Einstellungen des Admins.
	 */
	public function canShare(string $ownerId, string $recipientId): bool;
}
