<?php

declare(strict_types=1);

namespace OCA\DCTIStaffTimekeepingApp\Db;

use OCP\AppFramework\Db\Entity;

class Activity extends Entity {
    protected ?string $userId = null;
    protected ?string $activityName = null;
    protected ?string $staff = null;
    protected ?string $location = null;
    protected ?string $type = null;
    protected ?string $day = null;
    protected ?string $startTime = null;
    protected ?string $endTime = null;
    protected ?float $durationHours = null;

    public function __construct() {
        $this->addType('userId', 'string');
        $this->addType('activityName', 'string');
        $this->addType('staff', 'string');
        $this->addType('location', 'string');
        $this->addType('type', 'string');
        $this->addType('day', 'string');
        $this->addType('startTime', 'string');
        $this->addType('endTime', 'string');
        $this->addType('durationHours', 'float');
    }
}