<?php

declare(strict_types=1);

namespace Merlin\Core\Port;

/**
 * Ablage der Artikel-Erinnerungen (Tabelle merlin_reminders): höchstens eine je
 * Artikel, begrenzt auf den Besitzer ($userId). Zeitpunkte als Unix-Sekunden.
 */
interface ReminderStore {
	/**
	 * Alle Erinnerungen ab $since, die früheste zuerst, mit Titel und Adresse
	 * des Artikels.
	 *
	 * @return list<array{articleId: int, title: string, url: string, remindAt: int, updatedAt: int}>
	 */
	public function findSince(string $userId, int $since): array;

	/** Legt die Erinnerung des Artikels an oder ersetzt sie. */
	public function put(string $userId, int $articleId, int $remindAt, int $now): void;

	/** Mit $remindAt nur, wenn der Termin noch dieser ist. */
	public function delete(string $userId, int $articleId, ?int $remindAt = null): void;

	public function deleteBefore(string $userId, int $before): void;
}
