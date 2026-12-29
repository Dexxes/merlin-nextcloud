<?php

declare(strict_types=1);

namespace Merlin\Core\Service;

use Merlin\Core\Extraction\Login\LoginStatus;
use Merlin\Core\Port\AppSettings;
use Merlin\Core\Port\DuplicateEntryException;
use Merlin\Core\Port\SiteCredentialStore;
use Merlin\Core\Port\SiteShareStore;
use Merlin\Core\Port\UserDirectory;

/**
 * Paywall-Logins mit anderen Konten derselben Instanz teilen. Empfänger
 * benutzen das Login beim Abruf (SiteCredentialService), bekommen aber nie
 * Benutzername, Passwort oder Cookies zu sehen.
 */
class SiteShareService {
	/** Admin-Schalter, 1 = Teilen erlaubt (Vorgabe). */
	public const SETTING = 'site_sharing_enabled';

	public function __construct(
		private SiteShareStore $shares,
		private SiteCredentialStore $credentials,
		private UserDirectory $users,
		private AppSettings $settings,
	) {
	}

	public function isEnabled(): bool {
		return $this->settings->getInt(self::SETTING, 1) === 1;
	}

	public function setEnabled(bool $enabled): void {
		$this->settings->setInt(self::SETTING, $enabled ? 1 : 0);
	}

	/**
	 * Gibt das eigene Login für $domain frei. $identifier ist Anmeldename oder
	 * E-Mail-Adresse, nur exakt. Ein Konto, mit dem nicht geteilt werden darf,
	 * gilt als nicht gefunden.
	 *
	 * @throws SiteShareException
	 */
	public function share(string $ownerId, string $domain, string $identifier): void {
		if (!$this->isEnabled()) {
			throw new SiteShareException(SiteShareException::DISABLED);
		}
		if ($this->credentials->find($ownerId, $domain) === null) {
			throw new SiteShareException(SiteShareException::NO_CREDENTIAL);
		}
		$identifier = trim($identifier);
		$recipient = $identifier === '' ? null : $this->users->findByLogin($identifier);
		if ($recipient === $ownerId) {
			throw new SiteShareException(SiteShareException::SELF);
		}
		if ($recipient === null || !$this->users->canShare($ownerId, $recipient)) {
			throw new SiteShareException(SiteShareException::NOT_FOUND);
		}
		try {
			$this->shares->add($ownerId, $domain, $recipient);
		} catch (DuplicateEntryException) {
			throw new SiteShareException(SiteShareException::EXISTS);
		}
	}

	/** Zurücknehmen (Inhaber) oder entfernen (Empfänger). */
	public function remove(string $userId, int $shareId): bool {
		$share = $this->shares->findById($shareId);
		if ($share === null || ($share['ownerId'] !== $userId && $share['recipientId'] !== $userId)) {
			return false;
		}
		$this->shares->delete($shareId);
		return true;
	}

	/** @return list<array{id:int, domain:string, name:string}> vergebene Freigaben */
	public function listOutgoing(string $ownerId): array {
		return array_map(fn (array $s): array => [
			'id' => $s['id'],
			'domain' => $s['domain'],
			'name' => $this->users->displayName($s['recipientId']),
		], $this->shares->findByOwner($ownerId));
	}

	/** @return list<array{id:int, domain:string, owner:string, usable:bool}> erhaltene Freigaben */
	public function listIncoming(string $userId): array {
		$enabled = $this->isEnabled();
		return array_map(function (array $s) use ($userId, $enabled): array {
			$credential = $this->credentials->find($s['ownerId'], $s['domain']);
			return [
				'id' => $s['id'],
				'domain' => $s['domain'],
				'owner' => $this->users->displayName($s['ownerId']),
				'usable' => $enabled
					&& $credential?->getLastLoginStatus() === LoginStatus::OK
					&& $this->users->canShare($s['ownerId'], $userId),
			];
		}, $this->shares->findByRecipient($userId));
	}
}
