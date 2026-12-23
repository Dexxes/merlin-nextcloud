<?php

declare(strict_types=1);

namespace Merlin\Core\Extraction;

/**
 * Seiten im E-Mail-Layout (Newsletter-Archive u. Ä.) bestehen aus vielen
 * verschachtelten Layout-Tabellen (role="presentation"). Readability hält eine
 * davon für den Artikel und wirft den Rest weg. flatten() setzt deshalb vor
 * Readability alle Textblöcke dieser Tabellen in Dokumentreihenfolge zu einem
 * <article> zusammen. Seiten ohne dieses Layout bleiben unverändert.
 *
 * Werbung, Teaser u. Ä. entfernen wie gewohnt die <pre-filter> der Domain, die
 * vorher laufen.
 */
final class EmailLayout {
	/** Ab so vielen Layout-Tabellen gilt eine Seite als E-Mail-Layout ... */
	private const MIN_TABLES = 10;
	/** ... wenn in ihnen auch so viel Absatztext steht ... */
	private const MIN_TEXT = 1000;
	/** ... und dieser Anteil am Absatztext der ganzen Seite. */
	private const MIN_SHARE = 0.8;
	/** Bilder bis zu dieser Kantenlänge sind Icons oder Autorenfotos. */
	private const ICON_SIZE = 64;

	private const LAYOUT_TABLE = 'table[@role="presentation"]';
	/** Werden als Ganzes übernommen. */
	private const BLOCKS = ['p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'blockquote', 'figure', 'pre', 'hr'];

	public function flatten(string $html): string {
		if (substr_count($html, 'presentation') < self::MIN_TABLES) {
			return $html;
		}

		$prev = libxml_use_internal_errors(true);
		$dom  = new \DOMDocument('1.0', 'UTF-8');
		$dom->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
		libxml_clear_errors();
		libxml_use_internal_errors($prev);
		$xpath = new \DOMXPath($dom);
		$body  = $dom->getElementsByTagName('body')->item(0);

		if ($body === null || !$this->isEmailLayout($xpath)) {
			return $html;
		}

		$article = $dom->createElement('article');
		$outermost = '//' . self::LAYOUT_TABLE . '[not(ancestor::' . self::LAYOUT_TABLE . ')]';
		foreach (iterator_to_array($xpath->query($outermost)) as $table) {
			$this->collect($table, $article);
		}

		while ($body->firstChild !== null) {
			$body->removeChild($body->firstChild);
		}
		$body->appendChild($article);

		$out = (string) $dom->saveHTML();
		return substr($out, (int) strpos($out, '<html'));
	}

	private function isEmailLayout(\DOMXPath $xpath): bool {
		if ($xpath->query('//' . self::LAYOUT_TABLE)->length < self::MIN_TABLES) {
			return false;
		}
		$inside = 0;
		$total  = 0;
		foreach ($xpath->query('//p[not(ancestor::nav or ancestor::header or ancestor::footer or ancestor::aside)]') as $p) {
			$length = mb_strlen(trim($p->textContent));
			$total += $length;
			if ($xpath->query('ancestor::' . self::LAYOUT_TABLE, $p)->length > 0) {
				$inside += $length;
			}
		}
		return $inside >= self::MIN_TEXT && $inside >= $total * self::MIN_SHARE;
	}

	private function collect(\DOMElement $node, \DOMElement $article): void {
		foreach (iterator_to_array($node->childNodes) as $child) {
			if (!$child instanceof \DOMElement) {
				continue;
			}
			$tag = strtolower($child->nodeName);
			if ($tag === 'img') {
				if (!$this->isIcon($child)) {
					$article->appendChild($child);
				}
			} elseif (in_array($tag, self::BLOCKS, true) || $this->isDataTable($child)) {
				$article->appendChild($child);
			} elseif ($this->isTextCell($child)) {
				$this->appendTextCell($child, $article);
			} else {
				$this->collect($child, $article);
			}
		}
	}

	private function isDataTable(\DOMElement $el): bool {
		return strtolower($el->nodeName) === 'table' && $el->getAttribute('role') !== 'presentation'
			&& $el->getElementsByTagName('th')->length > 0;
	}

	/** Zelle oder Kasten, in dem direkt Text steht (kein Block darunter). */
	private function isTextCell(\DOMElement $el): bool {
		if (!in_array(strtolower($el->nodeName), ['td', 'div'], true) || trim($el->textContent, " \t\r\n\u{00A0}") === '') {
			return false;
		}
		foreach ([...self::BLOCKS, 'table', 'div'] as $tag) {
			if ($el->getElementsByTagName($tag)->length > 0) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Lose Zelle als Absatz bzw. (class mit "title"/"headline") als Überschrift.
	 * Zellen, die nur aus einem Link (Button) oder einer Nummer bestehen,
	 * entfallen.
	 */
	private function appendTextCell(\DOMElement $cell, \DOMElement $article): void {
		$text      = trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $cell->textContent));
		$linkText  = '';
		foreach ($cell->getElementsByTagName('a') as $a) {
			$linkText .= $a->textContent;
		}
		$linkText = trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $linkText));
		if ($linkText === $text || preg_match('/^\d+\.?$/', $text) === 1) {
			return;
		}

		$heading = preg_match('/title|headline/i', $cell->getAttribute('class')) === 1;
		$block   = $cell->ownerDocument->createElement($heading ? 'h2' : 'p');
		while ($cell->firstChild !== null) {
			$block->appendChild($cell->firstChild);
		}
		$article->appendChild($block);
	}

	private function isIcon(\DOMElement $img): bool {
		foreach (['width', 'height'] as $side) {
			$size = (int) $img->getAttribute($side);
			if ($size > 0 && $size <= self::ICON_SIZE) {
				return true;
			}
		}
		return false;
	}
}
