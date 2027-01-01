<?php

declare(strict_types=1);

namespace OCA\Merlin\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Lesestatistik: merlin_events (überlebt das Löschen von Artikeln, deshalb mit
 * eigenen Kopien von Seite, Medientyp und Länge) und merlin_places (vom Nutzer
 * benannte Orte).
 */
class Version1000Date20240101000043 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		$changed = false;

		if (!$schema->hasTable('merlin_events')) {
			$table = $schema->createTable('merlin_events');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('article_id', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('type', Types::STRING, ['notnull' => true, 'length' => 16]);
			$table->addColumn('occurred_at', Types::DATETIME, ['notnull' => true]);
			$table->addColumn('tz_offset', Types::INTEGER, ['notnull' => false]);
			$table->addColumn('client', Types::STRING, ['notnull' => false, 'length' => 16]);
			$table->addColumn('client_key', Types::STRING, ['notnull' => false, 'length' => 64]);
			$table->addColumn('domain', Types::STRING, ['notnull' => false, 'length' => 255]);
			$table->addColumn('media_type', Types::STRING, ['notnull' => false, 'length' => 16]);
			$table->addColumn('words_min', Types::INTEGER, ['notnull' => false]);
			$table->addColumn('paywalled', Types::SMALLINT, ['notnull' => true, 'default' => 0]);
			$table->addColumn('duration_s', Types::INTEGER, ['notnull' => false]);
			$table->addColumn('progress', Types::FLOAT, ['notnull' => false]);
			$table->addColumn('lat', Types::FLOAT, ['notnull' => false]);
			$table->addColumn('lon', Types::FLOAT, ['notnull' => false]);
			$table->addColumn('accuracy', Types::INTEGER, ['notnull' => false]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['user_id', 'occurred_at'], 'merlin_ev_user_time_idx');
			$table->addIndex(['user_id', 'article_id'], 'merlin_ev_user_art_idx');
			$table->addUniqueIndex(['user_id', 'client_key'], 'merlin_ev_key_uq');
			$changed = true;
		}

		if (!$schema->hasTable('merlin_places')) {
			$table = $schema->createTable('merlin_places');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('name', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('lat', Types::FLOAT, ['notnull' => true]);
			$table->addColumn('lon', Types::FLOAT, ['notnull' => true]);
			$table->addColumn('radius_m', Types::INTEGER, ['notnull' => true, 'default' => 150]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['user_id'], 'merlin_places_user_idx');
			$changed = true;
		}

		return $changed ? $schema : null;
	}
}
