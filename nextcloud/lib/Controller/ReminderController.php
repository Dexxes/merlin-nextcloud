<?php

declare(strict_types=1);

namespace OCA\Merlin\Controller;

use Merlin\Core\Api\ReminderApi;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;

/** Erinnerungen: dünner Controller über Merlin\Core\Api\ReminderApi. */
class ReminderController extends CoreApiController {
	public function __construct(
		string $appName,
		IRequest $request,
		private ReminderApi $api,
		?string $userId,
	) {
		parent::__construct($appName, $request, $userId);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function index(): Response {
		return $this->respond($this->api->index($this->apiRequest()));
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function put(): Response {
		return $this->respond($this->api->put($this->apiRequest()));
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function destroy(): Response {
		return $this->respond($this->api->destroy($this->apiRequest()));
	}
}
