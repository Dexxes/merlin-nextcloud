<?php

declare(strict_types=1);

namespace Merlin\Core\Service;

use Merlin\Core\Port\TtsCacheDirectory;

/**
 * Vorlese-Audios, bis zu MAX_AGE Sekunden nach dem Rendern aufbewahrt.
 *
 * Je Artikel und Fassung (Text, Sprache, Sprecher) gibt es:
 *  - <id>-<hash>.mp3   fertiges Audio
 *  - <id>-<hash>.part  Audio, das gerade gerendert wird
 *  - <id>-<hash>.lock  per flock gesperrt, solange gerendert wird
 *
 * forget() löscht auch die .part-Datei: ein laufendes Rendern kann sie dann
 * nicht mehr in eine .mp3 umbenennen, es bleibt also nichts liegen, wenn ein
 * Artikel währenddessen archiviert oder gelöscht wird.
 */
final class TtsCacheService {
	public const MAX_AGE = 7 * 24 * 60 * 60;

	public function __construct(
		private TtsCacheDirectory $directory,
	) {
	}

	/** Dateiname ohne Endung für diese Fassung. */
	public function key(int $articleId, string $lang, int $speaker, string $text): string {
		return $articleId . '-' . substr(hash('sha256', $lang . "\0" . $speaker . "\0" . $text), 0, 24);
	}

	/** Pfad der fertigen, noch nicht abgelaufenen Datei oder null. */
	public function ready(string $key): ?string {
		$file = $this->file($key, 'mp3');
		clearstatcache(true, $file);
		if (!is_file($file) || time() - (int) filemtime($file) >= self::MAX_AGE) {
			return null;
		}
		return $file;
	}

	/**
	 * Übernimmt das Rendern dieser Fassung.
	 *
	 * @return resource|null die Sperre, oder null, wenn schon jemand rendert
	 *         oder der Ordner nicht beschreibbar ist
	 */
	public function lock(string $key) {
		$dir = $this->directory->path();
		if (!is_dir($dir) && !@mkdir($dir, 0770, true) && !is_dir($dir)) {
			return null;
		}
		$handle = @fopen($this->file($key, 'lock'), 'c');
		if ($handle === false) {
			return null;
		}
		if (!flock($handle, LOCK_EX | LOCK_NB)) {
			fclose($handle);
			return null;
		}
		@touch($this->file($key, 'lock'));
		return $handle;
	}

	/** Rendert gerade jemand diese Fassung? */
	public function isRendering(string $key): bool {
		$handle = @fopen($this->file($key, 'lock'), 'r');
		if ($handle === false) {
			return false;
		}
		$free = flock($handle, LOCK_SH | LOCK_NB);
		if ($free) {
			flock($handle, LOCK_UN);
		}
		fclose($handle);
		return !$free;
	}

	/** @param resource $lock */
	public function unlock($lock): void {
		flock($lock, LOCK_UN);
		fclose($lock);
	}

	/** @return resource|null neue, leere .part-Datei zum Schreiben */
	public function createPart(string $key) {
		$handle = @fopen($this->file($key, 'part'), 'w');
		return $handle === false ? null : $handle;
	}

	/** @return resource|null die laufende .part-Datei zum Mitlesen */
	public function openPart(string $key) {
		$handle = @fopen($this->file($key, 'part'), 'r');
		return $handle === false ? null : $handle;
	}

	/** Vollständig gerendert: .part wird zur .mp3, außer forget() war schneller. */
	public function commit(string $key): void {
		@rename($this->file($key, 'part'), $this->file($key, 'mp3'));
	}

	/** Abgebrochenes Rendern verwerfen. */
	public function discard(string $key): void {
		@unlink($this->file($key, 'part'));
	}

	/** Alle Audios dieser Artikel löschen (archiviert oder gelöscht). */
	public function forget(int ...$articleIds): void {
		if ($articleIds === []) {
			return;
		}
		$wanted = array_fill_keys($articleIds, true);
		foreach ($this->files() as $name => $path) {
			if (!str_ends_with($name, '.lock') && isset($wanted[(int) $name])) {
				@unlink($path);
			}
		}
	}

	/** Abgelaufene und liegen gebliebene Dateien wegräumen (täglicher Lauf). */
	public function cleanup(?int $now = null): int {
		$now ??= time();
		$removed = 0;
		foreach ($this->files() as $path) {
			clearstatcache(true, $path);
			if ($now - (int) @filemtime($path) >= self::MAX_AGE && @unlink($path)) {
				$removed++;
			}
		}
		return $removed;
	}

	/** @return array<string, string> Dateiname => Pfad */
	private function files(): array {
		$dir = $this->directory->path();
		$files = [];
		foreach (is_dir($dir) ? (scandir($dir) ?: []) : [] as $name) {
			if (preg_match('/^\d+-[0-9a-f]+\.(mp3|part|lock)$/', $name)) {
				$files[$name] = $dir . '/' . $name;
			}
		}
		return $files;
	}

	private function file(string $key, string $extension): string {
		return $this->directory->path() . '/' . $key . '.' . $extension;
	}
}
