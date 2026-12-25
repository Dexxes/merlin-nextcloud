<?php

declare(strict_types=1);

namespace OCA\Merlin\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Neue Tabelle merlin_reminders: je Artikel höchstens eine Erinnerung, die alle
 * Geräte eines Kontos teilen. Zeitpunkte als Unix-Sekunden.
 */
class Version1000Date20240101000039 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		if ($schema->hasTable('merlin_reminders')) {
			return null;
		}
		$table = $schema->createTable('merlin_reminders');
		$table->addColumn('id', Types::INTEGER, [
			'autoincrement' => true,
			'notnull'       => true,
			'unsigned'      => true,
		]);
		$table->addColumn('user_id', Types::STRING, [
			'notnull' => true,
			'length'  => 64,
		]);
		$table->addColumn('article_id', Types::INTEGER, [
			'notnull'  => true,
			'unsigned' => true,
		]);
		$table->addColumn('remind_at', Types::BIGINT, [
			'notnull' => true,
		]);
		$table->addColumn('updated_at', Types::BIGINT, [
			'notnull' => true,
		]);
		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(['user_id', 'article_id'], 'merlin_reminder_art_uq');
		return $schema;
	}
}
