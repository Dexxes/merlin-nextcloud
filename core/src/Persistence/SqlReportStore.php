<?php

declare(strict_types=1);

namespace Merlin\Core\Persistence;

use Merlin\Core\Port\Connection;
use Merlin\Core\Port\ReportStore;

/** ReportStore-Port in SQL (Tabelle merlin_reports), für beide Varianten. */
final class SqlReportStore implements ReportStore {
	private const COLUMNS = 'SELECT id, url, note, created_at, done, unsent, instance FROM *PREFIX*merlin_reports';

	public function __construct(private Connection $db) {
	}

	public function add(string $url, string $comment, int $createdAt, bool $unsent, string $instance = ''): int {
		return $this->db->insert('merlin_reports', [
			'url' => $url,
			'note' => $comment,
			'created_at' => $createdAt,
			'done' => 0,
			'unsent' => $unsent ? 1 : 0,
			'instance' => $instance,
		]);
	}

	public function find(?bool $done): array {
		$sql = self::COLUMNS;
		$params = [];
		if ($done !== null) {
			$sql .= ' WHERE done = :done';
			$params['done'] = $done ? 1 : 0;
		}
		return array_map(self::row(...), $this->db->fetchAll($sql . ' ORDER BY id DESC', $params));
	}

	public function get(int $id): ?array {
		$row = $this->db->fetchRow(self::COLUMNS . ' WHERE id = :id', ['id' => $id]);
		return $row === null ? null : self::row($row);
	}

	public function update(int $id, string $url, string $comment, bool $done): void {
		$this->db->execute(
			'UPDATE *PREFIX*merlin_reports SET url = :url, note = :note, done = :done WHERE id = :id',
			['id' => $id, 'url' => $url, 'note' => $comment, 'done' => $done ? 1 : 0],
		);
	}

	public function delete(int $id): void {
		$this->db->execute('DELETE FROM *PREFIX*merlin_reports WHERE id = :id', ['id' => $id]);
	}

	public function deleteByInstance(string $instance): int {
		return $this->db->execute('DELETE FROM *PREFIX*merlin_reports WHERE instance = :instance', ['instance' => $instance]);
	}

	public function count(bool $done): int {
		return (int) $this->db->fetchValue(
			'SELECT COUNT(*) FROM *PREFIX*merlin_reports WHERE done = :done',
			['done' => $done ? 1 : 0],
		);
	}

	/** @param array<string, mixed> $row */
	private static function row(array $row): array {
		return [
			'id' => (int) $row['id'],
			'url' => (string) $row['url'],
			'comment' => (string) ($row['note'] ?? ''),
			'createdAt' => (int) $row['created_at'],
			'done' => (int) $row['done'] === 1,
			'unsent' => (int) $row['unsent'] === 1,
			'instance' => (string) ($row['instance'] ?? ''),
		];
	}
}
