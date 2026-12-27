<?php

declare(strict_types=1);

namespace Merlin\Standalone\Account;

/**
 * Erlaubte Benutzernamen neuer Konten: 1 bis 64 Zeichen, Buchstaben, Ziffern,
 * Leerzeichen und . _ - @, am Anfang ein Buchstabe oder eine Ziffer, am Ende
 * kein Leerzeichen. Vor allem kein Doppelpunkt: er trennt bei HTTP Basic Auth
 * Name und Token, die Apps könnten sich nicht anmelden. Bestehende Konten
 * bleiben unberührt.
 */
final class UsernameRules {
	public static function isValid(string $username): bool {
		return preg_match('/^[\p{L}\p{N}](?:[\p{L}\p{M}\p{N}._@ -]{0,62}[\p{L}\p{M}\p{N}._@-])?$/Du', $username) === 1;
	}
}
