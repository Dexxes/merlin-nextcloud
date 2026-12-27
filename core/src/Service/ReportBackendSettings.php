<?php

declare(strict_types=1);

namespace Merlin\Core\Service;

use Merlin\Core\Port\AppSettings;
use Merlin\Core\Port\UserDirectory;
use Merlin\Core\Port\UserSettings;

/**
 * Die Meldungs-Backend-URL der Instanz, gesetzt in der Verwaltung.
 *
 * Bis merlin 1.1.x war sie eine Einstellung je Nutzer: Solange die Instanz
 * noch keinen Wert hat, wird der bisherige Wert eines Admins übernommen.
 */
class ReportBackendSettings {
	public const APP_KEY = 'report_backend_url';

	public function __construct(
		private AppSettings $appSettings,
		private UserSettings $userSettings,
		private UserDirectory $users,
	) {
	}

	/** Die volle URL, ggf. mit Zugangsdaten: nur für den Server und Admins. */
	public function url(string $userId): string {
		$url = $this->appSettings->getString(self::APP_KEY);
		if ($url !== null) {
			return $url;
		}
		if (!$this->users->isAdmin($userId)) {
			return '';
		}
		$old = trim($this->userSettings->get($userId, 'reader', 'reportBackendUrl', ''));
		if ($old !== '') {
			$this->appSettings->setString(self::APP_KEY, $old);
		}
		return $old;
	}

	/**
	 * Wert für GET /api/settings: die Apps schicken Meldungen selbst an diese
	 * URL. Zugangsdaten aus der URL bekommen nur Admins.
	 */
	public function urlForClient(string $userId): string {
		$url = $this->url($userId);
		return $this->users->isAdmin($userId)
			? $url
			: (string) preg_replace('~^(https?://)[^/?#]*@~i', '$1', $url);
	}

	public function setUrl(string $url): void {
		$this->appSettings->setString(self::APP_KEY, trim($url));
	}
}
