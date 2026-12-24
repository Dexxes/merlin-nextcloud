<?php

declare(strict_types=1);

namespace Merlin\Core\Extraction;

/**
 * Schnappschüsse von archive.today (archive.ph, archive.is, …) bestehen nur
 * noch aus <div>/<span> mit Inline-Styles: aus jedem <p> wird ein <div>.
 * Readability packt darin jeden Textteil zwischen zwei Links in einen eigenen
 * Absatz, der Link rutscht als Zeile dazwischen, und Absätze fallen weg.
 *
 * Deshalb wird vor Readability jedes <div>, das nur Fließtext enthält, wieder
 * zu einem <p>.
 *
 * Auch die Klassen und data-Attribute der Originalseite fehlen, ihre
 * Filterregeln greifen hier also nicht. Herausgestellte Zitate werden deshalb
 * an ihrem Aussehen erkannt: ein großgesetzter Block in Anführungszeichen.
 *
 * Bildunterschriften stehen teils hinter ihrer <figure> statt darin, und der
 * Name der Bildquelle als eigener Block hinter "Foto:".
 */
class ArchiveTodayLayout {
	private const INLINE = ['a', 'abbr', 'b', 'br', 'cite', 'code', 'em', 'i', 'mark', 'q', 'small', 'span', 'strong', 'sub', 'sup', 'time', 'u'];
	private const BLOCKS = ['p', 'h2', 'h3', 'h4', 'blockquote', 'ul', 'ol', 'figure'];

	/** Ab dieser Schriftgröße (px) ist ein Text in Anführungszeichen ein herausgestelltes Zitat. */
	private const QUOTE_FONT_SIZE = 22;

	public static function isSnapshot(string $url): bool {
		$host = strtolower((string) parse_url($url, PHP_URL_HOST));
		return preg_match('/^(?:www\.)?archive\.(?:ph|is|today|li|md|vn|fo)$/', $host) === 1;
	}

	public function flatten(string $html, string $url): string {
		if (!self::isSnapshot($url)) {
			return $html;
		}

		$prev = libxml_use_internal_errors(true);
		$dom  = new \DOMDocument();
		$dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
		libxml_clear_errors();
		libxml_use_internal_errors($prev);
		$xpath = new \DOMXPath($dom);

		// Link-Icons und leere Platzhalter-<span>s innerhalb der Absätze.
		foreach (['svg[@aria-hidden="true"]', 'span[not(node())]'] as $junk) {
			foreach (iterator_to_array($xpath->query("//*[@id='CONTENT']//" . $junk)) as $node) {
				$node->parentNode->removeChild($node);
			}
		}

		$this->markPullQuotes($dom, $xpath);
		$this->repairCaptions($dom, $xpath);

		// Von innen nach außen (Dokumentreihenfolge rückwärts).
		foreach (array_reverse(iterator_to_array($xpath->query("//*[@id='CONTENT']//div[text()[normalize-space()]]"))) as $div) {
			foreach ($xpath->query('.//*', $div) as $child) {
				if (!in_array($child->nodeName, self::INLINE, true)) {
					continue 2;
				}
			}
			$p = $dom->createElement('p');
			while ($div->firstChild !== null) {
				$p->appendChild($div->firstChild);
			}
			$div->parentNode->replaceChild($p, $div);
		}

		// Leere Hüllen (Werbeplätze) entfernen und Hüllen um reine Textblöcke
		// auflösen: sonst liegen die Teile eines Artikels in getrennten
		// Containern, und Readability lässt z. B. die ersten Absätze weg.
		foreach (array_reverse(iterator_to_array($xpath->query("//*[@id='CONTENT']//div"))) as $div) {
			if (trim($div->textContent) === '' && $xpath->query('.//img|.//picture|.//video|.//audio|.//iframe', $div)->length === 0) {
				$div->parentNode->removeChild($div);
				continue;
			}
			foreach ($div->childNodes as $child) {
				if ($child instanceof \DOMElement ? !in_array($child->nodeName, self::BLOCKS, true) : trim($child->textContent) !== '') {
					continue 2;
				}
			}
			while ($div->firstChild !== null) {
				$div->parentNode->insertBefore($div->firstChild, $div);
			}
			$div->parentNode->removeChild($div);
		}

		return (string) $dom->saveHTML();
	}

	/**
	 * <div style="font-size:28px">»…«</div><div>Name, Funktion</div>
	 * wird zu <blockquote><p>…</p><cite>…</cite></blockquote>. Die Quelle
	 * steht direkt hinter dem Zitat und darf fehlen.
	 */
	private function markPullQuotes(\DOMDocument $dom, \DOMXPath $xpath): void {
		foreach (iterator_to_array($xpath->query("//*[@id='CONTENT']//div[contains(@style,'font-size')]")) as $div) {
			if ($this->fontSize($div) < self::QUOTE_FONT_SIZE
				|| preg_match('/^\s*[»«„“"].+[«»“”"]\s*$/su', $div->textContent) !== 1
				|| $xpath->query('.//div|.//p|.//h1|.//h2|.//h3|.//blockquote', $div)->length > 0) {
				continue;
			}

			$source = $div->nextSibling;
			while ($source !== null && !$source instanceof \DOMElement) {
				$source = $source->nextSibling;
			}

			$quote = $dom->createElement('blockquote');
			$text  = $quote->appendChild($dom->createElement('p'));
			while ($div->firstChild !== null) {
				$text->appendChild($div->firstChild);
			}
			if ($source !== null && $this->fontSize($source) < self::QUOTE_FONT_SIZE
				&& trim($source->textContent) !== '' && mb_strlen(trim($source->textContent)) <= 150) {
				$cite = $quote->appendChild($dom->createElement('cite'));
				$cite->appendChild($dom->createTextNode(trim($source->textContent)));
				$source->parentNode->removeChild($source);
			}
			$div->parentNode->replaceChild($quote, $div);
		}
	}

	/**
	 * <figure>…</figure><figcaption>Text<span>Foto: <div>Name</div></span></figcaption>
	 * wird zu <figure>…<figcaption>Text<span>Foto: Name</span></figcaption></figure>.
	 * Sonst trennte das Glätten der Bildunterschrift "Foto:" vom Namen.
	 */
	private function repairCaptions(\DOMDocument $dom, \DOMXPath $xpath): void {
		foreach (iterator_to_array($xpath->query("//*[@id='CONTENT']//figcaption")) as $caption) {
			foreach (iterator_to_array($xpath->query('.//span[text()[normalize-space()]][div]', $caption)) as $span) {
				$label = trim((string) $xpath->evaluate('string(text()[normalize-space()][1])', $span));
				if (!str_ends_with($label, ':')) {
					continue;
				}
				foreach (iterator_to_array($xpath->query('div', $span)) as $div) {
					while ($div->firstChild !== null) {
						$span->insertBefore($div->firstChild, $div);
					}
					$span->removeChild($div);
				}
				foreach ($xpath->query('text()', $span) as $text) {
					$text->nodeValue = preg_replace('/\s+/u', ' ', (string) $text->nodeValue);
				}
			}

			$figure = $caption->previousSibling;
			while ($figure !== null && !$figure instanceof \DOMElement) {
				$figure = $figure->previousSibling;
			}
			if ($figure?->nodeName === 'figure' && $xpath->query('.//figcaption', $figure)->length === 0) {
				$figure->appendChild($caption);
			}
		}
	}

	private function fontSize(\DOMElement $element): int {
		return preg_match('/(?<![-\w])font-size:\s*(\d+)px/', $element->getAttribute('style'), $m) === 1 ? (int) $m[1] : 0;
	}
}
