<?php

declare(strict_types=1);

namespace OCA\Merlin\Controller;

use Merlin\Core\Api\ReportApi;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;

/**
 * Meldungen annehmen und mit Lese-Token abrufen: dünner Controller über
 * Merlin\Core\Api\ReportApi.
 */
class ReportController extends CoreApiController {
	public function __construct(
		string $appName,
		IRequest $request,
		private ReportApi $api,
		?string $userId,
	) {
		parent::__construct($appName, $request, $userId);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[UserRateLimit(limit: 20, period: 300)]
	public function report(): Response {
		return $this->respond($this->api->report($this->apiRequest()));
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 40, period: 86400)]
	public function inbox(): Response {
		return $this->respond($this->api->inbox($this->apiRequest()));
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 60, period: 300)]
	public function feed(): Response {
		return $this->respond($this->api->feed($this->apiRequest()));
	}
}
