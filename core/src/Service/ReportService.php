<?php

declare(strict_types=1);

namespace Merlin\Core\Service;

use Merlin\Core\Port\AppSettings;
use Merlin\Core\Port\ReportStore;

/**
 * Meldungen fehlerhaft dargestellter Artikel. Ein Admin legt für die Instanz
 * fest, ob sie an die Merlin-Entwickler gehen (Voreinstellung) oder selbst
 * bearbeitet werden. Wer selbst bearbeitet, kann zusätzlich Meldungen anderer
 * Instanzen annehmen (Briefkasten). Meldungen sind anonym: gespeichert und
 * weitergegeben werden nur Adresse und Kommentar.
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
	/** So viele liegengebliebene Meldungen gehen nach einer gelungenen mit. */
	private const RESEND = 3;

	public function __construct(
		private ReportStore $store,
		private AppSettings $settings,
		private ReportInbox $developers,
	) {
	}

	/**
	 * Meldung eines Nutzers dieser Instanz. Ist der Briefkasten der Entwickler
	 * nicht erreichbar, bleibt sie in Merlin liegen.
	 */
	public function submit(string $url, string $comment): void {
		$url = self::cleanUrl($url);
		$comment = self::cleanComment($comment);
		if (!$this->forwards()) {
			$this->store->add($url, $comment, time(), false);
			return;
		}
		if (!$this->developers->send($url, $comment)) {
			$this->store->add($url, $comment, time(), true);
			return;
		}
		$this->resend();
	}

	/**
	 * Meldung einer anderen Instanz. Ist zu derselben Adresse schon eine offen,
	 * kommt nur ein neuer Kommentar dazu.
	 */
	public function receive(string $url, string $comment): void {
		if (!$this->inbox()) {
			throw new ReportException('closed', 404);
		}
		$url = self::cleanUrl($url);
		$comment = self::cleanComment($comment);
		$open = $this->store->find(false);
		foreach ($open as $report) {
			if ($report['url'] !== $url) {
				continue;
			}
			if ($comment !== '' && !str_contains($report['comment'], $comment)) {
				$merged = $report['comment'] === '' ? $comment : $report['comment'] . "\n---\n" . $comment;
				$this->store->update($report['id'], $url, self::cleanComment($merged), false);
			}
			return;
		}
		if (count($open) >= self::MAX_OPEN) {
			throw new ReportException('full', 429);
		}
		$this->store->add($url, $comment, time(), false);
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

	/** Schickt eine liegengebliebene Meldung an die Entwickler und entfernt sie dann. */
	public function send(int $id): void {
		$report = $this->require($id);
		if (!$this->forwards()) {
			throw new ReportException('target');
		}
		if (!$this->developers->send($report['url'], $report['comment'])) {
			throw new ReportException('unreachable', 502);
		}
		$this->store->delete($id);
	}

	/** Einstellungen für die Verwaltung; das Lese-Token selbst geht nicht zurück. */
	public function config(): array {
		return [
			'target' => $this->target(),
			'inbox' => $this->inbox(),
			'hasReadToken' => $this->settings->getString(self::READ_TOKEN_KEY, '') !== '',
		];
	}

	/** Den Briefkasten gibt es nur, wenn die Instanz selbst bearbeitet. */
	public function saveConfig(string $target, bool $inbox): array {
		if ($target !== self::TARGET_MERLIN && $target !== self::TARGET_DEVELOPERS) {
			throw new ReportException('target');
		}
		$this->settings->setString(self::TARGET_KEY, $target);
		$this->settings->setString(self::INBOX_KEY, $inbox && $target === self::TARGET_MERLIN ? '1' : '0');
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
		return !$this->forwards() && $this->settings->getString(self::INBOX_KEY) === '1';
	}

	private function resend(): void {
		$unsent = array_filter($this->store->find(null), static fn (array $report): bool => $report['unsent']);
		foreach (array_slice($unsent, 0, self::RESEND) as $report) {
			if (!$this->developers->send($report['url'], $report['comment'])) {
				return;
			}
			$this->store->delete($report['id']);
		}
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
