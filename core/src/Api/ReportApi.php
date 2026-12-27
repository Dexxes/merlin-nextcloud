<?php

declare(strict_types=1);

namespace Merlin\Core\Api;

use Merlin\Core\Service\ReportException;
use Merlin\Core\Service\ReportService;

/**
 * „Fehlerhaft dargestellten Artikel melden“: annehmen, in der Verwaltung
 * bearbeiten, mit Lese-Token abrufen.
 */
final class ReportApi {
	public function __construct(private ReportService $reports) {
	}

	/** POST /api/report-backend/report: url, comment */
	public function report(ApiRequest $request): ApiResult {
		return $this->handle(function () use ($request): array {
			$this->reports->submit(
				(string) ($request->string('url') ?? ''),
				(string) ($request->string('comment') ?? ''),
			);
			return ['status' => 'ok'];
		});
	}

	/** POST /api/reports/inbox: Meldung einer anderen Instanz, ohne Anmeldung */
	public function inbox(ApiRequest $request): ApiResult {
		if ((int) $request->header('Content-Length') > ReportService::MAX_REQUEST_BYTES) {
			return ApiResult::error('Report too large', 413);
		}
		return $this->handle(function () use ($request): array {
			$this->reports->receive(
				(string) ($request->string('instance') ?? ''),
				(string) ($request->string('url') ?? ''),
				(string) ($request->string('comment') ?? ''),
			);
			return ['status' => 'ok'];
		});
	}

	/**
	 * GET /api/reports?filter=open|done|all: nur lesen, mit dem Lese-Token im
	 * Header "Authorization: Bearer …" oder "X-Merlin-Report-Token".
	 */
	public function feed(ApiRequest $request): ApiResult {
		$token = $request->header('X-Merlin-Report-Token');
		if ($token === '' && preg_match('/^Bearer\s+(\S+)$/i', $request->header('Authorization'), $m) === 1) {
			$token = $m[1];
		}
		if (!$this->reports->isReadToken($token)) {
			return ApiResult::error('Invalid token', 401);
		}
		return $this->adminIndex($request);
	}

	/** GET /api/admin/reports?filter=open|done|all */
	public function adminIndex(ApiRequest $request): ApiResult {
		return ApiResult::json($this->reports->reports((string) ($request->string('filter') ?? 'open')));
	}

	/** PUT /api/admin/reports/{id}: url, comment, done (jeweils optional) */
	public function adminUpdate(ApiRequest $request): ApiResult {
		return $this->handle(fn (): array => $this->reports->update(
			(int) $request->int('id', 0),
			$request->string('url'),
			$request->string('comment'),
			$request->bool('done'),
		));
	}

	/** DELETE /api/admin/reports/{id} */
	public function adminDestroy(ApiRequest $request): ApiResult {
		return $this->handle(function () use ($request): array {
			$this->reports->delete((int) $request->int('id', 0));
			return ['status' => 'ok'];
		});
	}

	/** POST /api/admin/reports/{id}/send: an die Entwickler senden */
	public function adminSend(ApiRequest $request): ApiResult {
		return $this->handle(function () use ($request): array {
			$this->reports->send((int) $request->int('id', 0));
			return ['status' => 'ok'];
		});
	}

	/** GET /api/admin/report-settings */
	public function settings(ApiRequest $request): ApiResult {
		return ApiResult::json($this->reports->config());
	}

	/** PUT /api/admin/report-settings: target (developers|merlin), inbox */
	public function saveSettings(ApiRequest $request): ApiResult {
		return $this->handle(fn (): array => $this->reports->saveConfig(
			(string) ($request->string('target') ?? ''),
			$request->bool('inbox') ?? false,
		));
	}

	/** PUT /api/admin/report-instances/{instance}: blocked */
	public function setBlocked(ApiRequest $request): ApiResult {
		return $this->handle(fn (): array => $this->reports->setBlocked(
			(string) ($request->string('instance') ?? ''),
			$request->bool('blocked') ?? true,
		));
	}

	/** DELETE /api/admin/report-instances/{instance}/reports */
	public function destroyInstance(ApiRequest $request): ApiResult {
		return $this->handle(fn (): array => ['deleted' => $this->reports->deleteInstance((string) ($request->string('instance') ?? ''))]);
	}

	/** POST /api/admin/report-token: neues Lese-Token, ersetzt das alte */
	public function createToken(ApiRequest $request): ApiResult {
		return ApiResult::json(['token' => $this->reports->createReadToken()]);
	}

	/** DELETE /api/admin/report-token */
	public function deleteToken(ApiRequest $request): ApiResult {
		$this->reports->deleteReadToken();
		return ApiResult::json($this->reports->config());
	}

	/** @param callable(): array $action */
	private function handle(callable $action): ApiResult {
		try {
			return ApiResult::json($action());
		} catch (ReportException $e) {
			return ApiResult::error('Report rejected', $e->status, ['reason' => $e->reason]);
		}
	}
}
