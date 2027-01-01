<?php

declare(strict_types=1);

namespace OCA\Merlin\Controller;

use Merlin\Core\Api\StatsApi;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;

/** Lesestatistik: dünner Controller über Merlin\Core\Api\StatsApi. */
class StatsController extends CoreApiController {
	public function __construct(
		string $appName,
		IRequest $request,
		private StatsApi $api,
		?string $userId,
	) {
		parent::__construct($appName, $request, $userId);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function show(): Response {
		return $this->respond($this->api->show($this->apiRequest()));
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function events(): Response {
		return $this->respond($this->api->events($this->apiRequest()));
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function destroy(): Response {
		return $this->respond($this->api->destroy($this->apiRequest()));
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function places(): Response {
		return $this->respond($this->api->places($this->apiRequest()));
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function createPlace(): Response {
		return $this->respond($this->api->createPlace($this->apiRequest()));
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function updatePlace(): Response {
		return $this->respond($this->api->updatePlace($this->apiRequest()));
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function destroyPlace(): Response {
		return $this->respond($this->api->destroyPlace($this->apiRequest()));
	}
}
