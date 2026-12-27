<?php

declare(strict_types=1);

namespace OCA\Merlin\BackgroundJob;

use Merlin\Core\Service\ReportService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;

/** Schickt wartende Meldungen an die Merlin-Entwickler (ReportService::flush). */
class ReportQueueJob extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		private ReportService $reports,
	) {
		parent::__construct($time);
		$this->setInterval(15 * 60);
	}

	protected function run($argument): void {
		$this->reports->flush();
	}
}
