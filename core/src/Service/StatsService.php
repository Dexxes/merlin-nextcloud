<?php

declare(strict_types=1);

namespace Merlin\Core\Service;

use Merlin\Core\Port\StatsStore;
use Merlin\Core\Port\UserSettings;
use Psr\Log\LoggerInterface;

/**
 * Lesestatistik: zeichnet Ereignisse auf und wertet sie aus.
 *
 * Ereignistypen: save, read (eine Lesesitzung), archive, unarchive, delete.
 * Speichern, Archivieren und Löschen erfasst der Server selbst; Lesesitzungen
 * und Orte melden die Clients. Angaben zum Gerät kommen als `context`:
 * client, lat, lon, accuracy (Meter), occurredAt (Unix-Sekunden, für
 * nachgeholte Offline-Aktionen) und tzOffset (Minuten östlich von UTC).
 * Orte werden nur gespeichert, wenn ein Client sie mitschickt.
 *
 * Artikel, die noch kein Ereignis haben (gespeichert vor der Statistik, oder
 * auf Wegen ohne Erfassung wie Datei-Uploads), trägt backfill() nach. Nach
 * „Statistik löschen“ und nach dem Wiedereinschalten (Einstellung statsSince)
 * nur noch neuere.
 */
class StatsService {
	public const SETTINGS_SECTION = 'reader';

	public const CLIENTS = ['ios', 'android', 'web', 'firefox', 'chromium', 'thunderbird'];

	private const DAY = 86400;

	/** Ab diesem Anteil gilt ein Artikel als zu Ende gelesen. */
	private const FINISHED = 0.9;

	/** Lesesitzungen unter 3 Sekunden zählen nicht, über 6 Stunden werden gekappt. */
	private const MIN_DURATION = 3;
	private const MAX_DURATION = 6 * 3600;

	/** Ereignisse im Umkreis von so vielen Metern gelten als derselbe Ort. */
	private const CLUSTER_METERS = 150;

	public function __construct(
		private StatsStore $store,
		private UserSettings $settings,
		private LoggerInterface $logger,
	) {
	}

	public function enabled(string $userId): bool {
		return $this->settings->get($userId, self::SETTINGS_SECTION, 'statsEnabled', '1') !== '0';
	}

	/**
	 * Save, archive oder unarchive eines Artikels. Fehler werden nur
	 * protokolliert: die Statistik darf das Speichern nie scheitern lassen.
	 */
	public function record(string $userId, int $articleId, string $type, mixed $context = null): void {
		try {
			if (!$this->enabled($userId)) {
				return;
			}
			$article = $this->store->articles($userId, [$articleId])[0] ?? null;
			if ($article === null) {
				return;
			}
			$this->store->insertEvent($userId, self::describe($article) + self::context($context)
				+ ['type' => $type, 'occurredAt' => time()]);
		} catch (\Throwable $e) {
			$this->logger->warning('Merlin: statistics event failed', ['exception' => $e]);
		}
	}

