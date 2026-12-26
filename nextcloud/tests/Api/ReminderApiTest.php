<?php

declare(strict_types=1);

namespace OCA\Merlin\Tests\Api;

/** Article reminders (ReminderController, behind the ReminderStore port). */
class ReminderApiTest extends ApiTestCase {
	public function testSetListAndRemove(): void {
		$owner = self::user();
		$id = self::saveArticle($owner, 'Mit Erinnerung')['id'];
		$at = time() + 3600;

		self::expect(200, self::api('PUT', "/api/articles/{$id}/reminder", ['remindAt' => $at], $owner), 'set');
		self::expect(200, self::api('PUT', "/api/articles/{$id}/reminder", ['remindAt' => $at], $owner), 'set unchanged');
		$list = self::expect(200, self::api('GET', '/api/reminders', null, $owner))['reminders'];
		$this->assertCount(1, $list);
		$this->assertSame($id, $list[0]['articleId']);
		$this->assertSame($at, $list[0]['remindAt']);
		$this->assertSame('Mit Erinnerung', $list[0]['title']);

		// Ignorieren aus einer alten Mitteilung trifft die neu gesetzte Erinnerung nicht.
		self::expect(200, self::api('DELETE', "/api/articles/{$id}/reminder?remindAt=" . ($at - 60), null, $owner));
		$this->assertCount(1, self::expect(200, self::api('GET', '/api/reminders', null, $owner))['reminders']);
		self::expect(200, self::api('DELETE', "/api/articles/{$id}/reminder?remindAt={$at}", null, $owner));
		$this->assertSame([], self::expect(200, self::api('GET', '/api/reminders', null, $owner))['reminders']);
		self::expect(200, self::api('PUT', "/api/articles/{$id}/reminder", ['remindAt' => $at], $owner));

		self::expect(200, self::api('DELETE', "/api/articles/{$id}/reminder", null, $owner));
		$this->assertSame([], self::expect(200, self::api('GET', '/api/reminders', null, $owner))['reminders']);

		self::expect(400, self::api('PUT', "/api/articles/{$id}/reminder", ['remindAt' => time() - 3600], $owner));
		self::expect(404, self::api('PUT', '/api/articles/999999/reminder', ['remindAt' => $at], $owner));
	}
}
