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
 */
class ArchiveTodayLayout {
	private const INLINE = ['a', 'abbr', 'b', 'br', 'cite', 'code', 'em', 'i', 'mark', 'q', 'small', 'span', 'strong', 'sub', 'sup', 'time', 'u'];
	private const BLOCKS = ['p', 'h2', 'h3', 'h4', 'blockquote', 'ul', 'ol', 'figure'];

	public function flatten(string $html, string $url): string {
		$host = strtolower((string) parse_url($url, PHP_URL_HOST));
		if (preg_match('/^(?:www\.)?archive\.(?:ph|is|today|li|md|vn|fo)$/', $host) !== 1) {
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
}
