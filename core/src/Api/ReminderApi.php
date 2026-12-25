<?php

declare(strict_types=1);

namespace Merlin\Core\Api;

use Merlin\Core\Port\ArticleStore;
use Merlin\Core\Port\ReminderStore;

/**
 * Artikel-Erinnerungen, die alle Geräte eines Kontos teilen. Der Server
 * benachrichtigt nicht selbst: jedes Gerät holt die Liste und plant seine
 * Mitteilungen lokal.
 *
 * GET /api/reminders, PUT und DELETE /api/articles/{id}/reminder.
 * `remindAt` und `updatedAt` sind Unix-Sekunden.
 */
final class ReminderApi {
	/**
	 * So lange liefert die Liste vergangene Erinnerungen noch mit. Ein Gerät,
	 * dessen Mitteilung verspätet kommt (ungefährer Alarm, Akkusparen), darf
	 * sie beim Abgleich nicht als gelöscht ansehen und abbestellen.
	 */
	private const KEEP_PAST = 7 * 86400;

	/** Spielraum für falsch gehende Uhren beim Anlegen. */
	private const CLOCK_SKEW = 300;

	/** Obergrenze gegen unsinnige Werte, z. B. Millisekunden statt Sekunden. */
	private const MAX_AHEAD = 20 * 366 * 86400;

	public function __construct(
		private ReminderStore $reminders,
		private ArticleStore $articles,
	) {
	}

	public function index(ApiRequest $request): ApiResult {
		$userId = $request->userId();
		$since = time() - self::KEEP_PAST;
		$this->reminders->deleteBefore($userId, $since);
		return ApiResult::json(['reminders' => $this->reminders->findSince($userId, $since)]);
	}

	public function put(ApiRequest $request): ApiResult {
		$userId = $request->userId();
		$articleId = (int) $request->int('id', 0);
		$remindAt = $request->param('remindAt');
		$now = time();
		if (!is_numeric($remindAt) || (int) $remindAt < $now - self::CLOCK_SKEW || (int) $remindAt > $now + self::MAX_AHEAD) {
			return ApiResult::error('Invalid remindAt', 400);
		}
		if (!$this->owns($articleId, $userId)) {
			return ApiResult::error('Not found', 404);
		}
		$this->reminders->put($userId, $articleId, (int) $remindAt, $now);
		return ApiResult::json(['articleId' => $articleId, 'remindAt' => (int) $remindAt, 'updatedAt' => $now]);
	}

	/** Auch ohne vorhandene Erinnerung erfolgreich, damit Geräte das Löschen nachholen können. */
	public function destroy(ApiRequest $request): ApiResult {
		$this->reminders->delete($request->userId(), (int) $request->int('id', 0));
		return ApiResult::json(['success' => true]);
	}

	private function owns(int $articleId, string $userId): bool {
		try {
			return $this->articles->find($articleId, $userId) !== null;
		} catch (\Exception) {
			return false;
		}
	}
}
