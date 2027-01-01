<?php

declare(strict_types=1);

namespace Merlin\Core\Transfer;

/**
 * Ein Dienst, mit dem Merlin Artikel austauscht. Ein neuer Dienst ist eine
 * Klasse in Format/, die ImportFormat und/oder ExportFormat erfüllt, dazu
 * ein Eintrag in FormatRegistry.
 */
interface Format {
	/** Kurzer, fester Schlüssel, z. B. 'wallabag'. */
	public function id(): string;

	/** Name des Dienstes (Eigenname, wird nicht übersetzt). */
	public function label(): string;

	/** Dateiendung ohne Punkt. */
	public function extension(): string;
}
