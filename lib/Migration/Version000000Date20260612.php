<?php

declare(strict_types=1);

namespace OCA\DCTIStaffTimekeepingApp\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * This migration drops the deprecated columns from the database.
 */
class Version000000Date20260612 extends SimpleMigrationStep {
    /**
     * Drops the deprecated columns `is_recurrent`, `weeks`, and `specific_month_year`.
     *
     * @param IOutput $output
     * @param Closure $schemaClosure The closure to retrieve the database schema
     * @param array $options
     * @return ISchemaWrapper
     */
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options)
    {
        /** @var ISchemaWrapper $schema */
        $schema = $schemaClosure();

        if (!$schema->hasTable('dctistaff_activities')) {
            return $schema;
        }

        $table = $schema->getTable('dctistaff_activities');

        if ($table->hasColumn('is_recurrent')) {
            $table->dropColumn('is_recurrent');
        }

        if ($table->hasColumn('weeks')) {
            $table->dropColumn('weeks');
        }

        if ($table->hasColumn('specific_month_year')) {
            $table->dropColumn('specific_month_year');
        }

        return $schema;
    }
}
