<?php

declare(strict_types=1);

namespace OCA\DCTIStaffTimekeepingApp\Service;

use OCA\DCTIStaffTimekeepingApp\Db\Activity;
use OCA\DCTIStaffTimekeepingApp\Db\ActivityMapper;
use Exception;

/**
 * Manages the interactions with the database through the ActivityMapper. (intermediary between PageController and ActivityMapper)
 */
class ActivityService {
    private ActivityMapper $mapper;

    public function __construct(ActivityMapper $mapper) {
        $this->mapper = $mapper;
    }

    /**
     *  Get all activities for a given user in array format with specific properties.
     *  This is done to convert the data between the database layer (Activity entity) and the format of data used in the frontend (Vue.js).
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
                'duration_hours' => $activity->getDurationHours(),
                'week_key' => $activity->getWeekKey(),
                'parent_activity_id' => $activity->getParentActivityId()
            ];
        }
        return $result;
    }

    /**
     * Store new courses added in the frontend.
     * This method covers both creating new activity and updating existing one based on presence of id in $data.
     * @param string $userId
     * @param array $courseData - activity as array (parsed json object)
     * @return Activity 
     */
    public function saveActivity(string $userId, array $courseData): Activity {
        $editScope = $courseData['edit_scope'] ?? 'current';
        $existingActivity = null;

        if(isset($courseData['id']) && $courseData['id'] !== null) {
            $existingActivity = $this->findActivityForUserById($userId, (int)$courseData['id']);
        }

        if ($existingActivity === null) {
            $activity = new Activity();
            $activity->setUserId($userId);
            $this->applyCourseDataToActivity($activity, $courseData, false);

            return $this->mapper->insert($activity);
        }

        if ($editScope === 'all') {
            $matchingActivities = $this->findMatchingActivitiesForUser($userId, $existingActivity);
            $savedActivity = $existingActivity;

            foreach ($matchingActivities as $matchingActivity) {
                $this->applyCourseDataToActivity($matchingActivity, $courseData, true);
                $savedActivity = $this->mapper->update($matchingActivity);
            }

            return $savedActivity;
        }

        $this->applyCourseDataToActivity($existingActivity, $courseData, false);

        return $this->mapper->update($existingActivity);
    }

    /**
     * Copy editable fields from a request payload onto an activity entity.
     *
     * @param array<string, mixed> $courseData
     */
    private function applyCourseDataToActivity(Activity $activity, array $courseData, bool $preserveWeekKey): void {
        $activity->setActivityName($courseData['activity_name'] ?? '');
        $activity->setType($courseData['type'] ?? '');
        $activity->setLocation($courseData['location'] ?? '');
        $activity->setStaff($courseData['staff'] ?? '');
        $activity->setDay($courseData['day'] ?? '');
        $activity->setStartTime($courseData['start_time'] ?? '');
        $activity->setEndTime($courseData['end_time'] ?? '');
        $activity->setDurationHours((float)($courseData['duration_hours'] ?? 0));

        if (!$preserveWeekKey) {
            $activity->setWeekKey($courseData['week_key'] ?? null);
        }
        
        if (array_key_exists('parent_activity_id', $courseData)) {
            $activity->setParentActivityId($courseData['parent_activity_id']);
        }
    }

    /** Deletion of a single activity.
     * Verifies if the activity with the given id belongs to the user and then deletes it. If the activity is not found or does not belong to the user, an exception is thrown.
     * @param int $id
     * @param string $userId
     * @param string $scope
     */
    public function deleteActivity(int $id, string $userId, string $scope = 'current'): void {
        try {
            $activityId = (int)$id;
            $activity = $this->findActivityForUserById($userId, $activityId);
            if ($activity) {
                if ($scope === 'all') {
                    $matchingActivities = $this->findMatchingActivitiesForUser($userId, $activity);
                    foreach ($matchingActivities as $matchingActivity) {
                        $this->mapper->delete($matchingActivity);
                    }
                } else {
                    $this->mapper->delete($activity);
                }
            } else {
                throw new Exception("Activity not found for deletion!");
            }
        } catch (Exception $e) {
            throw new Exception("Error occurred while deleting activity: " . $e->getMessage() . "!");
        }
    }

    /**
     * Delete all activities for a given user. This is used when user wants to delete all their activities at once from the frontend (the "Reset" button in the calendar, for ex.).
     */
    public function deleteAllActivitiesForUser(string $userId): void {
        $this->mapper->deleteForUser($userId);
    }

    /**
     * Find a specific activity for a user by its id. 
     * This is used in the saveActivity method to check if we need to create a new activity or update an existing one.
     */
    private function findActivityForUserById(string $userId, int $id): ?Activity {
        return $this->mapper->findByIdAndUser($id, $userId);
    }

    /**
     * Find all activities for a user that match the current editable fields of an existing activity.
     *
     * @return Activity[]
     */
    private function findMatchingActivitiesForUser(string $userId, Activity $referenceActivity): array {
        $activities = $this->mapper->findAllForUser($userId);
        $matchingActivities = [];

        $refParentId = $referenceActivity->getParentActivityId();

        foreach ($activities as $activity) {
            if ($refParentId !== null && $activity->getParentActivityId() === $refParentId) {
                $matchingActivities[] = $activity;
                continue;
            }

            if ($refParentId === null) {
                if (
                    $activity->getActivityName() === $referenceActivity->getActivityName()
                    && $activity->getType() === $referenceActivity->getType()
                    && $activity->getLocation() === $referenceActivity->getLocation()
                    && $activity->getStaff() === $referenceActivity->getStaff()
                    && $activity->getDay() === $referenceActivity->getDay()
                    && $activity->getStartTime() === $referenceActivity->getStartTime()
                    && $activity->getEndTime() === $referenceActivity->getEndTime()
                    && (float)$activity->getDurationHours() === (float)$referenceActivity->getDurationHours()
                ) {
                    $matchingActivities[] = $activity;
                }
            }
        }

        return $matchingActivities;
    }

}