<?php

declare(strict_types=1);

namespace Merlin\Core\Service;

/** Abgelehnte Eingabe; reason ist ein fester Schlüssel für die Oberfläche. */
final class ReportException extends \InvalidArgumentException {
	public function __construct(public readonly string $reason, public readonly int $status = 400) {
		parent::__construct($reason);
	}
}
