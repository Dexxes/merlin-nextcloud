<?php

declare(strict_types=1);

namespace Merlin\Core\Service;

use Merlin\Core\Domain\SiteCredential;
use Merlin\Core\Extraction\Login\KeycloakFormPostLoginProvider;
use Merlin\Core\Extraction\Login\LoginConfig;
use Merlin\Core\Extraction\Login\LoginFailedException;
use Merlin\Core\Extraction\Login\LoginProviderInterface;
use Merlin\Core\Extraction\Login\LoginResult;
use Merlin\Core\Extraction\Login\LoginStatus;
use Merlin\Core\Extraction\Login\PianoJsonFormLoginProvider;
use Merlin\Core\Port\AppSettings;
use Merlin\Core\Port\ContentFilterSource;
use Merlin\Core\Port\Crypto;
use Merlin\Core\Port\SiteCredentialStore;
use Merlin\Core\Port\SiteSessions;
use Merlin\Core\Port\SiteShareStore;
use Merlin\Core\Port\UserDirectory;
use Psr\Log\LoggerInterface;

/**
 * Verwaltet Paywall-Abo-Zugangsdaten (z. B. Tagesspiegel Plus) je Nutzer und
 * Domain: verschlüsselte Ablage, Login-Ausführung über den passenden
 * LoginProviderInterface, automatische Erneuerung bei abgelaufenem/fehlendem
 * Session-Cookie. Konsument ist ContentExtractorService (Cookie-Injektion
 * beim Artikel-Fetch) und ein noch zu bauender Controller für die
 * Personal-Settings-UI.
 *
 * Verschlüsselung über den Port Crypto (Nextcloud: ICrypto mit dem
 * Instanz-Secret; Standalone: eigene Klasse auf Basis von
 * sodium_crypto_secretbox). Ablage über den Port SiteCredentialStore.
 *
 * Geteilte Logins (SiteShareService): Zuerst gilt das eigene Login, dann die
 * von anderen freigegebenen. Nach einem fehlgeschlagenen Login wird dasselbe
 * Login erst nach RETRY_AFTER wieder automatisch versucht, damit mehrere
 * Nutzer das Abo-Konto nicht sperren lassen.
 */
class SiteCredentialService implements SiteSessions {
	/** type-Attribut der <login>-Sektion => zuständiger Provider. */
	private const PROVIDERS = [
		'piano-json-form'    => PianoJsonFormLoginProvider::class,
		'keycloak-form-post' => KeycloakFormPostLoginProvider::class,
	];

	private const RETRY_AFTER = '-30 minutes';

	public function __construct(
		private SiteCredentialStore $store,
		private ContentFilterSource $filterRepository,
		private Crypto $crypto,
		private LoggerInterface $logger,
		private SiteShareStore $shares,
		private UserDirectory $users,
		private AppSettings $settings,
	) {
	}

	/**
	 * <login>-Konfiguration der Bundle-Domain-Config, oder null wenn die
	 * Domain keine Paywall-Login-Unterstützung hat. BUNDLE-ONLY (siehe
	 * LoginConfig-Docblock) - liest bewusst readBundle() statt getMerged(),
	 * damit weder Admin- noch User-Custom-Filter einen Login-Endpoint
	 * definieren können.
	 */
	public function loadLoginConfig(string $domain): ?LoginConfig {
		$raw = $this->filterRepository->readBundle($domain);
		if ($raw === null) {
			return null;
		}

		try {
			$xml = new \SimpleXMLElement($raw, LIBXML_NONET | LIBXML_NOENT);
		} catch (\Throwable $e) {
			return null;
		}

		if (!isset($xml->login)) {
			return null;
		}

		$config = LoginConfig::fromXml($xml->login);
		return $config->isValid() ? $config : null;
	}

	/**
	 * Gültige, gecachte Session-Cookies des eigenen oder eines geteilten
	 * Logins, oder null wenn es keine gibt (nie hinterlegt, abgelaufen, oder
	 * letzter Login-Versuch fehlgeschlagen). Löst KEINEN Login aus - das
	 * übernimmt ensureValidCookies().
	 *
	 * @return array<string,string>|null
	 */
	public function getCachedCookies(string $userId, string $domain): ?array {
		foreach ($this->usableCredentials($userId, $domain) as $credential) {
			$cookies = $this->cachedCookies($credential);
			if ($cookies !== null) {
				return $cookies;
			}
		}
		return null;
	}

