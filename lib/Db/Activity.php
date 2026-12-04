<?php

declare(strict_types=1);

namespace OCA\DCTIStaffTimekeepingApp\Db;

use OCP\AppFramework\Db\Entity;

/**
 * This class represents a staff activity entity in the database. Each instance corresponds to a row in the 'dctistaff_activities' table.
 *
 * @method ?string getUserId()
 * @method void setUserId(?string $userId)
 * @method ?string getActivityName()
 * @method void setActivityName(?string $activityName)
 * @method ?string getStaff()
 * @method void setStaff(?string $staff)
 * @method ?string getLocation()
 * @method void setLocation(?string $location)
 * @method ?string getType()
 * @method void setType(?string $type)
 * @method ?string getDay()
 * @method void setDay(?string $day)
 * @method ?string getStartTime()
 * @method void setStartTime(?string $startTime)
 * @method ?string getEndTime()
 * @method void setEndTime(?string $endTime)
 * @method ?float getDurationHours()
 * @method void setDurationHours(?float $durationHours)
 * @method ?int getParentActivityId()
 * @method void setParentActivityId(?int $parentActivityId)
 * @method ?string getWeekKey()
 * @method void setWeekKey(?string $weekKey)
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
	protected ?string $weekKey = null;

	/**
	 * Forces the data into the correct PHP types using addType, as Nextcloud's Entity class stores all data as strings by default.
	 */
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
		$this->addType('parentActivityId', 'integer');
		$this->addType('weekKey', 'string');
	}

	// getters and setters are inherited from Entity and can be used directly, for ex. getUserId(), setUserId($userId), etc. since this uses ORM
}
