<?php

declare(strict_types=1);

namespace Merlin\Core\Extraction\Media\Provider;

use Merlin\Core\Extraction\Media\MediaContext;
use Merlin\Core\Extraction\Media\MediaHttpClient;
use Merlin\Core\Extraction\Media\MediaResult;
use Merlin\Core\Extraction\Media\MediaSourceProviderInterface;
use Merlin\Core\Extraction\Media\VariantHelper;

/**
 * type="srgssr": Audio/Video der SRG (srf.ch) über deren Integration Layer
 * (il.srgssr.ch/…/mediaComposition/byUrn/{urn}).
 *
 * Die URN steht in der URL (Play-Seiten, ?urn=…) oder im Player-Widget des
 * Artikels (data-asset="{"urn":"urn:srf:video:…"}"). Gesperrte Beiträge
 * (z. B. nur in der Schweiz abrufbar) und DRM-Streams bleiben ohne Player.
 */
class SrgSsrProvider implements MediaSourceProviderInterface {
	private const API = 'https://il.srgssr.ch/integrationlayer/2.1/mediaComposition/byUrn/';

	private const URN = 'urn:(?:srf|rts|rsi|rtr|swi):(?:video|audio):[A-Za-z0-9-]+';

	/** Hier liegen die Mediendateien der SRG. */
	private const MEDIA_HOSTS = ['akamaized.net', 'akamaihd.net', 'srf.ch', 'srgssr.ch'];

	public function __construct(
		private MediaHttpClient $http,
	) {
	}

	public function type(): string {
		return 'srgssr';
	}

	public function resolvesPerRequest(): bool {
		return false;
	}

	public function resolve(MediaContext $context): ?MediaResult {
		$urn = self::findUrn($context->articleUrl, $context->rawHtml);
		if ($urn === null) {
			return null;
		}
		$json = $this->http->getJson(self::API . $urn . '.json');
		foreach (is_array($json['chapterList'] ?? null) ? $json['chapterList'] : [] as $chapter) {
			if (($chapter['urn'] ?? null) !== $urn || isset($chapter['blockReason'])) {
				continue;
			}
			$kind = ($chapter['mediaType'] ?? '') === 'AUDIO' ? MediaResult::KIND_AUDIO : MediaResult::KIND_VIDEO;
			$url = self::bestResource(is_array($chapter['resourceList'] ?? null) ? $chapter['resourceList'] : []);
			return $url === null ? null : MediaResult::single($kind, VariantHelper::deliveryForUrl($url), $url);
		}
		return null;
	}

	private static function findUrn(string $articleUrl, ?string $html): ?string {
		parse_str((string) parse_url($articleUrl, PHP_URL_QUERY), $query);
		if (is_string($query['urn'] ?? null) && preg_match('#^' . self::URN . '$#', $query['urn']) === 1) {
			return $query['urn'];
		}
		if ($html !== null && preg_match('#data-asset="\{&quot;urn&quot;:&quot;(' . self::URN . ')&quot;#', $html, $m) === 1) {
			return $m[1];
		}
		return null;
	}

	/**
	 * HLS in HD vor HLS vor direkter Datei (Audio gibt es nur als Datei).
	 *
	 * @param list<mixed> $resources
	 */
	private static function bestResource(array $resources): ?string {
		$best = null;
		$bestScore = -1;
		foreach ($resources as $resource) {
			$url = is_array($resource) ? ($resource['url'] ?? null) : null;
			if (!is_string($url) || !empty($resource['drmList'])
				|| ($resource['tokenType'] ?? 'NONE') !== 'NONE'
				|| !VariantHelper::isHttpsUrlOnDomain($url, self::MEDIA_HOSTS)) {
				continue;
			}
			$score = (VariantHelper::looksLikeHlsUrl($url) ? 2 : 0) + (($resource['quality'] ?? '') === 'HD' ? 1 : 0);
			if ($score > $bestScore) {
				$best = $url;
				$bestScore = $score;
			}
		}
		return $best;
	}
}
