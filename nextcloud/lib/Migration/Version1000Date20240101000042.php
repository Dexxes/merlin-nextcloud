<?php

declare(strict_types=1);

namespace OCA\Merlin\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/** merlin_site_shares: Freigaben von Paywall-Logins an andere Konten. */
class Version1000Date20240101000042 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		if ($schema->hasTable('merlin_site_shares')) {
			return null;
		}
		$table = $schema->createTable('merlin_site_shares');
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
		$table->addColumn('owner_user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
		$table->addColumn('domain', Types::STRING, ['notnull' => true, 'length' => 255]);
		$table->addColumn('recipient_user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
		$table->addColumn('created_at', Types::DATETIME, ['notnull' => true]);
		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(['owner_user_id', 'domain', 'recipient_user_id'], 'merlin_site_shr_uidx');
		$table->addIndex(['recipient_user_id'], 'merlin_site_shr_rcpt');
		return $schema;
	}
}
