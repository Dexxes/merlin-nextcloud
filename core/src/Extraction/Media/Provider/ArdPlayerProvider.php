<?php

declare(strict_types=1);

namespace Merlin\Core\Extraction\Media\Provider;

use Merlin\Core\Extraction\Media\InlineMediaService;
use Merlin\Core\Extraction\Media\MediaContext;
use Merlin\Core\Extraction\Media\MediaResult;
use Merlin\Core\Extraction\Media\MediaSourceProviderInterface;
use Merlin\Core\Extraction\Media\VariantHelper;

/**
 * type="ard-player": ARD-/rbb-Player als Aufmacher-Medium (Player auf dem
 * Hero-Bild). xpath wählt den Player-Container, die Medien-Beschreibung wird
 * wie bei <inline type="ard-player"> gelesen, z. B. radioeins.de:
 *
 *   <source type="ard-player" kind="video"
 *           xpath="//div[contains(@class,'player video')]"
 *           host-allow="ard-mcdn.de" />
 *
 * Braucht das rohe HTML, wirkt also nur beim Speichern (siehe MediaContext).
 */
class ArdPlayerProvider implements MediaSourceProviderInterface {
	public function __construct(
		private InlineMediaService $inlineMedia,
	) {
	}

	public function type(): string {
		return 'ard-player';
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
		$xpath = new \DOMXPath($dom);

		$container = @$xpath->query($expression)?->item(0);
		if (!$container instanceof \DOMElement) {
			return null;
		}

		$allowed = VariantHelper::parseHostList($context->attribute('host-allow'));
		return $this->inlineMedia->resolveArdPlayer($container, $xpath, $context->articleUrl, $allowed);
	}
}
