<?php

declare(strict_types=1);

namespace OCA\Merlin\Adapter;

use Merlin\Core\Port\ImportStaging;
use OCP\ITempManager;

/**
 * Hochgeladene Importdateien in Nextclouds Temp-Verzeichnis. Nicht über
 * getTemporaryFolder(): solche Ordner löscht Nextcloud am Ende des Requests.
 */
final class NextcloudImportStaging implements ImportStaging {
	public function __construct(private ITempManager $temp, private NextcloudInstanceSecret $secret) {
	}

	public function directory(): string {
		// Je Instanz ein eigener Name, falls sich mehrere das Verzeichnis teilen.
		return rtrim($this->temp->getTempBaseDir(), '/') . '/merlin-import-' . substr(hash('sha256', $this->secret->get()), 0, 16);
	}
}
