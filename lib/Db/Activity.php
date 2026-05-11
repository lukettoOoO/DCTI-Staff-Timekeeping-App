<?php

declare(strict_types=1);

namespace OCA\DCTIStaffTimekeepingApp\Db;

use OCP\AppFramework\Db\Entity;
/**
 * This class represents a staff activity entity in the database. Each instance corresponds to a row in the 'dctistaff_activities' table.
 */
class Activity extends Entity {
    // Nextcloud automatically maps properties to database columns based on their name 
    // and converts these names to snake_case for the database (for ex. $userId property corresponds to user_id column in the database)
    protected ?string $userId = null;
    protected ?string $activityName = null;
    protected ?string $staff = null;
    protected ?string $location = null;
    protected ?string $type = null;
    protected ?string $day = null;
    protected ?string $startTime = null;
    protected ?string $endTime = null;
    protected ?float $durationHours = null;
    protected ?int $parentActivityId = null;
    protected ?bool $isRecurrent = null;
    protected ?string $weeks = null;
    protected ?string $weekKey = null;
    protected ?string $specificMonthYear = null;

    public function __construct() { // force the data into the correct php types using addType, as Nextcloud's Entity class stores all data as strings by default
        $this->addType('userId', 'string');
        $this->addType('activityName', 'string');
        $this->addType('staff', 'string');
        $this->addType('location', 'string');
        $this->addType('type', 'string');
        $this->addType('day', 'string');
        $this->addType('startTime', 'string');
        $this->addType('endTime', 'string');
        $this->addType('durationHours', 'float');
        $this->addType('parentActivityId', 'int');
        $this->addType('isRecurrent', 'bool');
        $this->addType('weeks', 'string');
        $this->addType('weekKey', 'string');
        $this->addType('specificMonthYear', 'string');
    }

    // getters and setters are inherited from Entity and can be used directly, for ex. getUserId(), setUserId($userId), etc.
}