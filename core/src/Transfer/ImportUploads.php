<?php

declare(strict_types=1);

namespace Merlin\Core\Transfer;

use Merlin\Core\Port\ImportStaging;

/**
 * Laufende Importe: je Nutzer höchstens eine hochgeladene Datei. Sie kommt in
 * Stücken an (so stört keine Upload-Grenze des Servers) und wird beim
 * Analysieren in eine Zeile je Artikel umgeschrieben.
 */
final class ImportUploads {
	public const MAX_BYTES = 256 * 1024 * 1024;
	public const MAX_CHUNK = 2 * 1024 * 1024;
	private const MAX_AGE = 86400;

	public function __construct(private ImportStaging $staging) {
	}

	/** Neuer Upload; ein früherer desselben Nutzers wird verworfen. */
	public function create(string $userId): string {
		$this->cleanup();
		$dir = $this->userDir($userId);
		self::remove($dir);
		if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
			throw new TransferException('import_storage_failed', 500);
		}
		$id = bin2hex(random_bytes(16));
		touch("{$dir}/{$id}.upload");
		return $id;
	}

	public function append(string $userId, string $id, int $offset, string $bytes): int {
		$file = $this->uploadPath($userId, $id);
		clearstatcache(true, $file);
		$size = (int) filesize($file);
		if ($offset !== $size) {
			throw new TransferException('import_offset_mismatch', 409);
		}
		if ($bytes === '' || strlen($bytes) > self::MAX_CHUNK || $size + strlen($bytes) > self::MAX_BYTES) {
			throw new TransferException('import_too_large', 413);
		}
		if (file_put_contents($file, $bytes, FILE_APPEND) !== strlen($bytes)) {
			throw new TransferException('import_storage_failed', 500);
		}
		return $size + strlen($bytes);
	}

	public function uploadPath(string $userId, string $id): string {
		return $this->path($userId, $id, 'upload');
	}

	/** Die umgeschriebene Datei (eine Zeile je Artikel), existiert erst nach der Analyse. */
	public function itemsPath(string $userId, string $id): string {
		$upload = $this->uploadPath($userId, $id);
		return substr($upload, 0, -strlen('upload')) . 'items';
	}

	public function delete(string $userId): void {
		self::remove($this->userDir($userId));
	}

	private function path(string $userId, string $id, string $suffix): string {
		$file = $this->userDir($userId) . "/{$id}.{$suffix}";
		if (preg_match('/^[a-f0-9]{32}$/', $id) !== 1 || !is_file($file)) {
			throw new TransferException('import_not_found', 404);
		}
		return $file;
	}

	private function userDir(string $userId): string {
		// Hash statt Nutzer-ID: taugt immer als Verzeichnisname.
		return rtrim($this->staging->directory(), '/') . '/' . hash('sha256', $userId);
	}

	private function cleanup(): void {
		foreach (glob(rtrim($this->staging->directory(), '/') . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
			$newest = 0;
			foreach (glob("{$dir}/*") ?: [] as $file) {
				$newest = max($newest, (int) filemtime($file));
			}
			if ($newest < time() - self::MAX_AGE) {
				self::remove($dir);
			}
		}
	}

	private static function remove(string $dir): void {
		foreach (glob("{$dir}/*") ?: [] as $file) {
			@unlink($file);
		}
		@rmdir($dir);
	}
}
