<?php

declare(strict_types=1);

namespace OCA\Merlin\Adapter;

use Merlin\Core\Port\TtsCacheDirectory;
use OCP\IConfig;

/** Vorlese-Audios liegen im Nextcloud-Datenverzeichnis, neben den Nutzerordnern. */
class NextcloudTtsCacheDirectory implements TtsCacheDirectory {
	public function __construct(
		private IConfig $config,
	) {
	}

	public function path(): string {
		return rtrim($this->config->getSystemValueString('datadirectory'), '/') . '/merlin-tts-cache';
	}
}
