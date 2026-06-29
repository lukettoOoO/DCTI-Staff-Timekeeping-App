<?php

declare(strict_types=1);

namespace OCA\DCTIStaffTimekeepingApp\Service;

use OCA\DCTIStaffTimekeepingApp\Db\Activity;
use OCA\DCTIStaffTimekeepingApp\Db\ActivityMapper;
use Exception;

/**
 * Manages the interactions with the database through the ActivityMapper. (intermediary between controller and ActivityMapper)
 */
class ActivityService {
    private ActivityMapper $mapper;
    private ?array $activityCache = null;

    /**
     * Injecting the ActivityMapper dependency.
     * @param ActivityMapper $mapper
     */
    public function __construct(ActivityMapper $mapper) {
        $this->mapper = $mapper;
    }

    /**
     * This method is used to get all activities for a given user and store them in the cache, for efficiency.
     * @param string $userId
     * @return array
     */
    private function getCachedActivities(string $userId): array {
        if ($this->activityCache === null) { // checks if the cache is empty
            $this->activityCache = $this->mapper->findAllForUser($userId); // gets all activities for the given user from the database and stores them in the cache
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
        $activities = $this->getCachedActivities($userId); // gets all activities for the given user from the cache
        $result = []; // initializes an empty array to store the activities in the desired format

        foreach ($activities as $activity) { // iterates over each activity in the cache and creates a new array with specific properties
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

        if(isset($courseData['id']) && $courseData['id'] !== null) { // checks if the activity already exists (has an id)
            $existingActivity = $this->findActivityForUserById($userId, (int)$courseData['id']);
        }

        if ($existingActivity === null) { // if the activity does not exist, create it
            if ($editScope === 'all') { // if the edit_scope is 'all', delete all activities with the same week_key and parent_activity_id
                $this->deleteOverlappingActivitiesForSlot($userId, $courseData, $courseData['week_key'] ?? null);
            } else { // if the edit_scope is 'current', no need to delete any activities as the current one does not exist yet
                $this->assertNoTimeOverlap($userId, $courseData); // make sure that the activity does not overlap with another saved activity for the same user in the current week
            }

            $activity = new Activity(); // creates a new activity
            $activity->setUserId($userId); // sets the user id
            $this->applyCourseDataToActivity($activity, $courseData, false); // fills the activity with the data from the frontend

            $inserted = $this->mapper->insert($activity);
            if ($this->activityCache !== null) {
                $this->activityCache[] = $inserted;
            }
            return $inserted;
        }
        // editScope is 'all' or 'current' and activity exists
        if ($editScope === 'all') { // if the edit_scope is 'all', delete all activities with the same week_key and parent_activity_id
            // find all recurring instances of this activity (by parent_activity_id or matching properties)
            $matchingActivities = $this->findMatchingActivitiesForUser($userId, $existingActivity);
            $savedActivity = $existingActivity;

            foreach ($matchingActivities as $matchingActivity) {
                $matchingId = $matchingActivity->getId();
                // ensure the new time slot is clear in each specific week, excluding the current activity from the overlap check
                $this->deleteOverlappingActivitiesForSlot($userId, $courseData, $matchingActivity->getWeekKey(), $matchingId !== null ? [$matchingId] : []);
                // apply the new data but preserve the week key so it doesn't move to another week
                $this->applyCourseDataToActivity($matchingActivity, $courseData, true);
                // update each instance in the database
                $savedActivity = $this->mapper->update($matchingActivity);
            }

            return $savedActivity;
        }

        // update a single existing activity (editScope === 'current')
        $existingId = $existingActivity->getId();
        // verify that the new time does not overlap with other activities, ignoring its own old time slot
        $this->assertNoTimeOverlap($userId, $courseData, $existingId !== null ? [$existingId] : []);
        // apply new data and allow the week key to change if the user moved the activity to another week
        $this->applyCourseDataToActivity($existingActivity, $courseData, false);

        // save the updated activity to the database
        return $this->mapper->update($existingActivity);
    }

    /**
     * Copy editable fields from a request payload onto an activity entity.
     * @param array<string, mixed> $courseData - activity as array (parsed json object)
     * @param bool $preserveWeekKey - if true, the week key will not be updated
     * @return void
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

        // allow week key updates only if we are not editing an entire recurring series
        if (!$preserveWeekKey) {
            $activity->setWeekKey($courseData['week_key'] ?? null);
        }
        
        // check if parent_activity_id was explicitly provided in the request payload
        // this safely disconnects an activity from its recurring series without overwriting it if the frontend simply omitted the field
        if (array_key_exists('parent_activity_id', $courseData)) {
            $activity->setParentActivityId($courseData['parent_activity_id']);
        }
    }

    /**
     * Get all activities that overlap with the requested time slot.
     * @param string $userId
     * @param array<string, mixed> $courseData
     * @param ?string $targetWeekKey
     * @param int[] $excludedIds
     * @param bool $strictWeekCheck
     * @return Activity[]
     */
    private function getOverlappingActivities(string $userId, array $courseData, ?string $targetWeekKey, array $excludedIds = [], bool $strictWeekCheck = false): array {
        // data validation (from frontend)
        $day = trim((string)($courseData['day'] ?? ''));
        $startTime = trim((string)($courseData['start_time'] ?? ''));
        $endTime = trim((string)($courseData['end_time'] ?? ''));

        if ($day === '' || $startTime === '' || $endTime === '') {
            return [];
        }

        // converting the start and end times to minutes using the helper function timeToMinutes
        $requestedStart = $this->timeToMinutes($startTime);
        $requestedEnd = $this->timeToMinutes($endTime);
        // if the times are not valid, return empty
        if ($requestedStart === null || $requestedEnd === null || $requestedStart >= $requestedEnd) {
            return [];
        }

        $overlapping = [];
        // iterating through the cached activities of the user
        foreach ($this->getCachedActivities($userId) as $activity) {
            $activityId = $activity->getId();
            if ($activityId !== null && in_array($activityId, $excludedIds, true)) {
                continue; // skip activities that are excluded from the overlap check (e.g. the activity being updated)
            }

            // check if the activity is on the same day
            if ($activity->getDay() !== $day) {
                continue; // move to the next activity if it is not on the same day
            }

            $activityWeekKey = $activity->getWeekKey();
            if ($strictWeekCheck) {
                // strict week check for assertNoTimeOverlap
                if ($targetWeekKey !== null && $activityWeekKey !== null && trim((string)$activityWeekKey) !== $targetWeekKey) {
                    continue;
                }
            } else {
                // flexible week check for deleteOverlappingActivitiesForSlot
                if (!$this->weekKeysOverlap($targetWeekKey, $activityWeekKey)) {
                    continue;
                }
            }

            // converting the start and end times to minutes using the helper function timeToMinutes
            $existingStart = $this->timeToMinutes((string)$activity->getStartTime());
            $existingEnd = $this->timeToMinutes((string)$activity->getEndTime());
            // if the times are not valid, continue
            if ($existingStart === null || $existingEnd === null) {
                continue;
            }

            // check for time overlap (if the start time of the requested activity is before the end time of the existing activity and the end time of the requested activity is after the start time of the existing activity)
            if ($requestedStart < $existingEnd && $requestedEnd > $existingStart) {
                $overlapping[] = $activity;
            }
        }

        return $overlapping;
    }

    /**
     * Ensures the requested activity does not overlap with another saved activity for the same user.
     * @param string $userId - id of the user
     * @param array<string, mixed> $courseData - activity as array (parsed json object)
     * @param int[] $excludedIds - array of activity ids to exclude from the overlap check (this is done for editing an activity so that it isn't found that it overlaps with itself for example)
     */
    private function assertNoTimeOverlap(string $userId, array $courseData, array $excludedIds = []): void { 
        $weekKey = isset($courseData['week_key']) && $courseData['week_key'] !== null
            ? trim((string)$courseData['week_key'])
            : null;

        $overlapping = $this->getOverlappingActivities($userId, $courseData, $weekKey, $excludedIds, true);
        if (!empty($overlapping)) {
            throw new \InvalidArgumentException('Another activity already exists in the same time slot.'); //throw an exception if the activity overlaps with another activity
        }
    }

    /**
     * Convert a time string in HH:MM format to minutes since midnight.
     * @param string $time - time in HH:MM format
     * @return int|null - minutes since midnight or null if the time is invalid
     */
    private function timeToMinutes(string $time): ?int {
        // regular expression to match the time format HH:MM
        if (!preg_match('/^(\d{1,2}):(\d{2})$/', trim($time), $matches)) {
            return null; // return null if the time format is invalid
        }

        // convert hours and minutes to total minutes and return
        return ((int)$matches[1] * 60) + (int)$matches[2];
    }

    /**
     * Delete activities that overlap with the target slot for the given week.
     * @param string $userId - id of the user
     * @param array<string, mixed> $courseData - activity as array (parsed json object)
     * @param ?string $targetWeekKey - week key of the activity
     * @param int[] $excludedIds - array of activity ids to exclude from the overlap check (this is done for editing an activity so that it isn't found that it overlaps with itself for example)
     */
    private function deleteOverlappingActivitiesForSlot(string $userId, array $courseData, ?string $targetWeekKey, array $excludedIds = []): void {
        $overlapping = $this->getOverlappingActivities($userId, $courseData, $targetWeekKey, $excludedIds, false);
        
        // iterate through the overlapping activities and delete them
        foreach ($overlapping as $activity) {
            $this->mapper->delete($activity);
            // remove the activity from the cache if it exists
            if ($this->activityCache !== null) {
                $deletedId = $activity->getId();
                $this->activityCache = array_filter($this->activityCache, fn($a) => $a->getId() !== $deletedId);
            }
        }
    }

    /** 
     * Check if two week keys overlap.
     * @param ?string $leftWeekKey - left week key
     * @param ?string $rightWeekKey - right week key
     * @return bool - true if the week keys overlap, false otherwise
     */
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
                // if the scope is 'all' (for recurring activities), find all activities that match the current editable fields of an existing activity
                if ($scope === 'all') {
                    $matchingActivities = $this->findMatchingActivitiesForUser($userId, $activity);
                    foreach ($matchingActivities as $matchingActivity) {
                        $this->mapper->delete($matchingActivity);
                        // remove the activity from the cache if it exists
                        if ($this->activityCache !== null) {
                            $deletedId = $matchingActivity->getId();
                            $this->activityCache = array_filter($this->activityCache, fn($a) => $a->getId() !== $deletedId);
                        }
                    }
                // else delete only the specific activity (if scope is 'current') 
                } else {
                    $this->mapper->delete($activity);
                    // remove the activity from the cache if it exists
                    if ($this->activityCache !== null) {
                        $deletedId = $activity->getId();
                        $this->activityCache = array_filter($this->activityCache, fn($a) => $a->getId() !== $deletedId);
                    }
                }
            } else {
                // throw an exception if the activity is not found
                throw new Exception("Activity not found for deletion!");
            }
        } catch (Exception $e) {
            // throw an exception if there is an error while deleting the activity
            throw new Exception("Error occurred while deleting activity: " . $e->getMessage() . "!");
        }
    }

    /**
     * Delete all activities for a given user. This is used when user wants to delete all their activities at once from the frontend (the "Reset" button in the calendar, for ex.).
     * @param string $userId
     * @return void
     */
    public function deleteAllActivitiesForUser(string $userId): void {
        try {
            // delete all activities for the given user
            $this->mapper->deleteForUser($userId);
            // clear the cache
            $this->activityCache = null;
        } catch (Exception $e) {
            // throw an exception if there is an error while deleting all activities
            throw new Exception("Error occurred while deleting all activities: " . $e->getMessage() . "!");
        }
    }

    /**
     * Find a specific activity for a user by its id. 
     * This is used, for example, in the saveActivity method to check if we need to create a new activity or update an existing one.
     * @param string $userId
     * @param int $id
     * @return Activity|null
     */
    private function findActivityForUserById(string $userId, int $id): ?Activity {
        // if the cache is not empty, iterate through it and return the activity if found
        if ($this->activityCache !== null) {
            foreach ($this->activityCache as $activity) {
                if ($activity->getId() === $id) {
                    return $activity;
                }
            }
            return null;
        }
        // if the cache is empty, use the mapper to find the activity
        return $this->mapper->findByIdAndUser($id, $userId);
    }

    /**
     * Find all activities for a user that match the current editable fields of an existing activity.
     * This is used when the user wants to delete a recurring activity (all instances of it), by checking 
     * if there are other activities that match the current activity's editable fields.
     * @param string $userId - The id of the user.
     * @param Activity $referenceActivity - The activity to compare against.
     * @return Activity[] - An array of activities that match the reference activity.
     */
    private function findMatchingActivitiesForUser(string $userId, Activity $referenceActivity): array {
        $activities = $this->getCachedActivities($userId);
        $matchingActivities = [];

        // if the reference activity has a parent_activity_id, find all activities with the same parent_activity_id
        $refParentId = $referenceActivity->getParentActivityId();

        foreach ($activities as $activity) {
            // if the reference activity has a parent_activity_id, find all activities with the same parent_activity_id
            if ($refParentId !== null && $activity->getParentActivityId() === $refParentId) {
                $matchingActivities[] = $activity;
                continue;
            }

            // if the reference activity does not have a parent_activity_id, find all activities with the same editable fields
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
// comment