<?php

declare(strict_types=1);

namespace Merlin\Core\Service;

use Merlin\Core\Port\AppSettings;
use Merlin\Core\Port\Crypto;
use Merlin\Core\Port\UserDirectory;
use Merlin\Core\Port\UserSettings;

/**
 * Das Meldungs-Backend der Instanz, gesetzt in der Verwaltung: URL, Benutzername
 * und Passwort (HTTP Basic Auth, verschlüsselt gespeichert).
 *
 * Ältere Werte mit Zugangsdaten in der URL (https://nutzer:pw@host/…) werden
 * beim Lesen zerlegt. Bis merlin 1.1.x war die URL eine Einstellung je Nutzer:
 * Solange die Instanz noch keinen Wert hat, wird der bisherige Wert eines
 * Admins übernommen.
 */
class ReportBackendSettings {
	public const APP_KEY = 'report_backend_url';
	public const USER_KEY = 'report_backend_user';
	public const PASSWORD_KEY = 'report_backend_password';

	public function __construct(
		private AppSettings $appSettings,
		private UserSettings $userSettings,
		private UserDirectory $users,
		private Crypto $crypto,
	) {
	}

	/**
	 * Die volle URL samt Zugangsdaten, wie sie der Server und die Apps der
	 * Admins zum Senden brauchen.
	 */
	public function url(string $userId): string {
		['url' => $url, 'user' => $user, 'password' => $password] = $this->config($userId);
		if ($url === '' || $user === '') {
			return $url;
		}
		$login = rawurlencode($user) . ($password === '' ? '' : ':' . rawurlencode($password)) . '@';
		return (string) preg_replace('~^(https?://)~i', '${1}' . $login, $url);
	}

	/**
	 * Wert für GET /api/settings: die Apps schicken Meldungen selbst an diese
	 * URL. Zugangsdaten bekommen nur Admins.
	 */
	public function urlForClient(string $userId): string {
		return $this->users->isAdmin($userId)
			? $this->url($userId)
			: $this->config($userId)['url'];
	}

	/**
	 * Wert für die Verwaltung; das Passwort selbst geht nicht zurück.
	 *
	 * @return array{url: string, user: string, hasPassword: bool}
	 */
	public function adminView(string $userId): array {
		$config = $this->config($userId);
		return ['url' => $config['url'], 'user' => $config['user'], 'hasPassword' => $config['password'] !== ''];
	}

	/**
	 * $password null oder '' behält das gespeicherte Passwort. Ohne
	 * Benutzername wird keines gespeichert. Steht in $url noch eine Anmeldung
	 * und ist $user leer, wird sie in die Felder übernommen.
	 */
	public function save(string $userId, string $url, string $user, ?string $password): void {
		$stored = $this->config($userId)['password'];
		$split = self::split(trim($url));
		$user = trim($user);
		if ($user === '' && $split['user'] !== '') {
			$user = $split['user'];
			$password = $split['password'];
			$stored = '';
		}
		if ($split['url'] === '' || $user === '') {
			$password = '';
			$user = '';
		} elseif ($password === null || $password === '') {
			$password = $stored;
		}
		$this->store($split['url'], $user, $password);
	}

	/** @return array{url: string, user: string, password: string} */
	private function config(string $userId): array {
		$url = $this->appSettings->getString(self::APP_KEY);
		if ($url === null) {
			$old = $this->users->isAdmin($userId)
				? trim($this->userSettings->get($userId, 'reader', 'reportBackendUrl', ''))
				: '';
			if ($old === '') {
				return ['url' => '', 'user' => '', 'password' => ''];
			}
			$split = self::split($old);
			$this->store($split['url'], $split['user'], $split['password']);
			return $split;
		}
		$split = self::split($url);
		if ($split['user'] !== '') {
			return $split;
		}
		$encrypted = (string) $this->appSettings->getString(self::PASSWORD_KEY, '');
		return [
			'url' => $url,
			'user' => (string) $this->appSettings->getString(self::USER_KEY, ''),
			'password' => $encrypted === '' ? '' : $this->crypto->decrypt($encrypted),
		];
	}

	private function store(string $url, string $user, string $password): void {
		$this->appSettings->setString(self::APP_KEY, $url);
		$this->appSettings->setString(self::USER_KEY, $user);
		$this->appSettings->setString(self::PASSWORD_KEY, $password === '' ? '' : $this->crypto->encrypt($password));
	}

	/**
	 * Trennt eine Anmeldung in der URL ab.
	 *
	 * @return array{url: string, user: string, password: string}
	 */
	private static function split(string $url): array {
		if (preg_match('~^(https?://)([^/?#]*)@(.*)$~is', $url, $m) !== 1) {
			return ['url' => $url, 'user' => '', 'password' => ''];
		}
		[$user, $password] = array_pad(explode(':', $m[2], 2), 2, '');
		return ['url' => $m[1] . $m[3], 'user' => rawurldecode($user), 'password' => rawurldecode($password)];
	}
}
