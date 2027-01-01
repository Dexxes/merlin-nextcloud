<?php

declare(strict_types=1);

namespace OCA\Merlin\Controller;

use Merlin\Core\Api\TransferApi;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;

/**
 * Import und Export: die Logik steht in Merlin\Core\Api\TransferApi
 * (gemeinsam mit dem Standalone-Server), Routen in core/src/Api/routes.php.
 */
class TransferController extends CoreApiController {
	public function __construct(
		string $appName,
		IRequest $request,
		private TransferApi $api,
		?string $userId,
	) {
		parent::__construct($appName, $request, $userId);
	}

	/** GET /api/transfer/formats */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function formats(): Response {
		return $this->respond($this->api->formats($this->apiRequest()));
	}

	/** POST /api/transfer/import */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function createImport(): Response {
		return $this->respond($this->api->createImport($this->apiRequest()));
	}

	/** DELETE /api/transfer/import */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function cancel(): Response {
		return $this->respond($this->api->cancel($this->apiRequest()));
	}

	/** POST /api/transfer/import/{id}/chunk */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function chunk(): Response {
		return $this->respond($this->api->chunk($this->apiRequest()));
	}

	/** POST /api/transfer/import/{id}/analyze */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function analyze(): Response {
		return $this->respond($this->api->analyze($this->apiRequest()));
	}

	/** POST /api/transfer/import/{id}/run */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function run(): Response {
		return $this->respond($this->api->run($this->apiRequest()));
	}

	/** GET /api/transfer/export */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function export(): Response {
		return $this->respond($this->api->export($this->apiRequest()));
	}
}
