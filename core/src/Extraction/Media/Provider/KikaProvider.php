<?php

declare(strict_types=1);

namespace Merlin\Core\Extraction\Media\Provider;

use Merlin\Core\Extraction\Media\MediaContext;
use Merlin\Core\Extraction\Media\MediaHttpClient;
use Merlin\Core\Extraction\Media\MediaResult;
use Merlin\Core\Extraction\Media\MediaSourceProviderInterface;
use Merlin\Core\Extraction\Media\VariantHelper;

/**
 * type="kika": HLS-Stream über die Video-API von kika.de
 * (www.kika.de/ackley/v1/videos/{id}/assets) – siehe
 * MediaResolverService-Docblock zur bewussten Produktentscheidung.
 *
 * Die ID ist der letzte Pfadteil einer …/videos/{id}-URL; das Seiten-HTML
 * wird nicht gebraucht.
 */
class KikaProvider implements MediaSourceProviderInterface {
	public function __construct(
		private MediaHttpClient $http,
	) {
	}

	public function type(): string {
		return 'kika';
	}

	public function resolvesPerRequest(): bool {
		return true;
	}

	public function resolve(MediaContext $context): ?MediaResult {
		$path = (string) parse_url($context->articleUrl, PHP_URL_PATH);
		if (preg_match('#/videos/([a-z0-9-]+-\d+)/?$#', $path, $m) !== 1) {
			return null;
		}
		$json = $this->http->getJson('https://www.kika.de/ackley/v1/videos/' . $m[1] . '/assets');
		foreach (is_array($json['assets'] ?? null) ? $json['assets'] : [] as $asset) {
			$url = is_array($asset) ? ($asset['url'] ?? null) : null;
			// type "auto" ist das HLS-Manifest über alle Auflösungen.
			if (is_string($url) && VariantHelper::looksLikeHlsUrl($url)
				&& VariantHelper::isHttpsUrlOnDomain($url, ['akamaized.net', 'akamaihd.net', 'kika.de'])) {
				return VariantHelper::buildHlsResult($context->kind(), [['label' => 'Standard', 'url' => $url]]);
			}
		}
		return null;
	}
}
