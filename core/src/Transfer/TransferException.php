<?php

declare(strict_types=1);

namespace Merlin\Core\Transfer;

/** Fehler mit festem Code für den Client und HTTP-Status. */
final class TransferException extends \RuntimeException {
	public function __construct(public readonly string $error, public readonly int $status = 400) {
		parent::__construct($error);
	}
}
