<?php

declare(strict_types=1);

namespace Merlin\Core\Extraction\Media\Provider;

use Merlin\Core\Extraction\Media\MediaContext;
use Merlin\Core\Extraction\Media\MediaHttpClient;
use Merlin\Core\Extraction\Media\MediaResult;
use Merlin\Core\Extraction\Media\MediaSourceProviderInterface;
use Merlin\Core\Extraction\Media\VariantHelper;

/**
 * type="podigee": eingebetteter Podigee-Podcast-Player. xpath wählt die
 * Adresse des Embeds (auch URL-kodiert in einem configuration=-Parameter),
 * die Folge liefert Podigee als JSON unter …podigee.io/<folge>/embed.
 */
class PodigeeProvider implements MediaSourceProviderInterface {
	public function __construct(
		private MediaHttpClient $http,
	) {
	}

	public function type(): string {
		return 'podigee';
	}

	public function resolvesPerRequest(): bool {
		return false;
	}

	public function resolve(MediaContext $context): ?MediaResult {
		$expression = $context->attribute('xpath');
		if ($context->rawHtml === null || $expression === null) {
			return null;
		}

		$prev = libxml_use_internal_errors(true);
		$dom  = new \DOMDocument();
		$dom->loadHTML('<?xml version="1.0" encoding="UTF-8"?>' . $context->rawHtml, LIBXML_NOERROR | LIBXML_NOWARNING);
		libxml_clear_errors();
		libxml_use_internal_errors($prev);

		$nodes = @(new \DOMXPath($dom))->query($expression);
		if ($nodes === false) {
			return null;
		}

		foreach ($nodes as $node) {
			// Nur *.podigee.io wird angefragt, egal was im Attribut steht.
			if (preg_match('#https://([a-z0-9-]+)\.podigee\.io/([a-z0-9_-]+)#i', rawurldecode((string) $node->nodeValue), $m) !== 1) {
				continue;
			}
			$json = $this->http->getJson('https://' . $m[1] . '.podigee.io/' . $m[2] . '/embed?context=external');
			$media = $json['episode']['media'] ?? null;
			if (!is_array($media)) {
				continue;
			}
			$url = VariantHelper::firstNonEmptyString([$media['mp3'] ?? null, $media['m4a'] ?? null]);
			if ($url !== null && VariantHelper::isHttpsUrlOnDomain($url, ['podigee-cdn.net', 'podigee.io'])) {
				return MediaResult::single($context->kind(), MediaResult::DELIVERY_FILE, $url);
			}
		}

		return null;
	}
}
