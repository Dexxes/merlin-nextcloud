<?php

declare(strict_types=1);

namespace Merlin\Core\Extraction;

/**
 * TYPO3 setzt einen Artikel aus Inhaltselementen zusammen: je Abschnitt ein
 * eigenes <article> mit mehreren Hüllen-<div>s (z. B. kontextwochenzeitung.de).
 * Readability behält davon nur den Abschnitt mit den meisten Punkten, der Rest
 * des Textes und dessen Bilder fehlen.
 *
 * Deshalb werden vor Readability diese Hüllen aufgelöst, sodass Absätze,
 * Zwischenüberschriften und <figure>s direkt im Artikeltext stehen. Der
 * Vorspann steht außerhalb davon und kommt an den Anfang.
 */
class Typo3Layout {
	public function flatten(string $html): string {
		if (!str_contains($html, 'ce-bodytext') || !str_contains($html, 'articleBody')) {
			return $html;
		}

		$prev = libxml_use_internal_errors(true);
		$dom  = new \DOMDocument();
		$dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
		libxml_clear_errors();
		libxml_use_internal_errors($prev);
		$xpath = new \DOMXPath($dom);

		$bodies = iterator_to_array($xpath->query(
			"//*[@itemprop='articleBody'][count(article) > 1][article//*[contains(concat(' ', normalize-space(@class), ' '), ' ce-bodytext ')]]"
		));
		if ($bodies === []) {
			return $html;
		}

		foreach ($bodies as $body) {
			// Von innen nach außen (Dokumentreihenfolge rückwärts).
			foreach (array_reverse(iterator_to_array($xpath->query('.//article|.//div|.//header', $body))) as $element) {
				$isContentElement = $element->nodeName === 'article' && $element->parentNode === $body;
				if (!$isContentElement && preg_match('/(?:^|\s)(?:ce-\S+|frame|container)(?:\s|$)/', $element->getAttribute('class')) !== 1) {
					continue;
				}
				while ($element->firstChild !== null) {
					$element->parentNode->insertBefore($element->firstChild, $element);
				}
				$element->parentNode->removeChild($element);
			}
		}

		$teaser = $xpath->query("//p[@itemprop='description']")->item(0);
		if ($teaser !== null) {
			$bodies[0]->insertBefore($teaser, $bodies[0]->firstChild);
		}

		return (string) $dom->saveHTML();
	}
}
