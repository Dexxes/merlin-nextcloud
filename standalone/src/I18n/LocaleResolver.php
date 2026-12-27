<?php

declare(strict_types=1);

namespace Merlin\Standalone\I18n;

use Merlin\Standalone\Auth\SessionService;
use Merlin\Core\Port\UserSettings;
use Merlin\Standalone\Http\Request;

/**
 * Ermittelt die aktive Sprache für einen Request. Reihenfolge (erste
 * unterstützte Quelle gewinnt): persönliche Einstellung des eingeloggten
 * Nutzers (user_settings, Key "language") > PHP-Session (deckt
 * ausgeloggte Seiten ab: Login/Registrierung/Passwort/Public-Share) >
 * Accept-Language-Header > DEFAULT. Nennt der Browser nur Sprachen ohne
 * Übersetzung, gilt FALLBACK; DEFAULT nur, wenn er gar keine nennt. Der
 * explizite Sprachwechsel selbst
 * (GET /lang/{code}) schreibt in Session bzw. user_settings und läuft NICHT
 * über resolve() - das bleibt bewusst eine reine Lesefunktion ohne
 * Seiteneffekte, siehe PageController::setLanguage().
 */
final class LocaleResolver {
    public const SUPPORTED = ['de', 'en'];

    // Ohne Sprachangabe (CLI, Hintergrund, Clients ohne Accept-Language).
    public const DEFAULT = 'de';

    // Der Browser nennt Sprachen, aber keine unterstützte (z. B. nur fr).
    public const FALLBACK = 'en';

    // Wie Nextcloud (Nutzerwert core/lang), damit der Kern dieselbe Stelle liest.
    public const SETTINGS_SECTION = 'core';
    public const SETTINGS_KEY = 'lang';

    public static function resolve(
        Request $request,
        SessionService $sessions,
        ?UserSettings $userSettings = null,
        ?string $userId = null,
    ): string {
        if ($userId !== null && $userSettings !== null) {
            $stored = $userSettings->get($userId, self::SETTINGS_SECTION, self::SETTINGS_KEY);
            if (is_string($stored) && in_array($stored, self::SUPPORTED, true)) {
                return $stored;
            }
        }

        $sessionLocale = $sessions->language();
        if ($sessionLocale !== null && in_array($sessionLocale, self::SUPPORTED, true)) {
            return $sessionLocale;
        }

        return self::fromAcceptLanguage((string) $request->header('accept-language'));
    }

    /** Sprache allein nach dem Accept-Language-Header. */
    public static function fromAcceptLanguage(string $header): string {
        $tags = self::parseAcceptLanguage($header);
        foreach ($tags as $tag) {
            if (in_array($tag, self::SUPPORTED, true)) {
                return $tag;
            }
        }
        // "*" heißt "egal" (z. B. manche HTTP-Bibliotheken), keine Sprache.
        return array_diff($tags, ['*']) === [] ? self::DEFAULT : self::FALLBACK;
    }

    /**
     * Sprachcodes aus dem Accept-Language-Header in Präferenzreihenfolge
     * (q-Werte berücksichtigt), Regionen abgeschnitten (de-AT -> de).
     *
     * @return list<string>
     */
    private static function parseAcceptLanguage(string $header): array {
        if (trim($header) === '') {
            return [];
        }
        $entries = [];
        foreach (explode(',', $header) as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            $pieces = explode(';q=', $part);
            $tag = strtolower(explode('-', trim($pieces[0]))[0]);
            $q = isset($pieces[1]) ? (float) $pieces[1] : 1.0;
            $entries[] = [$tag, $q];
        }
        usort($entries, static fn (array $a, array $b) => $b[1] <=> $a[1]);

        $result = [];
        foreach ($entries as [$tag]) {
            if (!in_array($tag, $result, true)) {
                $result[] = $tag;
            }
        }
        return $result;
    }
}