	/**
	 * Cookies aus dem Cache, oder - falls abgelaufen/fehlend - ein frischer
	 * Login-Versuch, erst mit dem eigenen, dann mit geteilten Logins. Wird pro
	 * Artikel-Fetch höchstens einmal aufgerufen (ContentExtractorService
	 * cached selbst nicht erneut).
	 *
	 * @return array<string,string>|null null, wenn keine (nutzbaren)
	 *         Zugangsdaten hinterlegt sind ODER jeder Login-Versuch fehlschlug
	 *         (Grund steht dann in last_login_status, siehe find()).
	 */
	public function ensureValidCookies(string $userId, string $domain, LoginConfig $config): ?array {
		foreach ($this->usableCredentials($userId, $domain) as $credential) {
			$cookies = $this->cachedCookies($credential)
				?? ($this->failedRecently($credential) ? null : $this->refreshCookies($credential, $config));
			if ($cookies !== null) {
				return $cookies;
			}
		}
		return null;
	}

	/**
	 * Eigenes Login (falls vorhanden), danach die für $userId freigegebenen.
	 *
	 * @return iterable<SiteCredential>
	 */
	private function usableCredentials(string $userId, string $domain): iterable {
		$own = $this->find($userId, $domain);
		if ($own !== null) {
			yield $own;
		}
		if ($this->settings->getInt(SiteShareService::SETTING, 1) !== 1) {
			return;
		}
		foreach ($this->shares->findByRecipient($userId) as $share) {
			if ($share['domain'] !== $domain || !$this->users->canShare($share['ownerId'], $userId)) {
				continue;
			}
			$shared = $this->find($share['ownerId'], $domain);
			if ($shared !== null) {
				yield $shared;
			}
		}
	}

	/** @return array<string,string>|null */
	private function cachedCookies(SiteCredential $credential): ?array {
		if ($credential->getSessionCookiesEnc() === null) {
			return null;
		}
		if ($credential->getLastLoginStatus() !== LoginStatus::OK) {
			return null;
		}
		$expiresAt = $credential->getCookieExpiresAt();
		if ($expiresAt !== null && $expiresAt < new \DateTime()) {
			return null;
		}

		try {
			$decrypted = $this->crypto->decrypt($credential->getSessionCookiesEnc());
			return json_decode($decrypted, true, flags: JSON_THROW_ON_ERROR);
		} catch (\Throwable $e) {
			$this->logger->error('site-credentials: gespeicherte Session-Cookies konnten nicht entschlüsselt werden', [
				'domain'    => $credential->getDomain(),
				'exception' => $e,
			]);
			return null;
		}
	}

	private function failedRecently(SiteCredential $credential): bool {
		return in_array($credential->getLastLoginStatus(), [LoginStatus::INVALID_CREDENTIALS, LoginStatus::LOGIN_FLOW_BROKEN], true)
			&& $credential->getLastLoginAt() !== null
			&& $credential->getLastLoginAt() > new \DateTime(self::RETRY_AFTER);
	}

	/** @return array<string,string>|null */
	private function refreshCookies(SiteCredential $credential, LoginConfig $config): ?array {
		$domain = $credential->getDomain();
		try {
			$username = $this->crypto->decrypt($credential->getUsernameEnc());
			$password = $this->crypto->decrypt($credential->getPasswordEnc());
		} catch (\Throwable $e) {
			$this->logger->error('site-credentials: Zugangsdaten konnten nicht entschlüsselt werden', [
				'domain'    => $domain,
				'exception' => $e,
			]);
			return null;
		}

		try {
			$result = $this->login($username, $password, $config);
		} catch (LoginFailedException $e) {
			$credential->setLastLoginStatus($e->reason);
			$credential->setLastLoginAt(new \DateTime());
			$this->store->save($credential);
			$this->logger->warning('site-credentials: Login fehlgeschlagen', [
				'domain' => $domain,
				'reason' => $e->reason,
			]);
			return null;
		}

		$credential->setSessionCookiesEnc($this->crypto->encrypt(json_encode($result->cookies, JSON_THROW_ON_ERROR)));
		$credential->setCookieExpiresAt($result->expiresAt);
		$credential->setLastLoginStatus(LoginStatus::OK);
		$credential->setLastLoginAt(new \DateTime());
		$this->store->save($credential);

		return $result->cookies;
	}

