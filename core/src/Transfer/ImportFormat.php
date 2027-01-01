<?php

declare(strict_types=1);

namespace Merlin\Core\Transfer;

interface ImportFormat extends Format {
	/** Endung der Importdatei (kann von der des Exports abweichen). */
	public function importExtension(): string;

	/** Ob die Datei zu diesem Dienst gehört; liest nur den Anfang. */
	public function detects(string $path): bool;

	/**
	 * Die Artikel der Datei in Dateireihenfolge, möglichst einzeln gelesen.
	 *
	 * @return iterable<TransferItem>
	 * @throws TransferException wenn die Datei beschädigt ist
	 */
	public function read(string $path): iterable;
}