	/**
	 * Meldungen der Clients. `read`: Lesesitzung mit articleId, duration,
	 * progress, key (gegen doppeltes Senden) und context. `locate`: Ort eines
	 * schon erfassten Ereignisses nachreichen (eventType save oder archive),
	 * damit Speichern nicht auf das GPS warten muss.
	 *
	 * @param list<mixed> $events
	 * @return int Anzahl übernommener Meldungen
	 */
	public function reportEvents(string $userId, array $events): int {
		if (!$this->enabled($userId)) {
			return 0;
		}
		$accepted = 0;
		$ids = [];
		foreach ($events as $event) {
			if (is_array($event) && isset($event['articleId'])) {
				$ids[] = (int) $event['articleId'];
			}
		}
		$articles = [];
		foreach ($this->store->articles($userId, array_values(array_unique($ids))) as $article) {
			$articles[$article['id']] = $article;
		}
		foreach ($events as $event) {
			$article = is_array($event) ? ($articles[(int) ($event['articleId'] ?? 0)] ?? null) : null;
			if ($article === null) {
				continue;
			}
			$context = self::context($event['context'] ?? null);
			if (($event['type'] ?? '') === 'locate') {
				$type = $event['eventType'] ?? 'save';
				if (!isset($context['lat']) || !in_array($type, ['save', 'archive'], true)) {
					continue;
				}
				// Der Artikel kann vor dieser Meldung noch ohne Ereignis sein.
				$this->backfill($userId, [$article['id']]);
				$this->store->setLocation($userId, $article['id'], $type, $context['lat'], $context['lon'], $context['accuracy'] ?? null);
				$accepted++;
				continue;
			}
			$duration = (int) ($event['duration'] ?? 0);
			if (($event['type'] ?? '') !== 'read' || $duration < self::MIN_DURATION) {
				continue;
			}
			$key = $event['key'] ?? null;
			$progress = $event['progress'] ?? null;
			$inserted = $this->store->insertEvent($userId, self::describe($article) + $context + [
				'type' => 'read',
				'occurredAt' => time(),
				'duration' => min($duration, self::MAX_DURATION),
				'progress' => is_numeric($progress) ? (string) max(0.0, min(1.0, (float) $progress)) : null,
				'clientKey' => is_string($key) && $key !== '' ? substr($key, 0, 64) : null,
			]);
			$accepted += $inserted ? 1 : 0;
		}
		return $accepted;
	}

	/**
	 * Vor dem Löschen von Artikeln: fehlende Ereignisse nachtragen, Angaben
	 * zum Artikel festhalten und das Löschen vermerken.
	 *
	 * @param list<int> $articleIds nur Artikel dieses Nutzers
	 */
	public function beforeDelete(string $userId, array $articleIds): void {
		try {
			$this->backfill($userId, $articleIds);
			$recorded = $this->store->eventTypes($userId, $articleIds);
			foreach ($this->store->articles($userId, $articleIds) as $article) {
				if (!isset($recorded[$article['id']])) {
					continue;
				}
				$snapshot = self::describe($article);
				$this->store->snapshot($userId, $article['id'], $snapshot['domain'], $snapshot['mediaType'], $snapshot['wordsMin'], (bool) $snapshot['paywalled']);
				if ($this->enabled($userId)) {
					$this->store->insertEvent($userId, $snapshot + ['type' => 'delete', 'occurredAt' => time()]);
				}
			}
		} catch (\Throwable $e) {
			$this->logger->warning('Merlin: statistics snapshot failed', ['exception' => $e]);
		}
	}

	/** @param list<int>|null $articleIds null = alle Artikel des Nutzers */
	public function backfill(string $userId, ?array $articleIds = null): void {
		if (!$this->enabled($userId)) {
			return;
		}
		$since = (int) $this->settings->get($userId, self::SETTINGS_SECTION, 'statsSince', '0');
		$types = $this->store->eventTypes($userId, $articleIds);
		foreach ($this->store->articles($userId, $articleIds) as $article) {
			$have = $types[$article['id']] ?? [];
			$description = self::describe($article);
			if (!in_array('save', $have, true) && $article['createdAt'] !== null && $article['createdAt'] >= $since) {
				$this->store->insertEvent($userId, $description + ['type' => 'save', 'occurredAt' => $article['createdAt']]);
				$have[] = 'save';
			}
			if (!in_array('archive', $have, true) && in_array('save', $have, true)
				&& $article['isArchived'] && $article['archivedAt'] !== null) {
				$this->store->insertEvent($userId, $description + ['type' => 'archive', 'occurredAt' => $article['archivedAt']]);
			}
		}
	}

	/** Alle Ereignisse und Orte löschen; ältere Artikel werden nicht neu nachgetragen. */
	public function deleteAll(string $userId): void {
		$this->store->deleteEvents($userId);
		$this->store->deletePlaces($userId);
		$this->settings->set($userId, self::SETTINGS_SECTION, 'statsSince', (string) time());
	}

