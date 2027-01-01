<?php

declare(strict_types=1);

namespace Merlin\Core\Api;

use Merlin\Core\Service\StatsService;

/**
 * Lesestatistik des angemeldeten Nutzers:
 *
 * - GET /api/stats?from=&to=&tzOffset= (Unix-Sekunden, Minuten)
 * - POST /api/stats/events {events: [...]}, siehe StatsService::reportEvents()
 * - DELETE /api/stats?what=all|locations
 * - GET/POST /api/stats/places, PUT/DELETE /api/stats/places/{id}
 */
final class StatsApi {
	/** Obergrenze je Anfrage; Clients schicken ihre Warteschlange in Teilen. */
	private const MAX_EVENTS = 200;

	private const MIN_RADIUS = 20;
	private const MAX_RADIUS = 50_000;
	private const DEFAULT_RADIUS = 150;

	public function __construct(private StatsService $stats) {
	}

	public function show(ApiRequest $request): ApiResult {
		return ApiResult::json($this->stats->report(
			$request->userId(),
			$request->int('from'),
			$request->int('to'),
			max(-14 * 60, min(14 * 60, (int) $request->int('tzOffset', 0))),
		));
	}

	public function events(ApiRequest $request): ApiResult {
		$events = $request->param('events') ?? $request->jsonBody()['events'] ?? null;
		if (!is_array($events) || count($events) > self::MAX_EVENTS) {
			return ApiResult::error('Bad request', 400);
		}
		return ApiResult::json(['accepted' => $this->stats->reportEvents($request->userId(), array_values($events))]);
	}

	public function destroy(ApiRequest $request): ApiResult {
		match ($request->string('what', 'all')) {
			'locations' => $this->stats->deleteLocations($request->userId()),
			default => $this->stats->deleteAll($request->userId()),
		};
		return ApiResult::json(['success' => true]);
	}

	public function places(ApiRequest $request): ApiResult {
		return ApiResult::json(['places' => $this->stats->places($request->userId())]);
	}

	public function createPlace(ApiRequest $request): ApiResult {
		$place = $this->place($request);
		if ($place === null) {
			return ApiResult::error('Bad request', 400);
		}
		$id = $this->stats->addPlace($request->userId(), ...$place);
		return ApiResult::json(['id' => $id], 201);
	}

	public function updatePlace(ApiRequest $request): ApiResult {
		$place = $this->place($request);
		if ($place === null) {
			return ApiResult::error('Bad request', 400);
		}
		return $this->stats->updatePlace($request->userId(), (int) $request->int('id', 0), ...$place)
			? ApiResult::json(['success' => true])
			: ApiResult::error('Not found', 404);
	}

	public function destroyPlace(ApiRequest $request): ApiResult {
		$this->stats->deletePlace($request->userId(), (int) $request->int('id', 0));
		return ApiResult::json(['success' => true]);
	}

	/** @return array{0: string, 1: float, 2: float, 3: int}|null Name, Breite, Länge, Radius */
	private function place(ApiRequest $request): ?array {
		$name = trim((string) $request->string('name', ''));
		$lat = $request->param('lat');
		$lon = $request->param('lon');
		if ($name === '' || !is_numeric($lat) || !is_numeric($lon) || abs((float) $lat) > 90 || abs((float) $lon) > 180) {
			return null;
		}
		$radius = (int) $request->int('radius', self::DEFAULT_RADIUS);
		return [mb_substr($name, 0, 64), (float) $lat, (float) $lon, max(self::MIN_RADIUS, min(self::MAX_RADIUS, $radius))];
	}
}
