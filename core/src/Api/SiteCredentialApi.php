<?php

declare(strict_types=1);

namespace Merlin\Core\Api;

use Merlin\Core\Extraction\Login\LoginFailedException;
use Merlin\Core\Service\SiteCredentialService;
use Merlin\Core\Service\SiteShareException;
use Merlin\Core\Service\SiteShareService;

/**
 * Paywall-Abo-Zugangsdaten (z. B. Tagesspiegel Plus) für beide Varianten:
 * jeder Nutzer verwaltet seine eigenen Zugangsdaten je Domain, der Nutzer
 * kommt immer aus der Anmeldung. Passwörter werden nie zurückgegeben, weder im
 * Klartext noch verschlüsselt. Antworten wie bisher in SiteCredentialController.
 */
final class SiteCredentialApi {
	public function __construct(
		private SiteCredentialService $service,
		private SiteShareService $sharing,
	) {
	}

	/**
	 * GET /api/user/site-credentials: eigene Zugangsdaten (Domain + Status)
	 * alle Domains mit Paywall-Login (Auswahl „Abo hinzufügen“), vergebene
	 * (shares) und erhaltene (sharedWithMe) Freigaben.
	 */
	public function index(ApiRequest $request): ApiResult {
		return ApiResult::json([
			'credentials' => $this->service->listForUser($request->userId()),
			'availableDomains' => $this->service->listLoginCapableDomains(),
			'sharingEnabled' => $this->sharing->isEnabled(),
			'shares' => $this->sharing->listOutgoing($request->userId()),
			'sharedWithMe' => $this->sharing->listIncoming($request->userId()),
		]);
	}

	/**
	 * PUT /api/user/site-credentials/{domain}: username, password. Speichert
	 * und meldet sich sofort an, damit die UI gleich Rückmeldung geben kann.
	 * Scheitert die Anmeldung, bleiben die Zugangsdaten trotzdem gespeichert
	 * (spätere automatische Versuche ohne neue Eingabe), Antwort 401 mit reason.
	 */
	public function update(ApiRequest $request): ApiResult {
		$domain = (string) ($request->string('domain') ?? '');
		$username = trim((string) ($request->string('username') ?? ''));
		$password = (string) ($request->string('password') ?? '');
		if ($username === '' || $password === '') {
			return ApiResult::json(['message' => 'Benutzername und Passwort sind erforderlich.'], 400);
		}
		try {
			$this->service->saveAndLogin($request->userId(), $domain, $username, $password);
		} catch (\InvalidArgumentException $e) {
			return ApiResult::json(['message' => $e->getMessage()], 400);
		} catch (LoginFailedException $e) {
			return ApiResult::json(['message' => $e->getMessage(), 'reason' => $e->reason], 401);
		}
		return ApiResult::json(['domain' => $domain, 'status' => 'ok']);
	}

	/** DELETE /api/user/site-credentials/{domain} */
	public function destroy(ApiRequest $request): ApiResult {
		$domain = (string) ($request->string('domain') ?? '');
		$this->service->delete($request->userId(), $domain);
		return ApiResult::json(['domain' => $domain, 'deleted' => true]);
	}

	/** POST /api/user/site-credentials/{domain}/shares: recipient (Anmeldename oder E-Mail) */
	public function share(ApiRequest $request): ApiResult {
		try {
			$this->sharing->share(
				$request->userId(),
				(string) ($request->string('domain') ?? ''),
				(string) ($request->string('recipient') ?? ''),
			);
		} catch (SiteShareException $e) {
			$status = match ($e->reason) {
				SiteShareException::DISABLED => 403,
				SiteShareException::NOT_FOUND, SiteShareException::NO_CREDENTIAL => 404,
				default => 409,
			};
			return ApiResult::json(['message' => $e->getMessage(), 'reason' => $e->reason], $status);
		}
		return ApiResult::json(['shares' => $this->sharing->listOutgoing($request->userId())], 201);
	}

	/** DELETE /api/user/site-credential-shares/{id}: Inhaber oder Empfänger */
	public function unshare(ApiRequest $request): ApiResult {
		if (!$this->sharing->remove($request->userId(), (int) $request->int('id', 0))) {
			return ApiResult::json(['message' => 'Freigabe nicht gefunden.'], 404);
		}
		return ApiResult::json(['deleted' => true]);
	}

	/** GET /api/admin/site-sharing */
	public function adminShow(ApiRequest $request): ApiResult {
		return ApiResult::json(['enabled' => $this->sharing->isEnabled()]);
	}

	/** PUT /api/admin/site-sharing: enabled */
	public function adminUpdate(ApiRequest $request): ApiResult {
		$this->sharing->setEnabled((bool) $request->bool('enabled', true));
		return $this->adminShow($request);
	}
}