	/** Nur die Standorte und eigenen Orte löschen. */
	public function deleteLocations(string $userId): void {
		$this->store->clearLocations($userId);
		$this->store->deletePlaces($userId);
	}

	/**
	 * Auswertung eines Zeitraums. $from und $to in Unix-Sekunden, $tzOffset
	 * (Minuten) gilt für Ereignisse ohne eigene Zeitzone.
	 *
	 * @return array<string, mixed>
	 */
	public function report(string $userId, ?int $from, ?int $to, int $tzOffset): array {
		$this->backfill($userId);
		$to ??= time();
		$all = $this->store->events($userId);
		$from ??= $all === [] ? $to : $all[0]['occurredAt'];

		$articles = [];
		foreach ($this->store->articles($userId) as $article) {
			$articles[$article['id']] = $article;
		}
		$events = array_values(array_filter($all, static fn (array $e) => $e['occurredAt'] >= $from && $e['occurredAt'] <= $to));
		// Vorhandene Artikel liefern den aktuellen Stand, gelöschte den gemerkten.
		$events = array_map(static fn (array $e) => isset($articles[$e['articleId']])
			? array_merge($e, self::describe($articles[$e['articleId']])) : $e, $events);

		return [
			'enabled' => $this->enabled($userId),
			'from' => $from,
			'to' => $to,
			'first' => $all === [] ? null : $all[0]['occurredAt'],
			'totals' => self::totals($events, $articles),
			'sites' => self::sites($events, $articles, $this->store->annotationCounts($userId)),
			'tags' => self::tags($events, $this->store->tagNames($userId)),
			'authors' => self::authors($events, $articles),
			'media' => self::countArticles($events, 'mediaType'),
			'clients' => self::clients($events),
			'heatmap' => self::heatmap($events, $tzOffset),
			'timeline' => self::timeline($all, $from, $to, $tzOffset),
			'pile' => self::pile($articles),
			'lag' => self::lag($all, $articles, $from, $to),
			'dropoff' => self::dropoff($events, $articles),
			'places' => $this->placeReport($userId, $events),
		];
	}

	/** @return list<array<string, mixed>> */
	public function places(string $userId): array {
		return $this->store->places($userId);
	}

	/** @param array<string, mixed> $article */
	private static function describe(array $article): array {
		return [
			'articleId' => $article['id'],
			'domain' => self::domain($article['url']),
			'mediaType' => self::mediaType($article),
			'wordsMin' => $article['readingTime'],
			'paywalled' => (int) $article['isPaywalled'],
		];
	}

	private static function domain(string $url): string {
		$host = strtolower((string) (parse_url($url, PHP_URL_HOST) ?: ''));
		return substr(str_starts_with($host, 'www.') ? substr($host, 4) : $host, 0, 255);
	}

	/** @param array<string, mixed> $article */
	private static function mediaType(array $article): string {
		$mime = $article['fileMime'];
		if ($mime !== '') {
			return match (true) {
				$mime === 'application/pdf' => 'pdf',
				str_starts_with($mime, 'image/') => 'image',
				str_starts_with($mime, 'video/') => 'video',
				str_starts_with($mime, 'audio/') => 'audio',
				default => 'file',
			};
		}
		return in_array($article['category'], ['video', 'audio'], true) ? $article['category'] : 'text';
	}

	/** Geprüfte Angaben eines Geräts; Unbrauchbares fällt weg. */
	public static function context(mixed $context): array {
		if (!is_array($context)) {
			return [];
		}
		$result = [];
		if (in_array($context['client'] ?? null, self::CLIENTS, true)) {
			$result['client'] = $context['client'];
		}
		$offset = $context['tzOffset'] ?? null;
		if (is_numeric($offset) && abs((int) $offset) <= 14 * 60) {
			$result['tzOffset'] = (int) $offset;
		}
		$at = $context['occurredAt'] ?? null;
		if (is_numeric($at) && (int) $at > time() - 366 * self::DAY && (int) $at <= time() + 300) {
			$result['occurredAt'] = (int) $at;
		}
		$lat = $context['lat'] ?? null;
		$lon = $context['lon'] ?? null;
		if (is_numeric($lat) && is_numeric($lon) && abs((float) $lat) <= 90 && abs((float) $lon) <= 180) {
			$result['lat'] = (float) $lat;
			$result['lon'] = (float) $lon;
			$accuracy = $context['accuracy'] ?? null;
			if (is_numeric($accuracy) && (float) $accuracy >= 0) {
				$result['accuracy'] = (int) min(1_000_000, round((float) $accuracy));
			}
		}
		return $result;
	}

