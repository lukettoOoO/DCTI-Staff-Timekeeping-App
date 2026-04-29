<?php

declare(strict_types=1);

namespace OCA\DCTIStaffTimekeepingApp\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version000000Date20260419 extends SimpleMigrationStep {
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options)
    {
        /** @var ISchemaWrapper $schema */
        $schema = $schemaClosure();

        if(!$schema->hasTable('dctistaff_activities')) {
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

            $table->setPrimaryKey(['id']);
            $table->addIndex(['user_id'], 'dctistaff_act_uid_index');
        }

        return $schema;
    }
}