<?php

declare(strict_types=1);

/**
 * Testharness für Service\ReportService: Meldungen in Merlin oder als
 * GitHub-Issue, mit nachgestelltem GitHub.
 *
 * Aufruf: php core/tests/test-reports.php
 */

require_once __DIR__ . '/autoload.php';
require_once __DIR__ . '/fixtures/psr-log.php';

use Merlin\Core\Port\AppSettings;
use Merlin\Core\Port\Crypto;
use Merlin\Core\Port\ReportStore;
use Merlin\Core\Service\GitHubIssues;
use Merlin\Core\Service\ReportException;
use Merlin\Core\Service\ReportService;
use Psr\Log\LoggerInterface;

$failed = 0;
$check = static function (bool $ok, string $label) use (&$failed): void {
	echo ($ok ? "  ✓ " : "  ✗ ") . $label . "\n";
	if (!$ok) {
		$failed++;
	}
};

$store = new class implements ReportStore {
	public array $rows = [];
	private int $next = 1;
	public function add(string $url, string $comment, int $createdAt, bool $unsent): int {
		$id = $this->next++;
		$this->rows[$id] = ['id' => $id, 'url' => $url, 'comment' => $comment, 'createdAt' => $createdAt, 'done' => false, 'unsent' => $unsent];
		return $id;
	}
	public function find(?bool $done): array { return array_values(array_filter($this->rows, static fn ($r) => $done === null || $r['done'] === $done)); }
	public function get(int $id): ?array { return $this->rows[$id] ?? null; }
	public function update(int $id, string $url, string $comment, bool $done): void { $this->rows[$id] = ['url' => $url, 'comment' => $comment, 'done' => $done] + $this->rows[$id]; }
	public function delete(int $id): void { unset($this->rows[$id]); }
	public function count(bool $done): int { return count($this->find($done)); }
};
$settings = new class implements AppSettings {
	public array $values = [];
	public function getInt(string $key, int $default = 0): int { return (int) ($this->values[$key] ?? $default); }
	public function setInt(string $key, int $value): void { $this->values[$key] = (string) $value; }
	public function getString(string $key, ?string $default = null): ?string { return $this->values[$key] ?? $default; }
	public function setString(string $key, string $value): void { $this->values[$key] = $value; }
};
$crypto = new class implements Crypto {
	public function encrypt(string $plaintext): string { return 'enc:' . strrev($plaintext); }
	public function decrypt(string $ciphertext): string { return strrev(substr($ciphertext, 4)); }
};
$logger = new class implements LoggerInterface {
	public function emergency(string|\Stringable $message, array $context = []): void {}
	public function alert(string|\Stringable $message, array $context = []): void {}
	public function critical(string|\Stringable $message, array $context = []): void {}
	public function error(string|\Stringable $message, array $context = []): void {}
	public function warning(string|\Stringable $message, array $context = []): void {}
	public function notice(string|\Stringable $message, array $context = []): void {}
	public function info(string|\Stringable $message, array $context = []): void {}
	public function debug(string|\Stringable $message, array $context = []): void {}
	public function log($level, string|\Stringable $message, array $context = []): void {}
};
$github = new class($logger) extends GitHubIssues {
	public array $calls = [];
	public bool $down = false;
	public bool $private = false;
	protected function request(string $method, string $path, string $token, ?array $json = null): ?array {
		$this->calls[] = [$method, $path, $token, $json];
		if ($this->down) {
			return null;
		}
		return $method === 'GET'
			? ['code' => 200, 'data' => ['private' => $this->private, 'has_issues' => true]]
			: ['code' => 201, 'data' => []];
	}
};
$service = new ReportService($store, $settings, $crypto, $github);

$reason = static function (callable $fn): string {
	try {
		$fn();
		return '';
	} catch (ReportException $e) {
		return $e->reason;
	}
};

echo "In Merlin\n";
$service->submit('https://example.org/a', 'x');
$check(count($store->rows) === 1 && $github->calls === [], 'gespeichert, nichts an GitHub');
$check(!$service->isPublic(), 'nicht öffentlich');
$check($reason(fn () => $service->submit('javascript:alert(1)', '')) === 'url', 'nur http(s)');
$check($reason(fn () => $service->submit('https://example.org/<x>', '')) === 'url', 'keine spitzen Klammern');

echo "GitHub\n";
$config = $service->saveConfig('github', 'https://github.com/wer/repo.git', 'github_pat_1');
$check($config['repo'] === 'wer/repo' && $config['hasToken'] && $config['public'], 'Repository-URL wird gekürzt, öffentlich erkannt');
$check($settings->values['report_github_token'] !== 'github_pat_1', 'Token verschlüsselt');
$check($service->isPublic(), 'Melde-Dialog warnt');
$store->rows = [];
$service->submit('https://www.example.org/b', "Hallo @wer ``` #1");
[$method, $path, $token, $json] = end($github->calls);
$check($method === 'POST' && $path === '/repos/wer/repo/issues' && $token === 'github_pat_1', 'Issue angelegt');
$check($json['title'] === 'Report: example.org', 'Titel nur mit Domain');
$check($json['body'] === "<https://www.example.org/b>\n\n````text\nHallo @wer ``` #1\n````", 'Kommentar im Codeblock');
$check($store->rows === [], 'nichts in Merlin gespeichert');

$github->down = true;
$service->submit('https://example.org/c', 'y');
$left = array_values($store->rows);
$check(count($left) === 1 && $left[0]['unsent'], 'GitHub weg: Meldung bleibt in Merlin');
$check($reason(fn () => $service->send($left[0]['id'])) === 'unreachable' && count($store->rows) === 1, 'erneutes Senden scheitert, bleibt liegen');
$github->down = false;
$service->send($left[0]['id']);
$check($store->rows === [], 'nachgesendet und entfernt');

$github->private = true;
$service->saveConfig('github', 'wer/privat', '');
$check(end($github->calls)[2] === 'github_pat_1' && !$service->isPublic(), 'leeres Token behält das alte, privat: kein Hinweis');
$check($reason(fn () => $service->saveConfig('github', 'wer/..', '')) === 'repo', 'kein Pfadtrick im Repository');

echo "Lese-Token\n";
$read = $service->createReadToken();
$check($service->isReadToken($read) && !$service->isReadToken($read . 'x') && !$service->isReadToken(''), 'nur das richtige Token');
$check(!in_array($read, $settings->values, true), 'nur als Hash gespeichert');

echo $failed === 0 ? "\nAlle Tests bestanden.\n" : "\n$failed Test(s) fehlgeschlagen.\n";
exit($failed === 0 ? 0 : 1);
