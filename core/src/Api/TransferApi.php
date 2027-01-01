<?php

declare(strict_types=1);

namespace Merlin\Core\Api;

use Merlin\Core\Transfer\ExportFormat;
use Merlin\Core\Transfer\TransferExportService;
use Merlin\Core\Transfer\FormatRegistry;
use Merlin\Core\Transfer\ImportService;
use Merlin\Core\Transfer\ImportUploads;
use Merlin\Core\Transfer\TransferException;

/** Import und Export (Wallabag, Instapaper, …) unter /api/transfer. */
final class TransferApi {
	public function __construct(
		private FormatRegistry $formats,
		private ImportUploads $uploads,
		private ImportService $import,
		private TransferExportService $export,
	) {
	}

	/** GET /api/transfer/formats */
	public function formats(ApiRequest $request): ApiResult {
		return ApiResult::json($this->formats->describe());
	}

	/** POST /api/transfer/import: neuen Upload anlegen. */
	public function createImport(ApiRequest $request): ApiResult {
		return $this->guard(fn () => ApiResult::json(['id' => $this->uploads->create($request->userId())], 201));
	}

	/** POST /api/transfer/import/{id}/chunk?offset=…: Body = nächstes Stück der Datei. */
	public function chunk(ApiRequest $request): ApiResult {
		return $this->guard(fn () => ApiResult::json(['size' => $this->uploads->append(
			$request->userId(), (string) $request->string('id'), (int) $request->int('offset', 0), $request->rawBody(),
		)]));
	}

	/** POST /api/transfer/import/{id}/analyze: Format erkennen, Vorschau. */
	public function analyze(ApiRequest $request): ApiResult {
		return $this->guard(function () use ($request): ApiResult {
			set_time_limit(120);
			return ApiResult::json($this->import->analyze($request->userId(), (string) $request->string('id')));
		});
	}

	/** POST /api/transfer/import/{id}/run {offset}: nächstes Paket anlegen. */
	public function run(ApiRequest $request): ApiResult {
		return $this->guard(fn () => ApiResult::json(
			$this->import->run($request->userId(), (string) $request->string('id'), (int) $request->int('offset', 0)),
		));
	}

	/** DELETE /api/transfer/import: hochgeladene Datei verwerfen. */
	public function cancel(ApiRequest $request): ApiResult {
		$this->uploads->delete($request->userId());
		return ApiResult::json(['ok' => true]);
	}

	/** GET /api/transfer/export?format=…: Datei zum Herunterladen. */
	public function export(ApiRequest $request): ApiResult {
		$userId = $request->userId();
		$format = $this->formats->exporter((string) $request->string('format', ''));
		if (!$format instanceof ExportFormat) {
			return ApiResult::error('export_unknown_format', 400);
		}
		$name = 'merlin-' . $format->id() . '-' . gmdate('Y-m-d') . '.' . $format->extension();
		return ApiResult::passthrough(function () use ($format, $userId, $name): void {
			set_time_limit(300);
			header('Content-Type: ' . $format->contentType());
			header('Content-Disposition: attachment; filename="' . $name . '"');
			header('X-Content-Type-Options: nosniff');
			header('Cache-Control: no-store');
			$format->write($this->export->items($userId), static function (string $bytes): void {
				echo $bytes;
				flush();
			});
		});
	}

	/** @param callable(): ApiResult $action */
	private function guard(callable $action): ApiResult {
		try {
			return $action();
		} catch (TransferException $e) {
			return ApiResult::error($e->error, $e->status);
		}
	}
}
