<?php

declare(strict_types=1);

namespace Merlin\Core\Api;

use Merlin\Core\Service\ReportBackendRules;
use Merlin\Core\Service\ReportBackendService;
use Merlin\Core\Service\ReportBackendSettings;

/**
 * Proxy zum merlin-reports-Meldungsbackend: Adresse und
 * Verbindungstest in der Verwaltung und „Fehlerhaft dargestellten Artikel melden“. Läuft
 * serverseitig, damit am Backend kein CORS nötig ist und Zugangsdaten (Basic
 * Auth aus der URL) mitgehen. Antworten wie bisher in ReportController.
 */
final class ReportApi {
	public function __construct(
		private ReportBackendService $service,
		private ReportBackendSettings $settings,
	) {
	}

	/**
	 * GET /api/report-backend/ping?url=…: prüft die übergebene Backend-URL
	 * (die Verwaltung pingt den gerade eingetragenen Wert).
	 * Antwort: {status: "ok"|"auth"|"error", httpStatus: int|null}
	 */
	public function ping(ApiRequest $request): ApiResult {
		return ApiResult::json($this->service->ping((string) ($request->string('url') ?? '')));
	}

	/** GET /api/admin/report-backend */
	public function adminShow(ApiRequest $request): ApiResult {
		return ApiResult::json(['url' => $this->settings->url($request->userId())]);
	}

	/** PUT /api/admin/report-backend: url ('' = keine Meldungen) */
	public function adminUpdate(ApiRequest $request): ApiResult {
		$this->settings->setUrl((string) ($request->string('url') ?? ''));
		return $this->adminShow($request);
	}

	/** POST /api/report-backend/report: url, comment; an das Backend der Instanz. */
	public function report(ApiRequest $request): ApiResult {
		$backend = $this->settings->url($request->userId());
		if ($backend === '') {
			return ApiResult::json(['status' => 'unconfigured'], 400);
		}
		$url = (string) ($request->string('url') ?? '');
		if ($url === '' || !preg_match('#^https?://#i', $url)) {
			return ApiResult::json(['status' => ReportBackendRules::STATUS_ERROR], 400);
		}
		$comment = mb_substr(trim((string) ($request->string('comment') ?? '')), 0, 5000);
		$result = $this->service->report($backend, $url, $comment);
		return ApiResult::json($result, $result['status'] === ReportBackendRules::STATUS_OK ? 200 : 502);
	}
}
