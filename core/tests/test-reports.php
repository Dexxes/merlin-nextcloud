<?php

declare(strict_types=1);

/**
 * Testharness für Service\ReportService: Meldungen selbst bearbeiten,
 * an die Entwickler weiterleiten oder von anderen Instanzen annehmen.
 *
 * Aufruf: php core/tests/test-reports.php
 */

require_once __DIR__ . '/autoload.php';
require_once __DIR__ . '/fixtures/psr-log.php';

use Merlin\Core\Port\AppSettings;
use Merlin\Core\Port\ReportStore;
use Merlin\Core\Service\ReportException;
use Merlin\Core\Service\ReportInbox;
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
$developers = new class($logger) extends ReportInbox {
	public array $sent = [];
	public bool $down = false;
	protected function post(string $json): int {
		if ($this->down) {
			return 0;
		}
		$this->sent[] = json_decode($json, true);
		return 200;
	}
};
$service = new ReportService($store, $settings, $developers);

$reason = static function (callable $fn): string {
	try {
		$fn();
		return '';
	} catch (ReportException $e) {
		return $e->reason;
	}
};

echo "An die Entwickler (Voreinstellung)\n";
$check($service->forwards(), 'Melde-Dialog sagt es');
$service->submit('https://example.org/a', 'x');
$check($developers->sent === [['url' => 'https://example.org/a', 'comment' => 'x']] && $store->rows === [], 'nur Adresse und Kommentar, nichts gespeichert');
$check($reason(fn () => $service->submit('javascript:alert(1)', '')) === 'url', 'nur http(s)');
$check($reason(fn () => $service->submit('https://example.org/<x>', '')) === 'url', 'keine spitzen Klammern');
$check($reason(fn () => $service->receive('https://example.org/a', '')) === 'closed', 'kein Briefkasten');

$developers->down = true;
$service->submit('https://example.org/b', 'y');
$left = array_values($store->rows);
$check(count($left) === 1 && $left[0]['unsent'], 'nicht erreichbar: bleibt liegen');
$check($reason(fn () => $service->send($left[0]['id'])) === 'unreachable' && count($store->rows) === 1, 'erneutes Senden scheitert, bleibt liegen');
$developers->down = false;
$service->submit('https://example.org/c', '');
$check($store->rows === [] && array_column($developers->sent, 'url') === ['https://example.org/a', 'https://example.org/c', 'https://example.org/b'], 'Liegengebliebene geht mit der nächsten raus');

echo "Selbst bearbeiten\n";
$check($service->saveConfig('merlin', false) === ['target' => 'merlin', 'inbox' => false, 'hasReadToken' => false], 'gespeichert');
$developers->sent = [];
$service->submit('https://example.org/d', 'z');
$check(count($store->rows) === 1 && $developers->sent === [] && !$service->forwards(), 'bleibt hier');
$check($reason(fn () => $service->saveConfig('github', false)) === 'target', 'unbekanntes Ziel');

echo "Briefkasten\n";
$store->rows = [];
$check(!$service->saveConfig('developers', true)['inbox'], 'nicht zusammen mit Weiterleiten');
$check($service->saveConfig('merlin', true)['inbox'], 'eingeschaltet');
$service->receive('https://example.org/e', 'eins');
$service->receive('https://example.org/e', 'eins');
$service->receive('https://example.org/e', '');
$service->receive('https://example.org/e', 'zwei');
$check(count($store->rows) === 1 && array_values($store->rows)[0]['comment'] === "eins\n---\nzwei", 'gleiche Adresse zusammengefasst');
for ($i = 0; $i < 999; $i++) {
	$store->add("https://example.org/{$i}", '', 0, false);
}
$check($reason(fn () => $service->receive('https://example.org/voll', '')) === 'full', 'höchstens 1000 offene');

echo "Lese-Token\n";
$read = $service->createReadToken();
$check($service->isReadToken($read) && !$service->isReadToken($read . 'x') && !$service->isReadToken(''), 'nur das richtige Token');
$check(!in_array($read, $settings->values, true), 'nur als Hash gespeichert');

echo $failed === 0 ? "\nAlle Tests bestanden.\n" : "\n$failed Test(s) fehlgeschlagen.\n";
exit($failed === 0 ? 0 : 1);
