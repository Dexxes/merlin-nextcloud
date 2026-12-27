<?php

declare(strict_types=1);

namespace Merlin\Core\Port;

/**
 * Ablage der Meldungen (Tabelle merlin_reports), instanzweit und ohne Melder.
 * Eine Meldung: {id: int, url: string, comment: string, createdAt: int,
 * done: bool, unsent: bool}; createdAt als Unix-Sekunden.
 */
interface ReportStore {
	public function add(string $url, string $comment, int $createdAt, bool $unsent): int;

	/**
	 * @param ?bool $done null = alle
	 * @return list<array{id: int, url: string, comment: string, createdAt: int, done: bool, unsent: bool}> neueste zuerst
	 */
	public function find(?bool $done): array;

	/** @return array{id: int, url: string, comment: string, createdAt: int, done: bool, unsent: bool}|null */
	public function get(int $id): ?array;

	public function update(int $id, string $url, string $comment, bool $done): void;

	public function delete(int $id): void;

	public function count(bool $done): int;
}
