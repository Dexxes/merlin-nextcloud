<?php

declare(strict_types=1);

namespace OCA\Merlin\Controller;

use Merlin\Core\Api\ReportApi;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;

/**
 * Meldungs-Backend der Instanz: dünner Controller über
 * Merlin\Core\Api\ReportApi. Ohne NoAdminRequired/NoCSRFRequired: nur
 * Admins, nur aus der Weboberfläche mit requesttoken.
 */
class ReportAdminController extends CoreApiController {
	public function __construct(
		string $appName,
		IRequest $request,
		private ReportApi $api,
		?string $userId,
	) {
		parent::__construct($appName, $request, $userId);
	}

	public function ping(): Response {
		return $this->respond($this->api->ping($this->apiRequest()));
	}

	public function show(): Response {
		return $this->respond($this->api->adminShow($this->apiRequest()));
	}

	public function update(): Response {
		return $this->respond($this->api->adminUpdate($this->apiRequest()));
	}
}
