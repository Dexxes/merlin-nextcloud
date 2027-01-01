<?php

declare(strict_types=1);

namespace Merlin\Core\Port;

/**
 * Lesestatistik: Ereignisprotokoll (merlin_events) und eigene Orte
 * (merlin_places). Ereignisse überleben das Löschen ihres Artikels.
 * Zeitpunkte sind Unix-Sekunden.
 */
interface StatsStore {
	/**
	 * @param array<string, mixed> $event Felder wie events() sie liefert, ohne id
	 * @return bool false, wenn es ein Ereignis mit demselben clientKey schon gibt
	 */
	public function insertEvent(string $userId, array $event): bool;

	/**
	 * Alle Ereignisse eines Nutzers, älteste zuerst. Felder: articleId, type,
	 * occurredAt, tzOffset, client, domain, mediaType, wordsMin, paywalled,
	 * duration, progress, lat, lon, accuracy.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function events(string $userId): array;

	/**
	 * Vorhandene Artikel ohne Inhalt, je Zeile: id, url, createdAt, archivedAt,
	 * isArchived, isRead, isFavorite, readingTime, publishedAt, category,
	 * fileMime, author, isPaywalled, scrollProgress.
	 *
	 * @param list<int>|null $ids null = alle
	 * @return list<array<string, mixed>>
	 */
	public function articles(string $userId, ?array $ids = null): array;

	/** @return array<int, list<string>> Artikel-ID => Ereignistypen */
	public function eventTypes(string $userId, ?array $articleIds = null): array;

	/** Merkt sich Angaben eines Artikels an allen seinen Ereignissen. */
	public function snapshot(string $userId, int $articleId, string $domain, string $mediaType, int $wordsMin, bool $paywalled): void;

	/** Ergänzt den Ort beim jüngsten Ereignis dieses Typs, das noch keinen hat. */
	public function setLocation(string $userId, int $articleId, string $type, float $lat, float $lon, ?int $accuracy): void;

	/** @return array<int, list<string>> Artikel-ID => Namen der Schlagworte */
	public function tagNames(string $userId): array;

	/** @return array<int, array{highlights: int, comments: int}> */
	public function annotationCounts(string $userId): array;

	public function deleteEvents(string $userId): void;

	public function clearLocations(string $userId): void;

	/** @return list<array{id: int, name: string, lat: float, lon: float, radius: int}> */
	public function places(string $userId): array;

	/** @return int ID des neuen Orts */
	public function addPlace(string $userId, string $name, float $lat, float $lon, int $radius): int;

	/** @return bool false, wenn es den Ort nicht gibt */
	public function updatePlace(string $userId, int $id, string $name, float $lat, float $lon, int $radius): bool;

	public function deletePlace(string $userId, int $id): void;

	public function deletePlaces(string $userId): void;
}
