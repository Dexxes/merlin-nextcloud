<?php

declare(strict_types=1);

namespace Merlin\Core\Service;

use Merlin\Core\Port\AppSettings;
use Merlin\Core\Port\Crypto;
use Merlin\Core\Port\ReportStore;

/**
 * Meldungen fehlerhaft dargestellter Artikel. Ein Admin legt für die Instanz
 * fest, ob sie in Merlin bearbeitet oder als GitHub-Issue angelegt werden.
 * Meldungen sind anonym: gespeichert und weitergegeben werden nur Adresse und
 * Kommentar.
 */
class ReportService {
	public const TARGET_MERLIN = 'merlin';
	public const TARGET_GITHUB = 'github';

	private const TARGET_KEY = 'report_target';
	private const REPO_KEY = 'report_github_repo';
	private const TOKEN_KEY = 'report_github_token';
	private const PUBLIC_KEY = 'report_github_public';
	private const READ_TOKEN_KEY = 'report_read_token';

	public const MAX_URL = 2048;
	private const MAX_COMMENT = 5000;

	public function __construct(
		private ReportStore $store,
		private AppSettings $settings,
		private Crypto $crypto,
		private GitHubIssues $github,
	) {
	}

	/**
	 * Nimmt eine Meldung an. Scheitert GitHub, bleibt sie in Merlin liegen und
	 * kann in der Verwaltung erneut gesendet werden.
	 */
	public function submit(string $url, string $comment): void {
		$url = self::cleanUrl($url);
		$comment = self::cleanComment($comment);
		$github = $this->target() === self::TARGET_GITHUB;
		if ($github && $this->createIssue($url, $comment)) {
			return;
		}
		$this->store->add($url, $comment, time(), $github);
	}

	/** Ob Meldungen öffentlich auf GitHub stehen (Hinweis im Melde-Dialog). */
	public function isPublic(): bool {
		return $this->target() === self::TARGET_GITHUB
			&& $this->settings->getString(self::PUBLIC_KEY, '1') !== '0';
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

	/** Schickt eine liegengebliebene Meldung nach GitHub und entfernt sie dann. */
	public function send(int $id): void {
		$report = $this->require($id);
		if ($this->target() !== self::TARGET_GITHUB) {
			throw new ReportException('target');
		}
		if (!$this->createIssue($report['url'], $report['comment'])) {
			throw new ReportException('unreachable', 502);
		}
		$this->store->delete($id);
	}

	/** Einstellungen für die Verwaltung; die Token selbst gehen nicht zurück. */
	public function config(): array {
		return [
			'target' => $this->target(),
			'repo' => (string) $this->settings->getString(self::REPO_KEY, ''),
			'hasToken' => $this->settings->getString(self::TOKEN_KEY, '') !== '',
			'public' => $this->settings->getString(self::PUBLIC_KEY, '1') !== '0',
			'hasReadToken' => $this->settings->getString(self::READ_TOKEN_KEY, '') !== '',
		];
	}

	/**
	 * Für GitHub werden Repository und Token sofort dort geprüft. Ein leeres
	 * $token behält das gespeicherte.
	 */
	public function saveConfig(string $target, string $repo, string $token): array {
		if ($target === self::TARGET_MERLIN) {
			$this->settings->setString(self::TARGET_KEY, self::TARGET_MERLIN);
			return $this->config();
		}
		if ($target !== self::TARGET_GITHUB) {
			throw new ReportException('target');
		}
		$repo = trim((string) preg_replace('~^https://github\.com/|\.git$|/+$~', '', trim($repo)));
		if (preg_match('~^[A-Za-z0-9-]+/(?!\.{1,2}$)[A-Za-z0-9_.-]+$~', $repo) !== 1) {
			throw new ReportException('repo');
		}
		$token = trim($token);
		if ($token === '') {
			$token = $this->storedToken();
		}
		if ($token === '' || preg_match('/^[A-Za-z0-9_]+$/', $token) !== 1) {
			throw new ReportException('token');
		}
		$res = $this->github->repository($repo, $token);
		if ($res === null) {
			throw new ReportException('unreachable', 502);
		}
		if ($res['code'] !== 200) {
			throw new ReportException($res['code'] === 401 ? 'token' : 'repo');
		}
		if (($res['data']['has_issues'] ?? true) === false) {
			throw new ReportException('issues');
		}
		$this->settings->setString(self::REPO_KEY, $repo);
		$this->settings->setString(self::TOKEN_KEY, $this->crypto->encrypt($token));
		$this->settings->setString(self::PUBLIC_KEY, ($res['data']['private'] ?? false) === true ? '0' : '1');
		$this->settings->setString(self::TARGET_KEY, self::TARGET_GITHUB);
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
		return $this->settings->getString(self::TARGET_KEY) === self::TARGET_GITHUB
			? self::TARGET_GITHUB
			: self::TARGET_MERLIN;
	}

	private function storedToken(): string {
		$encrypted = (string) $this->settings->getString(self::TOKEN_KEY, '');
		return $encrypted === '' ? '' : $this->crypto->decrypt($encrypted);
	}

	private function createIssue(string $url, string $comment): bool {
		$repo = (string) $this->settings->getString(self::REPO_KEY, '');
		$token = $this->storedToken();
		if ($repo === '' || $token === '') {
			return false;
		}
		$title = 'Report: ' . preg_replace('/^www\./i', '', (string) parse_url($url, PHP_URL_HOST));
		// Als Codeblock, damit ein Kommentar weder Personen erwähnt (@name)
		// noch andere Issues verlinkt. Der Zaun ist länger als jede
		// Backtick-Folge im Kommentar.
		preg_match_all('/`+/', $comment, $m);
		$fence = str_repeat('`', max(3, ...array_map(static fn (string $run) => strlen($run) + 1, $m[0] ?: [''])));
		$body = '<' . $url . '>' . ($comment === '' ? '' : "\n\n{$fence}text\n{$comment}\n{$fence}");
		return $this->github->createIssue($repo, $token, $title, $body);
	}

	private function require(int $id): array {
		return $this->store->get($id) ?? throw new ReportException('missing', 404);
	}

	private static function cleanUrl(string $url): string {
		$url = trim($url);
		// Ohne Leerraum und spitze Klammern: die Adresse steht im Issue als <…>.
		if (strlen($url) > self::MAX_URL || preg_match('~^https?://[^\s<>]+$~iu', $url) !== 1) {
			throw new ReportException('url');
		}
		return $url;
	}

	private static function cleanComment(string $comment): string {
		return mb_substr(trim(mb_scrub($comment)), 0, self::MAX_COMMENT);
	}
}
