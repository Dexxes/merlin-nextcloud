<?php

declare(strict_types=1);

namespace Merlin\Core\Port;

/**
 * Ablage der Meldungen (Tabelle merlin_reports), instanzweit und ohne Melder; instance ist die Kennung der sendenden Instanz im Briefkasten, sonst leer.
 * Eine Meldung: {id: int, url: string, comment: string, createdAt: int,
 * done: bool, unsent: bool, instance: string}; createdAt als Unix-Sekunden.
 */
interface ReportStore {
	public function add(string $url, string $comment, int $createdAt, bool $unsent, string $instance = ''): int;

	public function deleteByInstance(string $instance): int;

	/**
	 * @param ?bool $done null = alle
	 * @return list<array{id: int, url: string, comment: string, createdAt: int, done: bool, unsent: bool, instance: string}> neueste zuerst
	 */
	public function find(?bool $done): array;

	/** @return array{id: int, url: string, comment: string, createdAt: int, done: bool, unsent: bool, instance: string}|null */
	public function get(int $id): ?array;

	public function update(int $id, string $url, string $comment, bool $done): void;

	public function delete(int $id): void;

	public function count(bool $done): int;
}
