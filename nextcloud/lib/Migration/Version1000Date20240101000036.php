<?php

declare(strict_types=1);

namespace OCA\Merlin\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Geräteübergreifende Wiedergabeposition von Audio und Video:
 * `media_position` in Sekunden (0 = von vorn), `media_updated_at` in
 * Epoch-Millis für Last-Write-Wins (wie scroll_progress/scroll_updated_at).
 */
class Version1000Date20240101000036 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		if (!$schema->hasTable('merlin_articles')) {
			return null;
		}
		$table = $schema->getTable('merlin_articles');
		if (!$table->hasColumn('media_position')) {
			$table->addColumn('media_position', Types::FLOAT, [
				'notnull' => false,
				'default' => 0,
			]);
		}
		if (!$table->hasColumn('media_updated_at')) {
			$table->addColumn('media_updated_at', Types::BIGINT, [
				'notnull' => false,
				'default' => 0,
				'length'  => 20,
			]);
		}
		return $schema;
	}
}
