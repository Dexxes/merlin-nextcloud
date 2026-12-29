<?php

declare(strict_types=1);

namespace OCA\Merlin\Controller;

use Merlin\Core\Api\SiteCredentialApi;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;

/**
 * Admin-Schalter für das Teilen von Paywall-Logins: dünner Controller über
 * Merlin\Core\Api\SiteCredentialApi. Ohne NoAdminRequired/NoCSRFRequired:
 * nur Admins, nur aus der Weboberfläche mit requesttoken.
 */
class SiteSharingAdminController extends CoreApiController {
	public function __construct(
		string $appName,
		IRequest $request,
		private SiteCredentialApi $api,
		?string $userId,
	) {
		parent::__construct($appName, $request, $userId);
	}

	public function show(): Response {
		return $this->respond($this->api->adminShow($this->apiRequest()));
	}

	public function update(): Response {
		return $this->respond($this->api->adminUpdate($this->apiRequest()));
	}
}
