<?php

declare(strict_types=1);

namespace Merlin\Core\Port;

/**
 * Wo hochgeladene Importdateien bis zum Ende des Imports liegen
 * (Transfer\ImportUploads räumt sie spätestens nach 24 Stunden weg).
 */
interface ImportStaging {
	/** Verzeichnis außerhalb des Webroots, das zwischen Requests erhalten bleibt. */
	public function directory(): string;
}
