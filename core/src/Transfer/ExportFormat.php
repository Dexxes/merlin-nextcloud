<?php

declare(strict_types=1);

namespace Merlin\Core\Transfer;

interface ExportFormat extends Format {
	public function contentType(): string;

	/**
	 * Schreibt die Datei stückweise über $out, damit auch große Bestände
	 * durchlaufen.
	 *
	 * @param iterable<TransferItem> $items
	 * @param callable(string): void $out
	 */
	public function write(iterable $items, callable $out): void;
}