	private static function finished(int $id, array $articles, array $progress): bool {
		return max($articles[$id]['scrollProgress'] ?? 0.0, $progress[$id] ?? 0.0) >= self::FINISHED;
	}

	/** @return array<int, float> höchster gemeldeter Fortschritt je Artikel */
	private static function progressByArticle(array $events): array {
		$progress = [];
		foreach ($events as $e) {
			if ($e['progress'] !== null) {
				$progress[$e['articleId']] = max($progress[$e['articleId']] ?? 0.0, $e['progress']);
			}
		}
		return $progress;
	}

	private static function totals(array $events, array $articles): array {
		$saved = $archived = $opened = [];
		$seconds = $sessions = 0;
		foreach ($events as $e) {
			$id = $e['articleId'];
			if ($e['type'] === 'save') {
				$saved[$id] = true;
			} elseif ($e['type'] === 'archive') {
				$archived[$id] = true;
			} elseif ($e['type'] === 'read') {
				$opened[$id] = true;
				$sessions++;
				$seconds += (int) $e['duration'];
			}
		}
		$progress = self::progressByArticle($events);
		$finished = count(array_filter(array_keys($saved + $opened), static fn (int $id) => self::finished($id, $articles, $progress)));
		return [
			'saved' => count($saved),
			'opened' => count($opened),
			'sessions' => $sessions,
			'finished' => $finished,
			'archived' => count($archived),
			'readSeconds' => $seconds,
		];
	}

	private static function sites(array $events, array $articles, array $annotations): array {
		$sites = [];
		$seen = [];
		$progress = self::progressByArticle($events);
		foreach ($events as $e) {
			$domain = $e['domain'];
			if ($domain === '') {
				continue;
			}
			$sites[$domain] ??= ['domain' => $domain, 'saved' => 0, 'opened' => 0, 'finished' => 0, 'archived' => 0,
				'seconds' => 0, 'unread' => 0, 'paywalled' => 0, 'favorites' => 0, 'highlights' => 0, 'comments' => 0];
			$id = $e['articleId'];
			$once = static function (string $key) use (&$seen, $id): bool {
				if (isset($seen[$key][$id])) {
					return false;
				}
				return $seen[$key][$id] = true;
			};
			$sites[$domain]['seconds'] += (int) $e['duration'];
			if ($e['type'] === 'save' && $once('saved')) {
				$sites[$domain]['saved']++;
				$sites[$domain]['paywalled'] += (int) $e['paywalled'];
				$article = $articles[$id] ?? null;
				if ($article !== null) {
					$sites[$domain]['unread'] += !$article['isRead'] && !$article['isArchived'] && $article['scrollProgress'] < 0.05 ? 1 : 0;
					$sites[$domain]['favorites'] += (int) $article['isFavorite'];
					$sites[$domain]['highlights'] += $annotations[$id]['highlights'] ?? 0;
					$sites[$domain]['comments'] += $annotations[$id]['comments'] ?? 0;
				}
			} elseif ($e['type'] === 'read' && $once('opened')) {
				$sites[$domain]['opened']++;
			} elseif ($e['type'] === 'archive' && $once('archived')) {
				$sites[$domain]['archived']++;
			}
			if (in_array($e['type'], ['save', 'read'], true) && self::finished($id, $articles, $progress) && $once('finished')) {
				$sites[$domain]['finished']++;
			}
		}
		$sites = array_values($sites);
		usort($sites, static fn (array $a, array $b) => [$b['saved'] + $b['opened'], $a['domain']] <=> [$a['saved'] + $a['opened'], $b['domain']]);
		return array_slice($sites, 0, 50);
	}

