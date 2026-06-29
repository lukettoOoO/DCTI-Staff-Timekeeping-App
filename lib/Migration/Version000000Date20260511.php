<?php

declare(strict_types=1);

namespace OCA\DCTIStaffTimekeepingApp\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Adds the `week_key` column and a composite index `dctistaff_act_uid_week_index` to the `dctistaff_activities` table.
 */
class Version000000Date20260511 extends SimpleMigrationStep {
    /**
     * @param IOutput $output
     * @param Closure $schemaClosure
     * @param array $options
     * @return ISchemaWrapper
     */
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options)
    {
        /** @var ISchemaWrapper $schema */
        $schema = $schemaClosure(); // retrievs the current database schema

        if (!$schema->hasTable('dctistaff_activities')) { // check if the table already exists
            return $schema; // if not, return the schema as is
        }

        $table = $schema->getTable('dctistaff_activities'); // retrievs the table

        // add week_key column and index 
        if (!$table->hasColumn('week_key')) {
            $table->addColumn('week_key', 'string', ['length' => 32, 'notnull' => false]);
            $table->addIndex(['user_id', 'week_key'], 'dctistaff_act_uid_week_index');
        }

        return $schema;
    }
}
