<?php

declare(strict_types=1);

namespace Merlin\Core\Transfer;

/**
 * Findet ein Zitat im Artikel-HTML und gibt die Stelle so an, wie der Reader
 * Markierungen speichert (XPath relativ zum Inhalt, Offsets in
 * UTF-16-Einheiten wie im Browser, siehe frontend/src/highlight-engine.js).
 * Leerraum darf sich zwischen Zitat und Text unterscheiden.
 */
final class QuoteLocator {
	/** @var list<array{0: \Dom\Text, 1: int}> Textknoten mit ihrem Beginn in $text */
	private array $nodes = [];
	private string $text = '';
	private \Dom\Element $root;

	public function __construct(string $html) {
		$document = \Dom\HTMLDocument::createFromString(
			'<!DOCTYPE html><meta charset="utf-8"><body><div>' . $html . '</div></body>', LIBXML_NOERROR);
		$this->root = $document->body->firstElementChild;
		$this->collect($this->root);
	}

	/** @return array{startXpath: string, startOffset: int, endXpath: string, endOffset: int}|null */
	public function locate(string $quote): ?array {
		$words = preg_split('/[\s\x{00A0}]+/u', $quote, -1, PREG_SPLIT_NO_EMPTY);
		if ($words === false || $words === []) {
			return null;
		}
		$pattern = '/' . implode('[\s\x{00A0}]*', array_map(static fn (string $w) => preg_quote($w, '/'), $words)) . '/u';
		if (preg_match($pattern, $this->text, $match, PREG_OFFSET_CAPTURE) !== 1) {
			return null;
		}
		$start = $match[0][1];
		$end = $start + strlen($match[0][0]);
		[$startNode, $startBase] = $this->nodeAt($start);
		[$endNode, $endBase] = $this->nodeAt($end - 1);
		return [
			'startXpath' => $this->xpath($startNode),
			'startOffset' => self::utf16Length(substr($startNode->data, 0, $start - $startBase)),
			'endXpath' => $this->xpath($endNode),
			'endOffset' => self::utf16Length(substr($endNode->data, 0, $end - $endBase)),
		];
	}

	private function collect(\Dom\Node $node): void {
		foreach ($node->childNodes as $child) {
			if ($child instanceof \Dom\Text) {
				$this->nodes[] = [$child, strlen($this->text)];
				$this->text .= $child->data;
			} elseif ($child instanceof \Dom\Element && !in_array($child->localName, ['script', 'style'], true)) {
				$this->collect($child);
			}
		}
	}

	/** @return array{0: \Dom\Text, 1: int} */
	private function nodeAt(int $position): array {
		$found = $this->nodes[0];
		foreach ($this->nodes as $node) {
			if ($node[1] > $position) {
				break;
			}
			$found = $node;
		}
		return $found;
	}

	private function xpath(\Dom\Node $node): string {
		$parts = [];
		while ($node !== $this->root) {
			$index = 1;
			for ($sibling = $node->previousSibling; $sibling !== null; $sibling = $sibling->previousSibling) {
				if ($node instanceof \Dom\Text ? $sibling instanceof \Dom\Text
					: $sibling instanceof \Dom\Element && $sibling->localName === $node->localName) {
					$index++;
				}
			}
			array_unshift($parts, ($node instanceof \Dom\Text ? 'text()' : $node->localName) . "[{$index}]");
			$node = $node->parentNode;
		}
		return implode('/', $parts);
	}

	private static function utf16Length(string $utf8): int {
		return intdiv(strlen(mb_convert_encoding($utf8, 'UTF-16LE', 'UTF-8')), 2);
	}
}
