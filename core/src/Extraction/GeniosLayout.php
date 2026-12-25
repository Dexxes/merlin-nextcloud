<?php

declare(strict_types=1);

namespace Merlin\Core\Extraction;

/**
 * Artikel aus der GENIOS eBib (bib-<bibliothek>.genios.de): Der Text steht in
 * <div id="content"> als Folge von <pre>-Blöcken (gray = Quelle und Datum,
 * boldLarge = Überschrift, bold = Vorspann, italic = Autor, text = Fließtext
 * mit Leerzeilen zwischen den Absätzen; im Fließtext teils <div class="doc-box">
 * als Infokasten und <div class="doc-image"> als Bildunterschrift ohne Bild).
 * Drumherum liegen Trefferliste und Inhaltsverzeichnis des Hefts.
 *
 * Die <pre>-Blöcke können Aufzählungen enthalten. An einem <ul> beendet der
 * HTML-Parser ein <pre> aber vorzeitig, und der Rest des Artikels ginge
 * verloren. Deshalb werden sie vor dem Einlesen zu <div data-pre>.
 *
 * Readability machte daraus einen Block in Schreibmaschinenschrift samt
 * fremden Überschriften. Deshalb wird die Seite vor allem anderen durch ein
 * schlichtes Dokument ersetzt, das nur den Artikel enthält und Titel, Autor,
 * Vorspann und Datum in den üblichen <meta>-Tags trägt.
 *
 * Wirkt nur auf HTML, das Erweiterung oder App mitschicken: Der Server selbst
 * hat keine Anmeldung bei der Bibliothek.
 */
class GeniosLayout {
	/** Hinweise des Mediums, die zwischen dem Artikeltext landen. */
	private const PROMO = '/^(Klicken Sie hier, um sich Artikel .*|Mehr erfahren|Jetzt aktivieren|Weiterlesen nach der Anzeige)$/u';

	/** Heise: Platzhalter eines Fremdinhalts, von der Überschrift bis zum Hinweis auf den Datenschutz. */
	private const HEISE_EMBED = '/<div class="sub-header[^"]*">\s*Empfohlener redaktioneller Inhalt\s*<\/div>.*?Datenschutzerklärung\./su';

	/** Heise: Anrisse anderer Artikel am Ende, bis zum Schluss des Blocks. */
	private const HEISE_TEASERS = '/<div class="sub-header[^"]*">\s*Lesen Sie auch\s*<\/div>.*?(?=<\/pre>)/su';