	/** @return list<array{name: string, count: int}> */
	private static function top(array $counts, int $limit = 20): array {
		arsort($counts);
		$result = [];
		foreach (array_slice($counts, 0, $limit, true) as $name => $count) {
			$result[] = ['name' => (string) $name, 'count' => $count];
		}
		return $result;
	}

	private static function countArticles(array $events, string $field): array {
		$values = [];
		foreach ($events as $e) {
			if ($e[$field] !== '') {
				$values[$e['articleId']] = $e[$field];
			}
		}
		return self::top(array_count_values($values));
	}

	private static function tags(array $events, array $tagNames): array {
		$counts = [];
		foreach (array_unique(array_column($events, 'articleId')) as $id) {
			foreach ($tagNames[$id] ?? [] as $name) {
				$counts[$name] = ($counts[$name] ?? 0) + 1;
			}
		}
		return self::top($counts);
	}

	private static function authors(array $events, array $articles): array {
		$counts = [];
		foreach (array_unique(array_column($events, 'articleId')) as $id) {
			$author = trim($articles[$id]['author'] ?? '');
			if ($author !== '') {
				$counts[$author] = ($counts[$author] ?? 0) + 1;
			}
		}
		return self::top($counts);
	}

	private static function clients(array $events): array {
		$counts = [];
		foreach ($events as $e) {
			if ($e['type'] === 'save' && $e['client'] !== null) {
				$counts[$e['client']] = ($counts[$e['client']] ?? 0) + 1;
			}
		}
		return self::top($counts);
	}

	/** Anzahl je Wochentag (0 = Montag) und Stunde, getrennt nach Aktion. */
	private static function heatmap(array $events, int $tzOffset): array {
		$empty = array_fill(0, 7, array_fill(0, 24, 0));
		$heatmap = ['save' => $empty, 'read' => $empty, 'archive' => $empty];
		foreach ($events as $e) {
			if (!isset($heatmap[$e['type']])) {
				continue;
			}
			$local = $e['occurredAt'] + ($e['tzOffset'] ?? $tzOffset) * 60;
			$heatmap[$e['type']][(int) gmdate('N', $local) - 1][(int) gmdate('G', $local)]++;
		}
		return $heatmap;
	}

	/**
	 * Verlauf je Tag (bis 62 Tage) oder Monat: gespeichert, gelesen,
	 * archiviert und der offene Stapel am Ende des Abschnitts.
	 */
	private static function timeline(array $all, int $from, int $to, int $tzOffset): array {
		$daily = $to - $from <= 62 * self::DAY;
		$format = $daily ? 'Y-m-d' : 'Y-m';
		$bucket = static fn (int $time) => gmdate($format, $time + $tzOffset * 60);

		$buckets = [];
		$cursor = (new \DateTimeImmutable('@' . ($from + $tzOffset * 60)))->setTime(0, 0);
		if (!$daily) {
			$cursor = $cursor->modify('first day of this month');
		}
		$last = $bucket($to);
		while ($cursor->format($format) <= $last && count($buckets) < 600) {
			$buckets[$cursor->format($format)] = ['date' => $cursor->format($format), 'saved' => 0, 'opened' => 0, 'archived' => 0, 'open' => 0];
			$cursor = $cursor->modify($daily ? '+1 day' : '+1 month');
		}

		$open = [];
		$counted = [];
		$pile = [];
		foreach ($all as $e) {
			if ($e['occurredAt'] > $to) {
				break;
			}
			$id = $e['articleId'];
			if ($e['type'] === 'save' || $e['type'] === 'unarchive') {
				$open[$id] = true;
			} elseif ($e['type'] === 'archive' || $e['type'] === 'delete') {
				unset($open[$id]);
			}
			$key = $bucket($e['occurredAt']);
			$pile[$key] = count($open);
			$field = ['save' => 'saved', 'read' => 'opened', 'archive' => 'archived'][$e['type']] ?? null;
			if ($field !== null && isset($buckets[$key]) && $e['occurredAt'] >= $from && !isset($counted[$key][$field][$id])) {
				$counted[$key][$field][$id] = true;
				$buckets[$key][$field]++;
			}
		}
		// Stapel fortschreiben, auch über Abschnitte ohne Ereignis.
		ksort($pile);
		$level = 0;
		foreach ($buckets as $key => &$entry) {
			foreach ($pile as $date => $count) {
				if ($date > $key) {
					break;
				}
				$level = $count;
			}
			$entry['open'] = $level;
		}
		unset($entry);
		return ['unit' => $daily ? 'day' : 'month', 'points' => array_values($buckets)];
	}

