<?php

declare(strict_types=1);

namespace OCA\DCTIStaffTimekeepingApp\Service;

use OCA\DCTIStaffTimekeepingApp\Db\Activity;
use OCA\DCTIStaffTimekeepingApp\Db\ActivityMapper;
use Exception;
use kornrunner\Blurhash\AC;

class ActivityService {
    private ActivityMapper $mapper;

    public function __construct(ActivityMapper $mapper) {
        $this->mapper = $mapper;
    }

    /**
     *  get all activities for a given user in array format with specific properties
     *  @param string $userId
     *  @return array
     * */
    public function getActivitiesForUser(string $userId): array {
        $activities = $this->mapper->findAllForUser($userId);
        $result = [];

        foreach ($activities as $activity) {
            $result[] = [
                'id' => $activity->getId(),
                'activity' => $activity->getActivityName(),
                'staff' => $activity->getStaff(),
                'location' => $activity->getLocation(),
                'type' => $activity->getType(),
                'day' => $activity->getDay(),
                'start_time' => $activity->getStartTime(),
                'end_time' => $activity->getEndTime(),
                'duration_hours' => $activity->getDurationHours()
            ];
        }
        return $result;
    }

    /**
     * store new courses added in interface
     * this method covers both creating new activity and updating existing one based on presence of id in $data
     * @param string $userId
     * @param array $courseData - activity as array (parsed json object)
     * @return Activity 
     */
    public function saveActivity(string $userId, array $courseData): Activity {
        $activity = new Activity();

        // if id is present, we are updating existing activity, so we need to load it first
        if(isset($courseData['id']) && $courseData['id'] !== null) {
            $existingActivity = $this->findActivityForUserById($userId, (int)$courseData['id']);
            if ($existingActivity !== null) {
                $activity = $existingActivity;
            } else {
                // if activity with given id does not exist, we will create new one
                $activity = new Activity();
                $activity->setUserId($userId);
            }
        }
        else {
            // no id, creating new activity, set userId
            $activity->setUserId($userId);
        }

        $activity->setActivityName($courseData['activity_name'] ?? '');
        $activity->setType($courseData['type'] ?? '');
        $activity->setLocation($courseData['location'] ?? '');
        $activity->setStaff($courseData['staff'] ?? '');
        $activity->setDay($courseData['day'] ?? '');
        $activity->setStartTime($courseData['start_time'] ?? '');
        $activity->setEndTime($courseData['end_time'] ?? '');
        $activity->setDurationHours((float)($courseData['duration_hours'] ?? 0));

        if($activity->getId() === null) {
            return $this->mapper->insert($activity);
        }
        else {
            return $this->mapper->update($activity);
        }
    }

    /** deletion of a single activity
     * @param int $id
     * @param string $userId
     */
    public function deleteActivity(int $id, string $userId): void {
        try {
            $activityId = (int)$id;
            $activity = $this->findActivityForUserById($userId, $activityId);
            if ($activity) {
                $this->mapper->delete($activity);
            } else {
                throw new Exception("Activity not found for deletion");
            }
        } catch (Exception $e) {
            throw new Exception("Error occurred while deleting activity: " . $e->getMessage());
        }
    }

    public function deleteAllActivitiesForUser(string $userId): void {
        $this->mapper->deleteForUser($userId);
    }

    private function findActivityForUserById(string $userId, int $id): ?Activity {
        $activities = $this->mapper->findAllForUser($userId);

        foreach ($activities as $activity) {
            if ($activity->getId() === $id) {
                return $activity;
            }
        }

        return null;
    }

}