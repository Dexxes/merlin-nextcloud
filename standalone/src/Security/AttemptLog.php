<?php

declare(strict_types=1);

namespace Merlin\Standalone\Security;

use Merlin\Core\Port\Connection;

/**
 * Zeitstempel von Versuchen je Aktion und IP (Tabelle security_attempts),
 * Grundlage für SqlThrottler und RateLimitMiddleware. IPv6-Adressen zählen
 * je /64: so viel bekommt schon ein einzelner Anschluss. Alte Einträge räumt
 * record() gelegentlich selbst weg.
 */
final class AttemptLog {
	/** Älter wird nichts gebraucht (Throttler: 12 Stunden wie Nextcloud). */
	public const KEEP_SECONDS = 43200;
	/** So lange bleiben Einträge liegen (längstes Rate-Limit: ein Tag). */
	public const PURGE_SECONDS = 86400;

	public function __construct(private Connection $db) {
	}

	/** @return int ID des Eintrags, für remove() und die *Before-Abfragen */
	public function record(string $action, string $address): int {
		$now = time();
		$id = $this->db->insert('security_attempts', ['action' => $action, 'address' => self::key($address), 'created_at' => $now]);
		if (random_int(1, 50) === 1) {
			$this->db->execute('DELETE FROM security_attempts WHERE created_at < :cutoff', ['cutoff' => $now - self::PURGE_SECONDS]);
		}
		return $id;
	}

	public function remove(int $id): void {
		$this->db->execute('DELETE FROM security_attempts WHERE id = :id', ['id' => $id]);
	}

	/**
	 * Anzahl und letzter Zeitpunkt der Versuche vor dem Eintrag $id. Wer erst
	 * record() aufruft und dann hier zählt, sieht auch gleichzeitige Anfragen:
	 * jede bekommt ihren eigenen Platz in der Reihe.
	 *
	 * @return array{0: int, 1: ?int}
	 */
	public function before(int $id, string $action, string $address, int $withinSeconds): array {
		$row = $this->db->fetchRow(
			'SELECT COUNT(*) AS n, MAX(created_at) AS latest FROM security_attempts WHERE action = :action AND address = :address AND created_at >= :since AND id < :id',
			['action' => $action, 'address' => self::key($address), 'since' => time() - $withinSeconds, 'id' => $id],
		);
		$latest = $row['latest'] ?? null;
		return [(int) ($row['n'] ?? 0), $latest === null ? null : (int) $latest];
	}

	public function count(string $action, string $address, int $withinSeconds): int {
		return (int) $this->db->fetchValue(
			'SELECT COUNT(*) FROM security_attempts WHERE action = :action AND address = :address AND created_at >= :since',
			['action' => $action, 'address' => self::key($address), 'since' => time() - $withinSeconds],
		);
	}

	/** IPv6 auf das /64-Netz gekürzt, alles andere unverändert. */
	public static function key(string $address): string {
		$packed = @inet_pton($address);
		if ($packed === false || strlen($packed) !== 16) {
			return $address;
		}
		// IPv4 in IPv6-Schreibweise (::ffff:a.b.c.d) zählt als die IPv4.
		if (str_starts_with($packed, str_repeat("\0", 10) . "\xff\xff")) {
			return (string) inet_ntop(substr($packed, 12));
		}
		return inet_ntop(substr($packed, 0, 8) . str_repeat("\0", 8)) . '/64';
	}
}
