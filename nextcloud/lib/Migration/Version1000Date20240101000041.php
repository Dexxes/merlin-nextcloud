<?php

declare(strict_types=1);

namespace OCA\Merlin\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/** merlin_reports.instance: Kennung der sendenden Instanz im Briefkasten. */
class Version1000Date20240101000041 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		$table = $schema->getTable('merlin_reports');
		if ($table->hasColumn('instance')) {
			return null;
		}
		$table->addColumn('instance', Types::STRING, [
			'notnull' => false,
			'length'  => 36,
		]);
		return $schema;
	}
}
