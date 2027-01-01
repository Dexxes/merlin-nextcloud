<?php

declare(strict_types=1);

namespace Merlin\Standalone\Adapter;

use Merlin\Core\Port\ImportStaging;

/** Hochgeladene Importdateien im Datenverzeichnis (data/imports). */
final class LocalImportStaging implements ImportStaging {
	public function __construct(private string $directory) {
	}

	public function directory(): string {
		return $this->directory;
	}
}
