<?php

declare(strict_types=1);

namespace OCA\DCTIStaffTimekeepingApp\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * This migration creates the initial database table for storing staff activities.
 * Called automatically by Nextcloud when the app is installed for the first time.
 */
class Version000000Date20260419 extends SimpleMigrationStep {
    /**
     * Creates the `dctistaff_activities` table with all required fields and indexes.
     * @param IOutput $output
     * @param Closure $schemaClosure The closure to retrieve the database schema
     * @param array $options
     * @return ISchemaWrapper
     */
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options)
    {
        /** @var ISchemaWrapper $schema */
        $schema = $schemaClosure(); // get the current database schema

        if(!$schema->hasTable('dctistaff_activities')) { // Nextcloud may call migrations multiple times, so we need to check if table already exists before creating it
            $table = $schema->createTable('dctistaff_activities');
            $table->addColumn('id', 'integer', ['autoincrement' => true, 'notnull' => true]);
            $table->addColumn('user_id', 'string', ['length' => 64, 'notnull' => true]);
            $table->addColumn('activity_name', 'string', ['length' => 255, 'notnull' => true]);
            $table->addColumn('staff', 'string', ['length' => 255, 'notnull' => true]);
            $table->addColumn('location', 'string', ['length' => 255, 'notnull' => true]);
            $table->addColumn('type', 'string', ['length' => 64, 'notnull' => true]);
            $table->addColumn('day', 'string', ['length' => 16, 'notnull' => true]);
            $table->addColumn('start_time', 'string', ['length' => 16, 'notnull' => true]);
            $table->addColumn('end_time', 'string', ['length' => 16, 'notnull' => true]);
            $table->addColumn('duration_hours', 'float', ['notnull' => true]);
            $table->addColumn('parent_activity_id', 'integer', ['notnull' => false]);

            $table->setPrimaryKey(['id']);
            $table->addIndex(['user_id'], 'dctistaff_act_uid_index'); // queries are often filtered by user_id, so adding index for better performance
        }

        return $schema;
    }
}