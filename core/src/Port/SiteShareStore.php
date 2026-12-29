<?php

declare(strict_types=1);

namespace Merlin\Core\Port;

/**
 * Freigaben von Paywall-Logins: Konto "owner" lässt Konto "recipient" sein
 * gespeichertes Login für eine Domain mitbenutzen. Die Zugangsdaten selbst
 * werden nicht kopiert.
 *
 * @phpstan-type Share array{id:int, ownerId:string, domain:string, recipientId:string}
 */
interface SiteShareStore {
	/**
	 * @throws DuplicateEntryException wenn es die Freigabe schon gibt
	 */
	public function add(string $ownerId, string $domain, string $recipientId): int;

	/** @return array{id:int, ownerId:string, domain:string, recipientId:string}|null */
	public function findById(int $id): ?array;

	/** @return list<array{id:int, ownerId:string, domain:string, recipientId:string}> */
	public function findByOwner(string $ownerId): array;

	/** @return list<array{id:int, ownerId:string, domain:string, recipientId:string}> */
	public function findByRecipient(string $recipientId): array;

	public function delete(int $id): void;

	public function deleteByOwnerAndDomain(string $ownerId, string $domain): void;

	/** Alle Freigaben, die ein Konto vergeben oder erhalten hat (Kontolöschung). */
	public function deleteAllForUser(string $userId): void;
}