	/** Der aktuelle Stapel: nicht archivierte Artikel. */
	private static function pile(array $articles): array {
		$open = array_filter($articles, static fn (array $a) => !$a['isArchived']);
		$oldest = min([time(), ...array_map(static fn (array $a) => $a['createdAt'] ?? time(), $open)]);
		$minutes = 0;
		foreach ($open as $a) {
			$minutes += (int) round($a['readingTime'] * (1 - min(1.0, $a['scrollProgress'])));
		}
		return ['open' => count($open), 'oldestDays' => intdiv(time() - $oldest, self::DAY), 'openMinutes' => $minutes];
	}

	/** Median in Tagen vom Speichern bis zum ersten Lesen bzw. Archivieren, und Alter beim Speichern. */
	private static function lag(array $all, array $articles, int $from, int $to): array {
		$saved = $firstRead = $firstArchive = [];
		foreach ($all as $e) {
			$id = $e['articleId'];
			if ($e['type'] === 'save') {
				$saved[$id] ??= $e['occurredAt'];
			} elseif ($e['type'] === 'read') {
				$firstRead[$id] ??= $e['occurredAt'];
			} elseif ($e['type'] === 'archive') {
				$firstArchive[$id] ??= $e['occurredAt'];
			}
		}
		$days = static function (array $firsts) use ($saved, $from, $to): ?float {
			$values = [];
			foreach ($firsts as $id => $time) {
				if (isset($saved[$id]) && $time >= $from && $time <= $to) {
					$values[] = max(0, $time - $saved[$id]) / self::DAY;
				}
			}
			return self::median($values);
		};
		$ages = [];
		foreach ($saved as $id => $time) {
			$published = $articles[$id]['publishedAt'] ?? null;
			if ($published !== null && $time >= $from && $time <= $to && $time >= $published) {
				$ages[] = ($time - $published) / self::DAY;
			}
		}
		return [
			'saveToReadDays' => $days($firstRead),
			'saveToArchiveDays' => $days($firstArchive),
			'publishToSaveDays' => self::median($ages),
		];
	}

	private static function median(array $values): ?float {
		if ($values === []) {
			return null;
		}
		sort($values);
		$middle = intdiv(count($values), 2);
		$median = count($values) % 2 === 1 ? $values[$middle] : ($values[$middle - 1] + $values[$middle]) / 2;
		return round($median, 1);
	}

	/** Wie weit angefangene Artikel gelesen werden, nach Länge. */
	private static function dropoff(array $events, array $articles): array {
		$progress = self::progressByArticle($events);
		$buckets = [];
		foreach ([['short', 0, 3], ['medium', 4, 7], ['long', 8, 15], ['very-long', 16, PHP_INT_MAX]] as [$name, $min, $max]) {
			$buckets[$name] = ['length' => $name, 'min' => $min, 'count' => 0, 'progress' => 0.0, 'finished' => 0, 'max' => $max];
		}
		foreach (array_unique(array_column($events, 'articleId')) as $id) {
			$article = $articles[$id] ?? null;
			$reached = max($article['scrollProgress'] ?? 0.0, $progress[$id] ?? 0.0);
			if ($article === null || $article['readingTime'] < 1 || $reached < 0.02) {
				continue;
			}
			foreach ($buckets as &$bucket) {
				if ($article['readingTime'] <= $bucket['max']) {
					$bucket['count']++;
					$bucket['progress'] += $reached;
					$bucket['finished'] += $reached >= self::FINISHED ? 1 : 0;
					break;
				}
			}
			unset($bucket);
		}
		return array_values(array_map(static function (array $b): array {
			$b['progress'] = $b['count'] > 0 ? round($b['progress'] / $b['count'], 2) : 0;
			unset($b['max']);
			return $b;
		}, $buckets));
	}

