<?php

declare(strict_types=1);

namespace Merlin\Core\Port;

/**
 * Ordner für die zwischengespeicherten Vorlese-Audios (Service\TtsCacheService).
 * Er liegt außerhalb des Webroots; angelegt wird er erst beim ersten Schreiben.
 */
interface TtsCacheDirectory {
	public function path(): string;
}
