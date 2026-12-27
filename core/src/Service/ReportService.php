<?php

declare(strict_types=1);

namespace Merlin\Core\Service;

use Merlin\Core\Port\AppSettings;
use Merlin\Core\Port\ReportStore;
use Merlin\Core\Port\UrlGenerator;

/**
 * Meldungen fehlerhaft dargestellter Artikel. Ein Admin legt für die Instanz
 * fest, ob sie an die Merlin-Entwickler gehen (Voreinstellung) oder selbst
 * bearbeitet werden. Nur die Instanz unter ReportInbox::HOST kann, wenn sie selbst
 * bearbeitet, Meldungen anderer Instanzen annehmen (Briefkasten). Meldungen sind anonym: gespeichert und
 * weitergegeben werden nur Adresse und Kommentar, dazu eine zufällige
 * Kennung der Instanz, nach der der Briefkasten löschen und sperren kann.
 * Weitergeleitet wird über eine Warteschlange (unsent), höchstens PER_HOUR
 * je Stunde.
 */
class ReportService {
	public const TARGET_MERLIN = 'merlin';
	public const TARGET_DEVELOPERS = 'developers';

	private const TARGET_KEY = 'report_target';
	private const INBOX_KEY = 'report_inbox';
	private const READ_TOKEN_KEY = 'report_read_token';

	public const MAX_URL = 2048;
	private const MAX_COMMENT = 5000;
	/** Mehr offene Meldungen nimmt der Briefkasten nicht an. */
	private const MAX_OPEN = 1000;
	/** So viele Meldungen je Stunde sendet eine Instanz und nimmt der Briefkasten von ihr an. */
	public const PER_HOUR = 10;
	/** So viele sendet höchstens die Anfrage eines Nutzers selbst, der Rest wartet auf den Job. */
	private const PER_REQUEST = 3;
	/** Größte Anfrage, die der Briefkasten annimmt. */
	public const MAX_REQUEST_BYTES = 30 * 1024 * 1024;

	private const ID_KEY = 'report_instance_id';
	private const SENT_KEY = 'report_sent_times';
	private const BLOCKED_KEY = 'report_blocked';

	public function __construct(
		private ReportStore $store,
		private AppSettings $settings,
		private ReportInbox $developers,
		private UrlGenerator $urls,
	) {
	}

	/**
	 * Meldung eines Nutzers dieser Instanz. Geht sie an die Entwickler, kommt
	 * sie in die Warteschlange, die gleich abgearbeitet wird.
	 */
	public function submit(string $url, string $comment): void {
		$url = self::cleanUrl($url);
		$comment = self::cleanComment($comment);
		$this->store->add($url, $comment, time(), $this->forwards());
		$this->flush(self::PER_REQUEST);
	}

	/**
	 * Sendet wartende Meldungen, älteste zuerst, bis die Stunde voll ist oder
	 * der Briefkasten nicht annimmt.
	 */
	public function flush(int $max = self::PER_HOUR): void {
		if (!$this->forwards()) {
			return;
		}
		$waiting = array_reverse(array_filter($this->store->find(null), static fn (array $report): bool => $report['unsent']));
		foreach (array_slice($waiting, 0, $max) as $report) {
			if (count($this->sentLastHour()) >= self::PER_HOUR) {
				return;
			}
			$code = $this->deliver($report);
			// 400: der Briefkasten nimmt genau diese Meldung nie an.
			if ($code !== 200 && $code !== 400) {
				return;
			}
		}
	}

	/**
	 * Meldung einer anderen Instanz. Hat dieselbe Instanz zu derselben Adresse
	 * schon eine offen, kommt nur ein neuer Kommentar dazu. Gesperrte
	 * Instanzen bekommen dieselbe Antwort, gespeichert wird nichts.
	 */
	public function receive(string $instance, string $url, string $comment): void {
		if (!$this->inbox()) {
			throw new ReportException('closed', 404);
		}
		$instance = self::cleanInstance($instance);
		if (in_array($instance, $this->blocked(), true)) {
			return;
		}
		$url = self::cleanUrl($url);
		$comment = self::cleanComment($comment);
		$open = $this->store->find(false);
		foreach ($open as $report) {
			if ($report['url'] !== $url || $report['instance'] !== $instance) {
				continue;
			}
			if ($comment !== '' && !str_contains($report['comment'], $comment)) {
				$merged = $report['comment'] === '' ? $comment : $report['comment'] . "\n---\n" . $comment;
				$this->store->update($report['id'], $url, self::cleanComment($merged), false);
			}
			return;
		}
		$recent = array_filter($this->store->find(null), static fn (array $report): bool => $report['instance'] === $instance && $report['createdAt'] > time() - 3600);
		if (count($recent) >= self::PER_HOUR) {
			throw new ReportException('limit', 429);
		}
		if (count($open) >= self::MAX_OPEN) {
			throw new ReportException('full', 429);
		}
		$this->store->add($url, $comment, time(), false, $instance);
	}

	/** Löscht alle Meldungen einer Instanz. */
	public function deleteInstance(string $instance): int {
		return $this->store->deleteByInstance(self::cleanInstance($instance));
	}

	public function setBlocked(string $instance, bool $blocked): array {
		$instance = self::cleanInstance($instance);
		$list = array_values(array_diff($this->blocked(), [$instance]));
		if ($blocked) {
			$list[] = $instance;
		}
		$this->settings->setString(self::BLOCKED_KEY, (string) json_encode($list));
		return $this->config();
	}

	/** Ob Meldungen an die Entwickler gehen (Hinweis im Melde-Dialog). */
	public function forwards(): bool {
		return $this->target() === self::TARGET_DEVELOPERS;
	}

