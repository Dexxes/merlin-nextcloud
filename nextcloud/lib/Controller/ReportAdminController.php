<?php

declare(strict_types=1);

namespace OCA\Merlin\Controller;

use Merlin\Core\Api\ReportApi;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;

/**
 * Meldungen in der Verwaltung: dünner Controller über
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

	public function index(): Response {
		return $this->respond($this->api->adminIndex($this->apiRequest()));
	}

	public function update(): Response {
		return $this->respond($this->api->adminUpdate($this->apiRequest()));
	}

	public function destroy(): Response {
		return $this->respond($this->api->adminDestroy($this->apiRequest()));
	}

	public function send(): Response {
		return $this->respond($this->api->adminSend($this->apiRequest()));
	}

	public function settings(): Response {
		return $this->respond($this->api->settings($this->apiRequest()));
	}

	public function saveSettings(): Response {
		return $this->respond($this->api->saveSettings($this->apiRequest()));
	}

	public function setBlocked(): Response {
		return $this->respond($this->api->setBlocked($this->apiRequest()));
	}

	public function destroyInstance(): Response {
		return $this->respond($this->api->destroyInstance($this->apiRequest()));
	}

	public function createToken(): Response {
		return $this->respond($this->api->createToken($this->apiRequest()));
	}

	public function deleteToken(): Response {
		return $this->respond($this->api->deleteToken($this->apiRequest()));
	}
}
