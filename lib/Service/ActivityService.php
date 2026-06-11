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
    private ?array $activityCache = null;

    public function __construct(ActivityMapper $mapper) {
        $this->mapper = $mapper;
    }

    private function getCachedActivities(string $userId): array {
        if ($this->activityCache === null) {
            $this->activityCache = $this->mapper->findAllForUser($userId);
        }
        return $this->activityCache;
    }

    /**
     *  Get all activities for a given user in array format with specific properties.
     *  This is done to convert the data between the database layer (Activity entity) and the format of data used in the frontend (Vue.js).
     *  @param string $userId
     *  @return array
     * */
    public function getActivitiesForUser(string $userId): array {
        $activities = $this->getCachedActivities($userId);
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
            if ($editScope === 'all') {
                $this->deleteOverlappingActivitiesForSlot(
                    $userId,
                    $courseData,
                    $courseData['week_key'] ?? null
                );
            } else {
                $this->assertNoTimeOverlap($userId, $courseData);
            }

            $activity = new Activity();
            $activity->setUserId($userId);
            $this->applyCourseDataToActivity($activity, $courseData, false);

            $inserted = $this->mapper->insert($activity);
            if ($this->activityCache !== null) {
                $this->activityCache[] = $inserted;
            }
            return $inserted;
        }

        if ($editScope === 'all') {
            $matchingActivities = $this->findMatchingActivitiesForUser($userId, $existingActivity);
            $savedActivity = $existingActivity;

            foreach ($matchingActivities as $matchingActivity) {
                $matchingId = $matchingActivity->getId();
                $this->deleteOverlappingActivitiesForSlot(
                    $userId,
                    $courseData,
                    $matchingActivity->getWeekKey(),
                    $matchingId !== null ? [$matchingId] : []
                );
                $this->applyCourseDataToActivity($matchingActivity, $courseData, true);
                $savedActivity = $this->mapper->update($matchingActivity);
            }

            return $savedActivity;
        }

        $existingId = $existingActivity->getId();
        $this->assertNoTimeOverlap($userId, $courseData, $existingId !== null ? [$existingId] : []);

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

    /**
     * Ensures the requested activity does not overlap with another saved activity for the same user.
     *
     * @param int[] $excludedIds
     */
    private function assertNoTimeOverlap(string $userId, array $courseData, array $excludedIds = []): void {
        $day = trim((string)($courseData['day'] ?? ''));
        $startTime = trim((string)($courseData['start_time'] ?? ''));
        $endTime = trim((string)($courseData['end_time'] ?? ''));
        $weekKey = isset($courseData['week_key']) && $courseData['week_key'] !== null
            ? trim((string)$courseData['week_key'])
            : null;

        if ($day === '' || $startTime === '' || $endTime === '') {
            return;
        }

        $requestedStart = $this->timeToMinutes($startTime);
        $requestedEnd = $this->timeToMinutes($endTime);
        if ($requestedStart === null || $requestedEnd === null || $requestedStart >= $requestedEnd) {
            return;
        }

        foreach ($this->getCachedActivities($userId) as $activity) {
            $activityId = $activity->getId();
            if ($activityId !== null && in_array($activityId, $excludedIds, true)) {
                continue;
            }

            if ($activity->getDay() !== $day) {
                continue;
            }

            $activityWeekKey = $activity->getWeekKey();
            if ($weekKey !== null && $activityWeekKey !== null && trim((string)$activityWeekKey) !== $weekKey) {
                continue;
            }

            $existingStart = $this->timeToMinutes((string)$activity->getStartTime());
            $existingEnd = $this->timeToMinutes((string)$activity->getEndTime());
            if ($existingStart === null || $existingEnd === null) {
                continue;
            }

            if ($requestedStart < $existingEnd && $requestedEnd > $existingStart) {
                throw new \InvalidArgumentException('Another activity already exists in the same time slot.');
            }
        }
    }

    private function timeToMinutes(string $time): ?int {
        if (!preg_match('/^(\d{1,2}):(\d{2})$/', trim($time), $matches)) {
            return null;
        }

        return ((int)$matches[1] * 60) + (int)$matches[2];
    }

    /**
     * Delete activities that overlap with the target slot for the given week.
     *
     * @param int[] $excludedIds
     */
    private function deleteOverlappingActivitiesForSlot(string $userId, array $courseData, ?string $targetWeekKey, array $excludedIds = []): void {
        $day = trim((string)($courseData['day'] ?? ''));
        $startTime = trim((string)($courseData['start_time'] ?? ''));
        $endTime = trim((string)($courseData['end_time'] ?? ''));

        if ($day === '' || $startTime === '' || $endTime === '') {
            return;
        }

        $requestedStart = $this->timeToMinutes($startTime);
        $requestedEnd = $this->timeToMinutes($endTime);
        if ($requestedStart === null || $requestedEnd === null || $requestedStart >= $requestedEnd) {
            return;
        }

        foreach ($this->getCachedActivities($userId) as $activity) {
            $activityId = $activity->getId();
            if ($activityId !== null && in_array($activityId, $excludedIds, true)) {
                continue;
            }

            if ($activity->getDay() !== $day) {
                continue;
            }

            $activityWeekKey = $activity->getWeekKey();
            if (!$this->weekKeysOverlap($targetWeekKey, $activityWeekKey)) {
                continue;
            }

            $existingStart = $this->timeToMinutes((string)$activity->getStartTime());
            $existingEnd = $this->timeToMinutes((string)$activity->getEndTime());
            if ($existingStart === null || $existingEnd === null) {
                continue;
            }

            if ($requestedStart < $existingEnd && $requestedEnd > $existingStart) {
                $this->mapper->delete($activity);
                if ($this->activityCache !== null) {
                    $deletedId = $activity->getId();
                    $this->activityCache = array_filter($this->activityCache, fn($a) => $a->getId() !== $deletedId);
                }
            }
        }
    }

    private function weekKeysOverlap(?string $leftWeekKey, ?string $rightWeekKey): bool {
        if ($leftWeekKey === null || trim($leftWeekKey) === '' || $rightWeekKey === null || trim($rightWeekKey) === '') {
            return true;
        }

        return trim($leftWeekKey) === trim($rightWeekKey);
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
                        if ($this->activityCache !== null) {
                            $deletedId = $matchingActivity->getId();
                            $this->activityCache = array_filter($this->activityCache, fn($a) => $a->getId() !== $deletedId);
                        }
                    }
                } else {
                    $this->mapper->delete($activity);
                    if ($this->activityCache !== null) {
                        $deletedId = $activity->getId();
                        $this->activityCache = array_filter($this->activityCache, fn($a) => $a->getId() !== $deletedId);
                    }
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
        $this->activityCache = null;
    }

    /**
     * Find a specific activity for a user by its id. 
     * This is used in the saveActivity method to check if we need to create a new activity or update an existing one.
     */
    private function findActivityForUserById(string $userId, int $id): ?Activity {
        if ($this->activityCache !== null) {
            foreach ($this->activityCache as $activity) {
                if ($activity->getId() === $id) {
                    return $activity;
                }
            }
            return null;
        }
        return $this->mapper->findByIdAndUser($id, $userId);
    }

    /**
     * Find all activities for a user that match the current editable fields of an existing activity.
     *
     * @return Activity[]
     */
    private function findMatchingActivitiesForUser(string $userId, Activity $referenceActivity): array {
        $activities = $this->getCachedActivities($userId);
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