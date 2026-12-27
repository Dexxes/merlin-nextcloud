<?php

declare(strict_types=1);

namespace Merlin\Standalone\Adapter;

use Merlin\Core\Port\TtsCacheDirectory;

/** Vorlese-Audios liegen im Datenverzeichnis, neben der Datenbank. */
final class LocalTtsCacheDirectory implements TtsCacheDirectory {
	public function __construct(
		private readonly string $directory,
	) {
	}

	public function path(): string {
		return $this->directory;
	}
}
