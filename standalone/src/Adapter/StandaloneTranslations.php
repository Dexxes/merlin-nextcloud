<?php

declare(strict_types=1);

namespace Merlin\Standalone\Adapter;

use Merlin\Core\Port\Translations;
use Merlin\Core\Port\Translator;
use Merlin\Core\Port\UserSettings;
use Merlin\Standalone\I18n\AppTranslations;
use Merlin\Standalone\I18n\LocaleResolver;

/**
 * Translations-Port: Texte des Kerns in der Sprache eines Nutzers (z. B.
 * Datei-Einträge). Sprache aus den Nutzereinstellungen core/lang, sonst nach
 * dem Accept-Language-Header des laufenden Requests (wie LocaleResolver;
 * ohne Request DEFAULT), Texte aus I18n\AppTranslations (nextcloud/l10n).
 */
final class StandaloneTranslations implements Translations {
	public function __construct(private UserSettings $settings) {
	}

	public function forUser(string $userId): Translator {
		$locale = $this->settings->get($userId, LocaleResolver::SETTINGS_SECTION, LocaleResolver::SETTINGS_KEY);
		if (!in_array($locale, LocaleResolver::SUPPORTED, true)) {
			$locale = LocaleResolver::fromAcceptLanguage((string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''));
		}
		$messages = array_filter(AppTranslations::load($locale) ?? [], 'is_string');
		return new StandaloneTranslator($messages);
	}
}
