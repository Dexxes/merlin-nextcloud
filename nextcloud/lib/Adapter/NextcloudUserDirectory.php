<?php

declare(strict_types=1);

namespace OCA\Merlin\Adapter;

use Merlin\Core\Port\UserDirectory;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\Share\IManager as IShareManager;

/**
 * UserDirectory-Port des Kerns über IUserManager.
 */
class NextcloudUserDirectory implements UserDirectory {
	public function __construct(
		private IUserManager $userManager,
		private IGroupManager $groupManager,
		private IShareManager $shareManager,
	) {
	}

	public function displayName(string $userId): string {
		return $this->userManager->get($userId)?->getDisplayName() ?? '';
	}

	public function isAdmin(string $userId): bool {
		return $this->groupManager->isAdmin($userId);
	}

	/** Erst die Benutzer-ID, dann die E-Mail-Adresse; nur aktive Konten. */
	public function findByLogin(string $identifier): ?string {
		$user = $this->userManager->get($identifier);
		if ($user === null) {
			$matches = array_values(array_filter(
				$this->userManager->getByEmail($identifier),
				static fn ($u): bool => $u->isEnabled(),
			));
			$user = count($matches) === 1 ? $matches[0] : null;
		}
		return $user !== null && $user->isEnabled() ? $user->getUID() : null;
	}

	/**
	 * Folgt den Teilen-Einstellungen von Nextcloud: Teilen ganz aus, für die
	 * Gruppe des Inhabers gesperrt oder auf gemeinsame Gruppen beschränkt.
	 */
	public function canShare(string $ownerId, string $recipientId): bool {
		$owner = $this->userManager->get($ownerId);
		$recipient = $this->userManager->get($recipientId);
		if ($owner === null || $recipient === null || !$owner->isEnabled() || !$recipient->isEnabled()) {
			return false;
		}
		if (!$this->shareManager->shareApiEnabled() || $this->shareManager->sharingDisabledForUser($ownerId)) {
			return false;
		}
		if (!$this->shareManager->shareWithGroupMembersOnly()) {
			return true;
		}
		$common = array_intersect(
			$this->groupManager->getUserGroupIds($owner),
			$this->groupManager->getUserGroupIds($recipient),
		);
		return array_diff($common, $this->shareManager->shareWithGroupMembersOnlyExcludeGroupsList()) !== [];
	}
}
