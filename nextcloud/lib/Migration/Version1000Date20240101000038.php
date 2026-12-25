<?php

declare(strict_types=1);

namespace OCA\Merlin\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Fügt merlin_articles die Spalte site_subscribe_url hinzu: die beim
 * Extrahieren erkannte Abo-Seite einer Plattform-Publikation (Substack,
 * beehiiv, Ghost) für die Support-Box. NULL bei allen anderen Seiten und bei
 * Artikeln, die vor der Spalte gespeichert wurden.
 */
class Version1000Date20240101000038 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if (!$schema->hasTable('merlin_articles')) {
			return null;
		}

		$table = $schema->getTable('merlin_articles');

		if (!$table->hasColumn('site_subscribe_url')) {
			$table->addColumn('site_subscribe_url', Types::STRING, [
				'notnull' => false,
				'length'  => 2048,
			]);
		}

		return $schema;
	}
}