	/**
	 * Legt Zugangsdaten für $userId/$domain an oder überschreibt sie, und
	 * führt sofort einen Login-Versuch aus (für die "Testen"-Aktion in der
	 * Personal-Settings-UI). $userId MUSS serverseitig aus der Session
	 * stammen, analog ContentFilterRepository::saveUserCustom().
	 *
	 * @throws \InvalidArgumentException wenn die Domain keine <login>-Config hat
	 * @throws LoginFailedException wenn der Login-Versuch fehlschlägt
	 */
	public function saveAndLogin(string $userId, string $domain, string $username, string $password): void {
		$config = $this->loadLoginConfig($domain);
		if ($config === null) {
			throw new \InvalidArgumentException('Domain unterstützt keinen Paywall-Login: ' . $domain);
		}

		$credential = $this->find($userId, $domain) ?? new SiteCredential();
		$credential->setUserId($userId);
		$credential->setDomain($domain);
		$credential->setUsernameEnc($this->crypto->encrypt($username));
		$credential->setPasswordEnc($this->crypto->encrypt($password));
		if ($credential->getId() === null) {
			$credential->setCreatedAt(new \DateTime());
			$credential->setLastLoginStatus(LoginStatus::PENDING);
		}

		try {
			$result = $this->login($username, $password, $config);
			$credential->setSessionCookiesEnc($this->crypto->encrypt(json_encode($result->cookies, JSON_THROW_ON_ERROR)));
			$credential->setCookieExpiresAt($result->expiresAt);
			$credential->setLastLoginStatus(LoginStatus::OK);
			$credential->setLastLoginAt(new \DateTime());
			$this->persist($credential);
		} catch (LoginFailedException $e) {
			$credential->setSessionCookiesEnc(null);
			$credential->setCookieExpiresAt(null);
			$credential->setLastLoginStatus($e->reason);
			$credential->setLastLoginAt(new \DateTime());
			$this->persist($credential);
			throw $e;
		}
	}

	/**
	 * true, wenn für $domain ein eigenes oder geteiltes Login mit
	 * erfolgreichem letzten Versuch (STATUS_OK) nutzbar ist. Abgelaufene
	 * Cookies zählen bewusst als aktiv - ensureValidCookies() loggt beim
	 * nächsten Abruf selbst neu ein. Fehlgeschlagene/ungeprüfte Zugangsdaten
	 * sind kein aktives Abo (siehe SupportBoxService).
	 */
	public function hasActiveLogin(string $userId, string $domain): bool {
		foreach ($this->usableCredentials($userId, $domain) as $credential) {
			if ($credential->getLastLoginStatus() === LoginStatus::OK) {
				return true;
			}
		}
		return false;
	}

	public function delete(string $userId, string $domain): void {
		$this->store->deleteByUserAndDomain($userId, $domain);
		$this->shares->deleteByOwnerAndDomain($userId, $domain);
	}

	/**
	 * Alle Domains, die eine gültige <login>-Sektion im Bundle haben (aktuell
	 * tagesspiegel.de und morgenpost.de) - Grundlage für die "Abo hinzufügen"-Auswahl in
	 * der Personal-Settings-UI. Iteriert alle Bundle-Domains einmalig; bei
	 * der aktuellen Größenordnung (~55 Domains) unproblematisch, da nur beim
	 * Laden der Einstellungsseite aufgerufen, nicht pro Artikel-Fetch.
	 *
	 * @return list<string>
	 */
	public function listLoginCapableDomains(): array {
		$domains = [];
		foreach ($this->filterRepository->listFilters() as $entry) {
			if (!$entry['hasBundle']) {
				continue;
			}
			if ($this->loadLoginConfig($entry['domain']) !== null) {
				$domains[] = $entry['domain'];
			}
		}
		return $domains;
	}

	/**
	 * @return list<array{domain:string,status:string,lastLoginAt:?string}>
	 */
	public function listForUser(string $userId): array {
		return array_map(
			static fn (SiteCredential $c): array => [
				'domain'      => $c->getDomain(),
				'status'      => $c->getLastLoginStatus(),
				'lastLoginAt' => $c->getLastLoginAt()?->format('c'),
			],
			$this->store->findAllForUser($userId)
		);
	}

	private function login(string $username, string $password, LoginConfig $config): LoginResult {
		$providerClass = self::PROVIDERS[$config->type] ?? null;
		if ($providerClass === null) {
			throw new LoginFailedException('Unbekannter Login-Typ: ' . $config->type, LoginStatus::LOGIN_FLOW_BROKEN);
		}

		/** @var LoginProviderInterface $provider */
		$provider = new $providerClass($this->logger);
		return $provider->login($username, $password, $config);
	}

	private function find(string $userId, string $domain): ?SiteCredential {
		return $this->store->find($userId, $domain);
	}

	private function persist(SiteCredential $credential): void {
		$this->store->save($credential);
	}
}