	/**
	 * @return ?array{html: string, source: string} null, wenn die Seite kein Genios-Artikel ist
	 */
	public function convert(string $html, string $url): ?array {
		$host = strtolower((string) parse_url($url, PHP_URL_HOST));
		if (!str_ends_with($host, '.genios.de')) {
			return null;
		}

		// Die Quelle steht im ersten grauen Block: „Heise Online, heise online vom …“.
		$heise = preg_match('/<pre class="gray">\s*heise\b/iu', $html) === 1;
		if ($heise) {
			$html = preg_replace([self::HEISE_EMBED, self::HEISE_TEASERS], '', $html) ?? $html;
		}
		$html = preg_replace(['/<pre\b/i', '/<\/pre\s*>/i'], ['<div data-pre=""', '</div>'], $html) ?? $html;

		$prev = libxml_use_internal_errors(true);
		$dom  = new \DOMDocument();
		$dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
		libxml_clear_errors();
		libxml_use_internal_errors($prev);
		$xpath = new \DOMXPath($dom);

		$content = $xpath->query("//div[@id='content'][div[@data-pre]]")->item(0);
		if (!$content instanceof \DOMElement) {
			return null;
		}

		$source = $published = $headline = $lead = $author = '';
		$kicker = '';
		$body   = [];
		foreach ($xpath->query('./div[@data-pre]', $content) as $pre) {
			$class = $pre->getAttribute('class');
			$text  = trim($pre->textContent);
			if ($text === '') {
				continue;
			}
			if ($class === 'gray') {
				// „WELTplus vom 24.12.2026, 15:13:00 / Plus“. Spätere graue Blöcke
				// sind Bildunterschriften zu Bildern, die Genios nicht mitliefert.
				if ($source === '') {
					$source = trim((string) preg_split('/\s+vom\s+|\s*\/\s*/u', $text)[0]);
					$published = $this->date($text);
				}
			} elseif ($class === 'boldLarge' && $headline === '') {
				$headline = $this->line($text);
				// Was bis hierhin Fließtext war, ist die Dachzeile. Davor steht
				// teils das Ressort („Wissenschaft/Mensch“).
				// Bei Heise ist es nur die Rubrik („Journal“).
				$kicker = $heise ? '' : $this->line(html_entity_decode(strip_tags((string) end($body)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
				$body   = [];
			} elseif ($class === 'italic' && $author === '') {
				$author = $this->line($text);
			} else {
				if ($class === 'bold' && $lead === '') {
					$lead = $this->line($text);
				}
				array_push($body, ...$this->blocks($pre));
			}
		}
		if ($headline === '' || $body === []) {
			return null;
		}
		$body = $this->withoutRepeats($body);

		$rights = $this->line((string) $xpath->evaluate("string(.//span[@class='moduleDocumentRights'])", $content));
		if ($rights !== '') {
			$body[] = '<p><em>' . $this->escape($rights) . '</em></p>';
		}

		$title = $kicker === '' ? $headline : "{$kicker}: {$headline}";
		$meta  = '';
		foreach (['og:title' => $title, 'og:description' => $lead, 'article:author' => $author, 'article:published_time' => $published] as $property => $value) {
			if ($value !== '') {
				$meta .= '<meta property="' . $property . '" content="' . $this->escape($value) . '">';
			}
		}

		return [
			'html' => '<!DOCTYPE html><html lang="de"><head><meta charset="UTF-8"><title>' . $this->escape($title) . "</title>{$meta}</head>"
				. '<body><article>' . implode("\n", $body) . '</article></body></html>',
			'source' => $source,
		];
	}

	/** @return list<string> Absätze, Zwischenüberschriften, Aufzählungen und Infokästen eines <pre>-Blocks. */
	private function blocks(\DOMElement $element, bool $inBox = false): array {
		$blocks = [];
		$raw    = '';
		foreach ($element->childNodes as $node) {
			$class = $node instanceof \DOMElement ? $node->getAttribute('class') : '';
			if ($class === 'doc-image') {
				continue;
			}
			if ($class === 'doc-box') {
				array_push($blocks, ...$this->paragraphs($raw, $inBox));
				$blocks[] = '<div class="merlin-infobox">' . implode("\n", $this->blocks($node, true)) . '</div>';
				$raw = '';
				continue;
			}
			$isList = $node->nodeName === 'ul' || $node->nodeName === 'ol';
			$isHeading = preg_match('/(^|\s)sub-header(\s|$)/', $class) === 1;
			if ($isList || $isHeading) {
				array_push($blocks, ...$this->paragraphs($raw, $inBox));
				$raw = '';
				$block = $isList ? $this->list($node) : $this->line($node->textContent);
				if ($block !== '') {
					$blocks[] = $isList ? $block : '<h2>' . $this->escape($block) . '</h2>';
				}
				continue;
			}
			// Nur Fettdruck bleibt; hervorgehobene Suchbegriffe (<em>) sind bloßer Text.
			$raw .= $node->nodeName === 'b'
				? "\x01" . $node->textContent . "\x02"
				: $node->textContent;
		}
		array_push($blocks, ...$this->paragraphs($raw, $inBox));
		return $blocks;
	}

	private function list(\DOMElement $list): string {
		$items = '';
		foreach ($list->childNodes as $item) {
			$text = $item->nodeName === 'li' ? $this->line($item->textContent) : '';
			if ($text !== '') {
				$items .= '<li>' . $this->escape($text) . '</li>';
			}
		}
		return $items === '' ? '' : "<{$list->nodeName}>{$items}</{$list->nodeName}>";
	}

	/** @return list<string> */
	private function paragraphs(string $raw, bool $inBox): array {
		$paragraphs = [];
		// Manche Zeitungen trennen Absätze nur durch einen Zeilenumbruch.
		foreach (preg_split('/\R+/u', $raw) ?: [] as $part) {
			// „Elektromobilität .“: Lücke, die ein entfernter Link hinterlässt.
			$part = trim((string) preg_replace('/(?<=\p{L}) (?=[.,](\s|$))/u', '', $part));
			if ($part === '' || preg_match(self::PROMO, $part) === 1) {
				continue;
			}
			// Zwischenüberschrift: ganz fett oder eine kurze Zeile ohne Satzzeichen am Ende.
			$bold = preg_match('/^\x01([^\x01\x02]+)\x02$/u', $part, $match) === 1;
			$short = mb_strlen($part) <= 70 && preg_match('/[.!?:;,…"“”»«)\x01\x02–-]$/u', $part) !== 1;
			if (!$inBox && ($bold || $short)) {
				$paragraphs[] = '<h2>' . $this->escape($this->line($bold ? $match[1] : $part)) . '</h2>';
				continue;
			}
			// Ohne Leerzeichen angehängter fetter Schluss: die Autorenzeile („… NameName<b>berichtet …</b>“).
			$part = preg_replace('/(\S)\x01/u', '$1 ' . "\x01", $part) ?? $part;
			$paragraphs[] = '<p>' . strtr($this->escape($part), ["\x01" => '<strong>', "\x02" => '</strong>']) . '</p>';
		}
		return $paragraphs;
	}

	/**
	 * Mehrseitige Artikel kommen teils mit doppelter Seite an. Entfernt wird eine
	 * Folge von mindestens drei Blöcken, die schon einmal genau so dastand; einzelne
	 * gleiche Absätze (Refrain, Zwischenzeile) bleiben.
	 *
	 * @param list<string> $blocks
	 * @return list<string>
	 */
	private function withoutRepeats(array $blocks): array {
		for ($i = 1; $i < count($blocks); $i++) {
			for ($first = 0; $first < $i; $first++) {
				$length = 0;
				while ($first + $length < $i && ($blocks[$i + $length] ?? null) === $blocks[$first + $length]) {
					$length++;
				}
				if ($length >= 3) {
					array_splice($blocks, $i, $length);
					$i--;
					break;
				}
			}
		}
		return $blocks;
	}

	private function date(string $text): string {
		if (preg_match('/(\d{2}\.\d{2}\.\d{4})(?:,\s*(\d{2}:\d{2}:\d{2}))?/', $text, $match) !== 1) {
			return '';
		}
		$date = \DateTimeImmutable::createFromFormat('!d.m.Y H:i:s', $match[1] . ' ' . ($match[2] ?? '00:00:00'), new \DateTimeZone('Europe/Berlin'));
		return $date === false ? '' : $date->format(\DateTimeInterface::ATOM);
	}

	private function line(string $text): string {
		return trim((string) preg_replace('/\s+/u', ' ', $text));
	}

	private function escape(string $text): string {
		return htmlspecialchars($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
	}
}
