<?php

declare(strict_types=1);

namespace Merlin\Core\Extraction\Media\Provider;

use Merlin\Core\Extraction\Media\MediaContext;
use Merlin\Core\Extraction\Media\MediaHttpClient;
use Merlin\Core\Extraction\Media\MediaResult;
use Merlin\Core\Extraction\Media\MediaSourceProviderInterface;
use Merlin\Core\Extraction\Media\VariantHelper;

/**
 * type="ard-page": Player-Daten der ARD-Anstalten, die nicht im JSON-LD
 * stehen. Gelesen wird das erste Medium der Seite, je nachdem, welche Form
 * zuerst vorkommt:
 *
 *   - data-config / data-v des ARD-Players: JSON mit mc.streams
 *     (sportschau.de, N-JOY-Podcasts auf ndr.de)
 *   - data-mediacollection-ardplayer: URL einer Mediacollection mit streams
 *     (sr.de)
 *   - globalObject.gseaInlineMediaData[…] = {…} (wdr.de)
 *
 *   <source type="ard-page" kind="video" host-allow="ard-mcdn.de" />
 *
 * Die Medienart folgt den Daten, kind ist nur Pflichtangabe der <source>-Regel.
 * Braucht das rohe HTML, wirkt also nur beim Speichern (siehe MediaContext).
 */
class ArdPageProvider implements MediaSourceProviderInterface {
	/** Von hier darf eine Mediacollection nachgeladen werden. */
	private const COLLECTION_HOSTS = ['sr-mediathek.de'];

	public function __construct(
		private MediaHttpClient $http,
	) {
	}

	public function type(): string {
		return 'ard-page';
	}

	public function resolvesPerRequest(): bool {
		return false;
	}

	public function resolve(MediaContext $context): ?MediaResult {
		$html = $context->rawHtml;
		$allowed = VariantHelper::parseHostList($context->attribute('host-allow'));
		// Ohne host-allow dürfte das Seiten-HTML jeden Host vorgeben.
		if ($html === null || $allowed === []) {
			return null;
		}

		$pattern = '#(?<attr>data-config|data-v|data-mediacollection-ardplayer)="(?<value>[^"]*)"'
			. '|gseaInlineMediaData\[[^\]]*\]\s*=\s*(?<wdr>\{.*?\})\s*;\s*</script>#s';
		if (preg_match_all($pattern, $html, $matches, PREG_SET_ORDER) === false) {
			return null;
		}

		foreach ($matches as $match) {
			if (($match['wdr'] ?? '') !== '') {
				$result = $this->fromWdr($match['wdr'], $allowed);
			} else {
				$value = html_entity_decode($match['value'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
				$result = $match['attr'] === 'data-mediacollection-ardplayer'
					? $this->fromCollectionUrl($value, $allowed)
					: $this->fromPlayerConfig($value, $allowed);
			}
			if ($result !== null) {
				return $result;
			}
		}
		return null;
	}

	/** @param list<string> $allowed */
	private function fromPlayerConfig(string $json, array $allowed): ?MediaResult {
		$config = json_decode($json, true);
		// Nur das Medium des Players selbst, nicht die Teaser daneben
		// (sliderItems).
		return is_array($config) && is_array($config['mc'] ?? null)
			? $this->fromStreams($config['mc'], $allowed)
			: null;
	}

	/** @param list<string> $allowed */
	private function fromCollectionUrl(string $url, array $allowed): ?MediaResult {
		if (!VariantHelper::isHttpsUrlOnDomain($url, self::COLLECTION_HOSTS)) {
			return null;
		}
		$collection = $this->http->getJson($url);
		return $collection === null ? null : $this->fromStreams($collection, $allowed);
	}

	/**
	 * Beste direkte Datei des Hauptstreams, sonst dessen HLS-Manifest.
	 *
	 * @param array<mixed> $collection
	 * @param list<string> $allowed
	 */
	private function fromStreams(array $collection, array $allowed): ?MediaResult {
		if (($collection['meta']['isLive'] ?? false) === true) {
			return null;
		}
		foreach (is_array($collection['streams'] ?? null) ? $collection['streams'] : [] as $stream) {
			if (($stream['kind'] ?? 'main') !== 'main' || !is_array($stream['media'] ?? null)) {
				continue;
			}
			$best = null;
			$bestWidth = -1;
			$hls = null;
			$kind = MediaResult::KIND_VIDEO;
			foreach ($stream['media'] as $media) {
				$url = is_array($media) ? ($media['url'] ?? null) : null;
				if (!is_string($url) || !VariantHelper::isHttpsUrlOnDomain($url, $allowed)) {
					continue;
				}
				if (str_starts_with((string) ($media['mimeType'] ?? ''), 'audio/')) {
					$kind = MediaResult::KIND_AUDIO;
				}
				if (VariantHelper::looksLikeHlsUrl($url)) {
					$hls ??= $url;
					continue;
				}
				$width = (int) ($media['maxHResolutionPx'] ?? 0);
				// HEVC spielen nicht alle Browser.
				if ($width > $bestWidth && !str_contains($url, '.hevc.')) {
					$best = $url;
					$bestWidth = $width;
				}
			}
			$url = $best ?? $hls;
			if ($url !== null) {
				return MediaResult::single($kind, VariantHelper::deliveryForUrl($url), $url);
			}
		}
		return null;
	}

	/** @param list<string> $allowed */
	private function fromWdr(string $json, array $allowed): ?MediaResult {
		$data = json_decode($json, true);
		$resource = is_array($data) ? ($data['mediaResource']['dflt'] ?? null) : null;
		if (!is_array($resource)) {
			return null;
		}
		foreach (['videoURL' => MediaResult::KIND_VIDEO, 'audioURL' => MediaResult::KIND_AUDIO] as $key => $kind) {
			$url = $resource[$key] ?? null;
			if (!is_string($url)) {
				continue;
			}
			$url = str_starts_with($url, '//') ? 'https:' . $url : $url;
			if (VariantHelper::isHttpsUrlOnDomain($url, $allowed)) {
				return MediaResult::single($kind, VariantHelper::deliveryForUrl($url), $url);
			}
		}
		return null;
	}
}
