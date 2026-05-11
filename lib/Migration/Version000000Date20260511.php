<?php

declare(strict_types=1);

namespace OCA\DCTIStaffTimekeepingApp\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version000000Date20260511 extends SimpleMigrationStep {
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options)
    {
        /** @var ISchemaWrapper $schema */
        $schema = $schemaClosure();

        if (!$schema->hasTable('dctistaff_activities')) {
            return $schema;
        }

        $table = $schema->getTable('dctistaff_activities');

        if (!$table->hasColumn('week_key')) {
            $table->addColumn('week_key', 'string', ['length' => 32, 'notnull' => false]);
            $table->addIndex(['user_id', 'week_key'], 'dctistaff_act_uid_week_index');
        }

        return $schema;
    }
}