	/** @param string $filter open|done|all */
	public function reports(string $filter): array {
		return [
			'reports' => $this->store->find(match ($filter) {
				'done' => true,
				'all' => null,
				default => false,
			}),
			'open' => $this->store->count(false),
			'done' => $this->store->count(true),
		];
	}

	/** null lässt das Feld, wie es ist. */
	public function update(int $id, ?string $url, ?string $comment, ?bool $done): array {
		$report = $this->require($id);
		$this->store->update(
			$id,
			$url === null ? $report['url'] : self::cleanUrl($url),
			$comment === null ? $report['comment'] : self::cleanComment($comment),
			$done ?? $report['done'],
		);
		return $this->require($id);
	}

	public function delete(int $id): void {
		$this->require($id);
		$this->store->delete($id);
	}

	/** Schickt eine wartende Meldung sofort an die Entwickler. */
	public function send(int $id): void {
		$report = $this->require($id);
		if (!$this->forwards()) {
			throw new ReportException('target');
		}
		if (count($this->sentLastHour()) >= self::PER_HOUR) {
			throw new ReportException('limit', 429);
		}
		if ($this->deliver($report) !== 200) {
			throw new ReportException('unreachable', 502);
		}
	}

	/** Einstellungen für die Verwaltung; das Lese-Token selbst geht nicht zurück. */
	public function config(): array {
		return [
			'target' => $this->target(),
			'inbox' => $this->inbox(),
			'inboxAllowed' => $this->isInboxHost(),
			'blocked' => $this->blocked(),
			'hasReadToken' => $this->settings->getString(self::READ_TOKEN_KEY, '') !== '',
		];
	}

	/** Den Briefkasten gibt es nur unter seiner Domain und wenn die Instanz selbst bearbeitet. */
	public function saveConfig(string $target, bool $inbox): array {
		if ($target !== self::TARGET_MERLIN && $target !== self::TARGET_DEVELOPERS) {
			throw new ReportException('target');
		}
		$this->settings->setString(self::TARGET_KEY, $target);
		$this->settings->setString(self::INBOX_KEY, $inbox && $target === self::TARGET_MERLIN && $this->isInboxHost() ? '1' : '0');
		return $this->config();
	}

	/** Neues Lese-Token; nur dieser Aufruf kennt es im Klartext. */
	public function createReadToken(): string {
		$token = 'mrr_' . bin2hex(random_bytes(24));
		$this->settings->setString(self::READ_TOKEN_KEY, hash('sha256', $token));
		return $token;
	}

	public function deleteReadToken(): void {
		$this->settings->setString(self::READ_TOKEN_KEY, '');
	}

	public function isReadToken(string $token): bool {
		$hash = (string) $this->settings->getString(self::READ_TOKEN_KEY, '');
		return $hash !== '' && $token !== '' && hash_equals($hash, hash('sha256', $token));
	}

	private function target(): string {
		return $this->settings->getString(self::TARGET_KEY) === self::TARGET_MERLIN
			? self::TARGET_MERLIN
			: self::TARGET_DEVELOPERS;
	}

	private function inbox(): bool {
		return $this->isInboxHost() && !$this->forwards() && $this->settings->getString(self::INBOX_KEY) === '1';
	}

	/** Die Domain aus der Serverkonfiguration (standalone base_url, in Nextcloud trusted_domains). */
	private function isInboxHost(): bool {
		return strtolower((string) parse_url($this->urls->origin(), PHP_URL_HOST)) === ReportInbox::HOST;
	}

	/** Sendet eine Meldung der Warteschlange und entfernt sie, wenn sie erledigt ist. */
	private function deliver(array $report): int {
		$code = $this->developers->send($this->instanceId(), $report['url'], $report['comment']);
		if ($code === 200) {
			$this->settings->setString(self::SENT_KEY, (string) json_encode([...$this->sentLastHour(), time()]));
		}
		if ($code === 200 || $code === 400) {
			$this->store->delete($report['id']);
		}
		return $code;
	}

	/** @return list<int> Zeitpunkte der in der letzten Stunde gesendeten Meldungen */
	private function sentLastHour(): array {
		$times = json_decode((string) $this->settings->getString(self::SENT_KEY, '[]'), true);
		return array_values(array_filter(is_array($times) ? $times : [], static fn ($t): bool => is_int($t) && $t > time() - 3600));
	}

	/** Zufällige Kennung dieser Instanz (UUID v4), beim ersten Senden erzeugt. */
	private function instanceId(): string {
		$id = (string) $this->settings->getString(self::ID_KEY, '');
		if ($id === '') {
			$bytes = random_bytes(16);
			$bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
			$bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
			$id = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
			$this->settings->setString(self::ID_KEY, $id);
		}
		return $id;
	}

	/** @return list<string> */
	private function blocked(): array {
		$list = json_decode((string) $this->settings->getString(self::BLOCKED_KEY, '[]'), true);
		return is_array($list) ? array_values(array_filter($list, 'is_string')) : [];
	}

	private static function cleanInstance(string $instance): string {
		$instance = strtolower(trim($instance));
		if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D', $instance) !== 1) {
			throw new ReportException('instance');
		}
		return $instance;
	}

	private function require(int $id): array {
		return $this->store->get($id) ?? throw new ReportException('missing', 404);
	}

	private static function cleanUrl(string $url): string {
		$url = trim($url);
		if (strlen($url) > self::MAX_URL || preg_match('~^https?://[^\s<>]+$~iu', $url) !== 1) {
			throw new ReportException('url');
		}
		return $url;
	}

	private static function cleanComment(string $comment): string {
		return mb_substr(trim(mb_scrub($comment)), 0, self::MAX_COMMENT);
	}
}
