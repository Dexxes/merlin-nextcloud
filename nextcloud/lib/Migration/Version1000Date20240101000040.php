<?php

declare(strict_types=1);

namespace OCA\Merlin\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Neue Tabelle merlin_reports: Meldungen fehlerhaft dargestellter Artikel.
 * Ohne Melder: Meldungen sind anonym. Zeitpunkte als Unix-Sekunden.
 */
class Version1000Date20240101000040 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		if ($schema->hasTable('merlin_reports')) {
			return null;
		}
		$table = $schema->createTable('merlin_reports');
		$table->addColumn('id', Types::INTEGER, [
			'autoincrement' => true,
			'notnull'       => true,
			'unsigned'      => true,
		]);
		$table->addColumn('url', Types::STRING, [
			'notnull' => true,
			'length'  => 2048,
		]);
		$table->addColumn('note', Types::TEXT, [
			'notnull' => false,
		]);
		$table->addColumn('created_at', Types::BIGINT, [
			'notnull' => true,
		]);
		$table->addColumn('done', Types::SMALLINT, [
			'notnull' => true,
			'default' => 0,
		]);
		$table->addColumn('unsent', Types::SMALLINT, [
			'notnull' => true,
			'default' => 0,
		]);
		$table->setPrimaryKey(['id']);
		return $schema;
	}
}
