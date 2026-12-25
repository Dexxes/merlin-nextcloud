<?php

declare(strict_types=1);

namespace OCA\Merlin\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * `inline_media_positions`: Wiedergabestand je Player mitten im Artikeltext
 * (JSON, siehe Merlin\Core\Domain\InlineMediaPositions).
 */
class Version1000Date20240101000037 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		if (!$schema->hasTable('merlin_articles')) {
			return null;
		}
		$table = $schema->getTable('merlin_articles');
		if (!$table->hasColumn('inline_media_positions')) {
			$table->addColumn('inline_media_positions', Types::TEXT, [
				'notnull' => false,
			]);
		}
		return $schema;
	}
}
