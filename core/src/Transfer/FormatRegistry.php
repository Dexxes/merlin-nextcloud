<?php

declare(strict_types=1);

namespace Merlin\Core\Transfer;

use Merlin\Core\Transfer\Format\InstapaperFormat;
use Merlin\Core\Transfer\Format\MatterFormat;
use Merlin\Core\Transfer\Format\PinboardFormat;
use Merlin\Core\Transfer\Format\RaindropFormat;
use Merlin\Core\Transfer\Format\ReadwiseFormat;
use Merlin\Core\Transfer\Format\WallabagFormat;

/** Alle Formate. Ein neuer Dienst wird nur hier eingetragen. */
final class FormatRegistry {
	/** @var array<string, Format> */
	private array $formats = [];

	public function __construct() {
		foreach ([
			new WallabagFormat(), new InstapaperFormat(), new MatterFormat(),
			new ReadwiseFormat(), new RaindropFormat(), new PinboardFormat(),
		] as $format) {
			$this->formats[$format->id()] = $format;
		}
	}

	/** @return list<array{id: string, label: string, extension: string, importExtension: ?string, import: bool, export: bool, experimental: bool}> */
	public function describe(): array {
		return array_values(array_map(static fn (Format $f): array => [
			'id' => $f->id(),
			'label' => $f->label(),
			'extension' => $f->extension(),
			'importExtension' => $f instanceof ImportFormat ? $f->importExtension() : null,
			'import' => $f instanceof ImportFormat,
			'export' => $f instanceof ExportFormat,
			'experimental' => $f instanceof ExperimentalFormat,
		], $this->formats));
	}

	public function importer(string $id): ?ImportFormat {
		$format = $this->formats[$id] ?? null;
		return $format instanceof ImportFormat ? $format : null;
	}

	public function exporter(string $id): ?ExportFormat {
		$format = $this->formats[$id] ?? null;
		return $format instanceof ExportFormat ? $format : null;
	}

	/** Das Format, zu dem die Datei passt, sonst null. */
	public function detect(string $path): ?ImportFormat {
		foreach ($this->formats as $format) {
			if ($format instanceof ImportFormat && $format->detects($path)) {
				return $format;
			}
		}
		return null;
	}
}
