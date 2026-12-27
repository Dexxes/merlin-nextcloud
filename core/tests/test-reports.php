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
use Merlin\Core\Port\UrlGenerator;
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
	public function deleteByInstance(string $instance): int {
		$before = count($this->rows);
		$this->rows = array_filter($this->rows, static fn ($r) => $r['instance'] !== $instance);
		return $before - count($this->rows);
	}
	public function add(string $url, string $comment, int $createdAt, bool $unsent, string $instance = ''): int {
		$id = $this->next++;
		$this->rows[$id] = ['id' => $id, 'url' => $url, 'comment' => $comment, 'createdAt' => $createdAt, 'done' => false, 'unsent' => $unsent, 'instance' => $instance];
		return $id;
	}
	public function find(?bool $done): array { return array_reverse(array_values(array_filter($this->rows, static fn ($r) => $done === null || $r['done'] === $done))); }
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
	public int $answer = 200;
	protected function post(string $json): int {
		if ($this->answer === 200) {
			$this->sent[] = json_decode($json, true);
		}
		return $this->answer;
	}
};
$urls = new class implements UrlGenerator {
	public string $origin = 'https://cloud.example.org';
	public function origin(): string { return $this->origin; }
	public function absoluteImageUrl(string $file): string { return ''; }
	public function imagePath(string $file): string { return ''; }
	public function fileContentUrl(array $params): string { return ''; }
	public function shareUrl(string $token): string { return ''; }
};
$service = new ReportService($store, $settings, $developers, $urls);

$reason = static function (callable $fn): string {
	try {
		$fn();
		return '';
	} catch (ReportException $e) {
		return $e->reason;
	}
};

$uuid = static fn (int $n): string => sprintf('00000000-0000-4000-8000-%012d', $n);

echo "An die Entwickler (Voreinstellung)\n";
$check($service->forwards(), 'Melde-Dialog sagt es');
$service->submit('https://example.org/a', 'x');
$id = $developers->sent[0]['instance'] ?? '';
$check(preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $id) === 1, 'zufällige Kennung der Instanz');
$check($developers->sent === [['instance' => $id, 'url' => 'https://example.org/a', 'comment' => 'x']] && $store->rows === [], 'sonst nur Adresse und Kommentar, nichts gespeichert');
$check($reason(fn () => $service->submit('javascript:alert(1)', '')) === 'url', 'nur http(s)');
$check($reason(fn () => $service->submit('https://example.org/<x>', '')) === 'url', 'keine spitzen Klammern');
$check($reason(fn () => $service->receive($uuid(1), 'https://example.org/a', '')) === 'closed', 'kein Briefkasten');

$developers->answer = 0;
$service->submit('https://example.org/b', 'y');
$left = array_values($store->rows);
$check(count($left) === 1 && $left[0]['unsent'], 'nicht erreichbar: wartet');
$check($reason(fn () => $service->send($left[0]['id'])) === 'unreachable' && count($store->rows) === 1, 'sofort senden scheitert, wartet weiter');
$developers->answer = 200;
for ($i = 0; $i < 12; $i++) {
	$service->submit("https://example.org/n{$i}", '');
}
$check(count($developers->sent) === 10 && count($store->rows) === 4, 'höchstens 10 je Stunde, der Rest wartet');
$check($developers->sent[1]['url'] === 'https://example.org/b', 'älteste zuerst');
$check($reason(fn () => $service->send(array_values($store->rows)[0]['id'])) === 'limit', 'auch sofort senden zählt');
$settings->values['report_sent_times'] = json_encode([time() - 3601]);
$service->flush();
$check(count($developers->sent) === 14 && $store->rows === [], 'nach der Stunde abgearbeitet');
$check(count(array_unique(array_column($developers->sent, 'instance'))) === 1, 'Kennung bleibt');

echo "Selbst bearbeiten\n";
$check($service->saveConfig('merlin', false) === ['target' => 'merlin', 'inbox' => false, 'inboxAllowed' => false, 'blocked' => [], 'hasReadToken' => false], 'gespeichert');
$developers->sent = [];
$service->submit('https://example.org/d', 'z');
$check(count($store->rows) === 1 && $developers->sent === [] && !$service->forwards(), 'bleibt hier');
$check($reason(fn () => $service->saveConfig('github', false)) === 'target', 'unbekanntes Ziel');

echo "Briefkasten\n";
$store->rows = [];
$check(!$service->saveConfig('developers', true)['inbox'], 'nicht zusammen mit Weiterleiten');
$check(!$service->saveConfig('merlin', true)['inbox'], 'auf anderer Domain nicht einschaltbar');
$settings->values['report_inbox'] = '1';
$check($reason(fn () => $service->receive($uuid(1), 'https://example.org/e', '')) === 'closed', 'auch mit gesetztem Schalter nicht');
$urls->origin = 'https://merlin.dexxes.de.example.org';
$check(!$service->saveConfig('merlin', true)['inboxAllowed'], 'keine ähnliche Domain');
$urls->origin = 'https://merlin.dexxes.de';
$check($service->saveConfig('merlin', true)['inbox'], 'auf merlin.dexxes.de eingeschaltet');
$check($reason(fn () => $service->receive('', 'https://example.org/e', '')) === 'instance' && $reason(fn () => $service->receive('abc', 'https://example.org/e', '')) === 'instance', 'ohne Kennung verworfen');
$service->receive($uuid(1), 'https://example.org/e', 'eins');
$service->receive($uuid(1), 'https://example.org/e', 'eins');
$service->receive($uuid(1), 'https://example.org/e', 'zwei');
$service->receive($uuid(2), 'https://example.org/e', 'drei');
$check(count($store->rows) === 2 && array_values($store->rows)[0]['comment'] === "eins\n---\nzwei", 'gleiche Adresse je Instanz zusammengefasst');
for ($i = 0; $i < 9; $i++) {
	$service->receive($uuid(1), "https://example.org/f{$i}", '');
}
$check($reason(fn () => $service->receive($uuid(1), 'https://example.org/zuviel', '')) === 'limit', '10 je Stunde und Instanz');
$check($service->deleteInstance($uuid(1)) === 10 && count($store->rows) === 1, 'alle einer Instanz löschen');
$check($service->setBlocked($uuid(2), true)['blocked'] === [$uuid(2)], 'gesperrt');
$service->receive($uuid(2), 'https://example.org/g', '');
$check(count($store->rows) === 1, 'Gesperrte: keine Fehlermeldung, nichts gespeichert');
$check($service->setBlocked($uuid(2), false)['blocked'] === [], 'entsperrt');
for ($i = 0; $i < 999; $i++) {
	$store->add("https://example.org/{$i}", '', 0, false);
}
$check($reason(fn () => $service->receive($uuid(3), 'https://example.org/voll', '')) === 'full', 'höchstens 1000 offene');

echo "Lese-Token\n";
$read = $service->createReadToken();
$check($service->isReadToken($read) && !$service->isReadToken($read . 'x') && !$service->isReadToken(''), 'nur das richtige Token');
$check(!in_array($read, $settings->values, true), 'nur als Hash gespeichert');

echo $failed === 0 ? "\nAlle Tests bestanden.\n" : "\n$failed Test(s) fehlgeschlagen.\n";
exit($failed === 0 ? 0 : 1);