	/**
	 * Orte mit Aktionen: eigene Orte (Ereignis im Radius) zuerst, der Rest
	 * nach Nähe zusammengefasst.
	 */
	private function placeReport(string $userId, array $events): array {
		$places = $this->store->places($userId);
		$groups = [];
		$hasLocations = false;
		foreach ($events as $e) {
			if ($e['lat'] === null || !in_array($e['type'], ['save', 'read', 'archive'], true)) {
				continue;
			}
			$hasLocations = true;
			$key = null;
			$nearest = PHP_FLOAT_MAX;
			foreach ($places as $place) {
				$distance = self::distance($e['lat'], $e['lon'], $place['lat'], $place['lon']);
				if ($distance <= $place['radius'] && $distance < $nearest) {
					$key = 'p' . $place['id'];
					$nearest = $distance;
				}
			}
			if ($key !== null) {
				$place = array_values(array_filter($places, static fn (array $p) => 'p' . $p['id'] === $key))[0];
				$groups[$key] ??= self::group($place['id'], $place['name'], $place['lat'], $place['lon']);
			} else {
				foreach ($groups as $candidate => $group) {
					if ($group['placeId'] === null && self::distance($e['lat'], $e['lon'], $group['lat'], $group['lon']) <= self::CLUSTER_METERS) {
						$key = $candidate;
						break;
					}
				}
				if ($key === null) {
					$key = 'c' . count($groups);
					$groups[$key] = self::group(null, null, $e['lat'], $e['lon']);
				}
			}
			$groups[$key][$e['type']]++;
			$groups[$key]['seconds'] += (int) $e['duration'];
			if ($e['domain'] !== '') {
				$groups[$key]['sites'][$e['domain']] = ($groups[$key]['sites'][$e['domain']] ?? 0) + 1;
			}
		}
		$list = array_values(array_map(static function (array $group): array {
			$group['sites'] = self::top($group['sites'], 3);
			return $group;
		}, $groups));
		usort($list, static fn (array $a, array $b) => ($b['save'] + $b['read'] + $b['archive']) <=> ($a['save'] + $a['read'] + $a['archive']));
		return ['hasLocations' => $hasLocations, 'list' => array_slice($list, 0, 30), 'named' => $places];
	}

	private static function group(?int $placeId, ?string $name, float $lat, float $lon): array {
		return ['placeId' => $placeId, 'name' => $name, 'lat' => $lat, 'lon' => $lon,
			'save' => 0, 'read' => 0, 'archive' => 0, 'seconds' => 0, 'sites' => []];
	}

	/** Entfernung zweier Punkte in Metern (Haversine). */
	private static function distance(float $lat1, float $lon1, float $lat2, float $lon2): float {
		$dLat = deg2rad($lat2 - $lat1);
		$dLon = deg2rad($lon2 - $lon1);
		$a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;
		return 2 * 6_371_000 * asin(min(1.0, sqrt($a)));
	}

	public function addPlace(string $userId, string $name, float $lat, float $lon, int $radius): int {
		return $this->store->addPlace($userId, $name, $lat, $lon, $radius);
	}

	public function updatePlace(string $userId, int $id, string $name, float $lat, float $lon, int $radius): bool {
		return $this->store->updatePlace($userId, $id, $name, $lat, $lon, $radius);
	}

	public function deletePlace(string $userId, int $id): void {
		$this->store->deletePlace($userId, $id);
	}
}
