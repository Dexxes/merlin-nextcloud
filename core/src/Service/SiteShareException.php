<?php

declare(strict_types=1);

namespace Merlin\Core\Service;

/** Freigabe eines Paywall-Logins abgelehnt; $reason übersetzt die Oberfläche. */
final class SiteShareException extends \RuntimeException {
	public const DISABLED = 'disabled';
	public const NO_CREDENTIAL = 'no_credential';
	public const NOT_FOUND = 'not_found';
	public const SELF = 'self';
	public const EXISTS = 'exists';

	public function __construct(public readonly string $reason) {
		parent::__construct('Freigabe nicht möglich: ' . $reason);
	}
}
