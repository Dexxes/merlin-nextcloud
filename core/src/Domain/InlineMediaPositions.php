<?php

declare(strict_types=1);

namespace Merlin\Core\Domain;

/**
 * Wiedergabestände der Player mitten im Artikeltext, als JSON in einer Spalte:
 * {Medien-URL: {"position": Sekunden, "updatedAt": Epoch-Millis}}.
 */
final class InlineMediaPositions {
	/** Mehr Player hat kein Artikel (InlineMediaService begrenzt auf 8), Reserve für neu geladene Inhalte. */
	private const MAX_ENTRIES = 32;

	/** @return object Für die JSON-Ausgabe: auch ohne Einträge ein Objekt. */
	public static function decode(?string $json): object {
		return (object) self::entries($json);
	}

	/**
	 * Trägt den Stand eines Players ein. Ein älterer Zeitstempel als der
	 * gespeicherte ändert nichts (null).
	 */
	public static function with(?string $json, string $media, float $position, int $updatedAt): ?string {
		$entries = self::entries($json);
		if ($updatedAt < ($entries[$media]['updatedAt'] ?? 0)) {
			return null;
		}
		$entries[$media] = ['position' => $position, 'updatedAt' => $updatedAt];
		if (count($entries) > self::MAX_ENTRIES) {
			uasort($entries, static fn (array $a, array $b): int => ($b['updatedAt'] ?? 0) <=> ($a['updatedAt'] ?? 0));
			$entries = array_slice($entries, 0, self::MAX_ENTRIES, true);
		}
		return json_encode($entries, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
	}

	/** @return array<string, array{position: float, updatedAt: int}> */
	private static function entries(?string $json): array {
		$entries = $json === null || $json === '' ? null : json_decode($json, true);
		return is_array($entries) ? array_filter($entries, 'is_array') : [];
	}
}
