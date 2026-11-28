<?php

declare(strict_types=1);

namespace OCA\DCTIStaffTimekeepingApp\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Drops the redundant `dctistaff_act_uid_index` single-column index because the
 * composite `dctistaff_act_uid_week_index` on `(user_id, week_key)` already satisfies
 * `WHERE user_id = ?` queries via leftmost-prefix indexing in MariaDB/MySQL.
 */
class Version001001Date20261127 extends SimpleMigrationStep {
	/**
	 * Updates the `dctistaff_activities` table schema non-destructively.
	 *
	 * @param IOutput $output Migration output logger
	 * @param Closure $schemaClosure Closure returning the current database schema wrapper
	 * @param array $options Migration execution options
	 * @return ISchemaWrapper Updated database schema
	 */
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options) {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		// guard against missing table if migrations are inspected out of order
		if (!$schema->hasTable('dctistaff_activities')) {
			return $schema;
		}

		$table = $schema->getTable('dctistaff_activities');

		// drop the legacy single-column index only if the composite replacement index exists,
		// ensuring this migration remains safe and idempotent across environments
		if ($table->hasIndex('dctistaff_act_uid_week_index') && $table->hasIndex('dctistaff_act_uid_index')) {
			$table->dropIndex('dctistaff_act_uid_index');
		}

		return $schema;
	}
}
