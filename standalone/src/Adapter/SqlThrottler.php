<?php

declare(strict_types=1);

namespace Merlin\Standalone\Adapter;

use Merlin\Core\Port\ThrottledException;
use Merlin\Core\Port\Throttler;
use Merlin\Standalone\Security\AttemptLog;

/**
 * Throttler-Port wie Nextclouds IThrottler: jeder Fehlversuch der letzten
 * zwölf Stunden verdoppelt die Wartezeit vor dem nächsten Versuch, höchstens
 * 25 Sekunden.
 *
 * sleepDelay() trägt den Versuch sofort ein, noch vor der Passwortprüfung:
 * gleichzeitige Anfragen sehen einander so und kommen nicht alle mit dem
 * alten Zählerstand durch. Ein erfolgreicher Versuch nimmt seinen Eintrag mit
 * reset() wieder heraus.
 *
 * Kurze Wartezeiten (bis MAX_SLEEP_MS) schläft der Request ab. Längere
 * blockieren keinen PHP-Worker: liegt der letzte Fehlversuch noch keine
 * Wartezeit zurück, wird der Versuch mit ThrottledException (HTTP 429)
 * abgewiesen, sonst ohne Warten geprüft. Ein Angreifer bekommt so höchstens
 * einen Versuch je Wartezeit, auch mit parallelen Anfragen.
 */
final class SqlThrottler implements Throttler {
	private const MAX_DELAY_MS = 25000;
	public const MAX_SLEEP_MS = 1600;

	/** @var array<string, int> in dieser Anfrage eingetragene, noch offene Versuche */
	private array $pending = [];

	public function __construct(private AttemptLog $log) {
	}

	public function sleepDelay(string $action, string $address): void {
		$key = 'throttle:' . $action;
		$id = $this->log->record($key, $address);
		[$failures, $latest] = $this->log->before($id, $key, $address, AttemptLog::KEEP_SECONDS);
		$delay = self::delayMs($failures);
		if ($delay > self::MAX_SLEEP_MS) {
			$wait = self::remainingSeconds($delay, $latest, time());
			if ($wait > 0) {
				// Abgewiesene Versuche zählen nicht, sonst endete die Sperre nie.
				$this->log->remove($id);
				throw new ThrottledException($wait);
			}
		} elseif ($delay > 0) {
			usleep($delay * 1000);
		}
		$this->pending[$key . ' ' . $address] = $id;
	}

	/** Sekunden bis zum nächsten erlaubten Versuch (0 = jetzt erlaubt). */
	public static function remainingSeconds(int $delayMs, ?int $lastFailure, int $now): int {
		if ($lastFailure === null) {
			return 0;
		}
		return max(0, $lastFailure + (int) ceil($delayMs / 1000) - $now);
	}

	public function registerFailure(string $action, string $address, array $metadata = []): void {
		$key = 'throttle:' . $action;
		if (isset($this->pending[$key . ' ' . $address])) {
			// Schon von sleepDelay() eingetragen, er bleibt stehen.
			unset($this->pending[$key . ' ' . $address]);
			return;
		}
		$this->log->record($key, $address);
	}

	/**
	 * Nimmt nur den Eintrag dieses erfolgreichen Versuchs zurück, nie frühere
	 * Fehlversuche: wer eigene Zugangsdaten kennt (eigener Share-Link, eigenes
	 * Konto), könnte die Bremse sonst nach jedem Rateversuch mit einem
	 * erfolgreichen Versuch leeren. Fehlversuche verfallen nach
	 * AttemptLog::KEEP_SECONDS von selbst.
	 */
	public function reset(string $action, string $address, array $metadata = []): void {
		$key = 'throttle:' . $action . ' ' . $address;
		if (isset($this->pending[$key])) {
			$this->log->remove($this->pending[$key]);
			unset($this->pending[$key]);
		}
	}

	public static function delayMs(int $failures): int {
		return $failures <= 0 ? 0 : min(self::MAX_DELAY_MS, 100 * 2 ** min($failures, 10));
	}
}
