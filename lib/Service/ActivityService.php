<?php

declare(strict_types=1);

namespace OCA\DCTIStaffTimekeepingApp\Service;

use OCA\DCTIStaffTimekeepingApp\Db\Activity;
use OCA\DCTIStaffTimekeepingApp\Db\ActivityMapper;
use OCA\DCTIStaffTimekeepingApp\Util\UserIdentityHelper;
use Exception;

/**
 * Manages the interactions with the database through the ActivityMapper. (intermediary between controller and ActivityMapper)
 */
class ActivityService {
	// weekday names stored in the database and matched by Excel exporters
	private const VALID_DAYS = [
		'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday',
	];

	// allowed activity categories/sub-types (including legacy cap. A II / B / C values)
	private const VALID_TYPES = [
		'Curs',
		'Seminar',
		'Laborator',
		'Proiect',
		'Îndrumare doctoranzi',
		'Consultații',
		'Evaluare',
		'Pregătire pentru activitatea didactică',
		'Documentare pentru cercetare',
		'Documentare oportunități de finanțare proiecte',
		'Elaborare de cercetare',
		'Proiecte de cercetare',
		'Implicare neremunerată în problematica societății',
		'Gestiune cooperări internaționale',
		'Alte activități',
		'cap. A II',
		'cap. B',
		'cap. C',
		'Deplasare internă',
		'Deplasare externă',
		'Nu se aplică',
		'Concediu de odihnă',
		'Concediu medical',
		'Concediu fără salariu',
		'Concediu creștere copil',
		'Concediu de maternitate',
		'Absențe nemotivate',
	];

	private ActivityMapper $mapper;
	// per-user in-memory cache keyed by user UID
	/** @var array<string, Activity[]> */
	private array $activityCache = [];

	/**
	 * Injects the ActivityMapper dependency.
	 * @param ActivityMapper $mapper Database mapper for dctistaff_activities
	 */
	public function __construct(ActivityMapper $mapper) {
		$this->mapper = $mapper;
	}

	/**
	 * Clears the in-memory activity cache for a given user.
	 * Called before transactional mutations so overlap checks read the latest database state.
	 *
	 * @param string $userId Nextcloud user UID
	 */
	public function clearUserCache(string $userId): void {
		unset($this->activityCache[$userId]);
	}

	/**
	 * Retrieves all activities for a user from the per-user cache, querying the DB on cache miss.
	 *
	 * @param string $userId Nextcloud user UID
	 * @return Activity[]
	 */
	private function getCachedActivities(string $userId): array {
		if (!array_key_exists($userId, $this->activityCache)) {
			$this->activityCache[$userId] = $this->mapper->findAllForUser($userId);
		}
		return $this->activityCache[$userId];
	}

	/**
	 * Removes a deleted activity ID from the user's in-memory cache if currently populated.
	 *
	 * @param string $userId Nextcloud user UID
	 * @param int|null $activityId Database row ID to evict
	 */
	private function removeFromUserCache(string $userId, ?int $activityId): void {
		if ($activityId === null || !array_key_exists($userId, $this->activityCache)) {
			return;
		}
		// Re-index with array_values() after filtering so sequential iteration stays clean
		$this->activityCache[$userId] = array_values(array_filter(
			$this->activityCache[$userId],
			static fn(Activity $a): bool => $a->getId() !== $activityId
		));
	}

	/**
	 * Validates and normalizes incoming activity fields before persistence.
	 * Enforces MariaDB strict-mode column limits (255 UTF-8 chars), AD UUID filtering on `staff`,
	 * valid weekday/type enums, 08:00-22:00 hourly bounds, and server-side duration calculation.
	 *
	 * @param array<string, mixed> $courseData Raw activity payload from controller
	 * @param string|null $fallbackStaff Sanitized display name used if `staff` is empty or a UUID
	 * @return array<string, mixed> Normalized payload ready to hydrate an Activity entity
	 * @throws \InvalidArgumentException On any validation failure (maps to HTTP 422)
	 */
	private function validateAndNormalizeCourseData(array $courseData, ?string $fallbackStaff = null): array {
		// validate required activity title and enforce VARCHAR(255) column length
		$activityName = trim((string)($courseData['activity_name'] ?? ''));
		if ($activityName === '') {
			throw new \InvalidArgumentException('Activity name is required.');
		}
		if (mb_strlen($activityName, 'UTF-8') > 255) {
			throw new \InvalidArgumentException('Activity name must not exceed 255 characters.');
		}

		// validate activity type against the whitelist supported by Annex & Monthly Timesheet exporters
		$type = trim((string)($courseData['type'] ?? ''));
		if ($type === '' || !in_array($type, self::VALID_TYPES, true)) {
			throw new \InvalidArgumentException('Invalid activity type.');
		}

		// validate optional room/location length against VARCHAR(255)
		$location = trim((string)($courseData['location'] ?? ''));
		if (mb_strlen($location, 'UTF-8') > 255) {
			throw new \InvalidArgumentException('Location must not exceed 255 characters.');
		}

		// Ensure an AD/LDAP UUID is never persisted as the staff member's readable name
		$rawStaff = trim((string)($courseData['staff'] ?? ''));
		$safeFallback = ($fallbackStaff !== null && trim($fallbackStaff) !== '' && !UserIdentityHelper::isUuid($fallbackStaff))
			? trim($fallbackStaff)
			: 'Unassigned';
		if ($rawStaff === '' || UserIdentityHelper::isUuid($rawStaff)) {
			$staff = $safeFallback;
		} else {
			$staff = $rawStaff;
		}
		if (mb_strlen($staff, 'UTF-8') > 255) {
			throw new \InvalidArgumentException('Staff name must not exceed 255 characters.');
		}

		$day = trim((string)($courseData['day'] ?? ''));
		if (!in_array($day, self::VALID_DAYS, true)) {
			throw new \InvalidArgumentException('Invalid day of week.');
		}

		// parse start/end times and enforce strict chronological ordering (start < end)
		$startMinutes = $this->parseValidatedSlotTime((string)($courseData['start_time'] ?? ''), 'start_time');
		$endMinutes = $this->parseValidatedSlotTime((string)($courseData['end_time'] ?? ''), 'end_time');
		if ($startMinutes >= $endMinutes) {
			throw new \InvalidArgumentException('End time must be after start time.');
		}

		$startHour = intdiv($startMinutes, 60);
		$endHour = intdiv($endMinutes, 60);
		if ($startHour < 8 || $startHour > 21 || $endHour < 9 || $endHour > 22) {
			throw new \InvalidArgumentException('Activity hours must be between 08:00 and 22:00.');
		}

		// normalize times to zero-padded HH:00 and compute duration server-side (never trust client duration)
		$normalizedStart = sprintf('%02d:00', $startHour);
		$normalizedEnd = sprintf('%02d:00', $endHour);
		$durationHours = ($endMinutes - $startMinutes) / 60.0;

		// validate optional week_key format (YYYY-M-W) and VARCHAR(32) column limit
		$weekKey = null;
		if (isset($courseData['week_key']) && $courseData['week_key'] !== null) {
			$rawWeekKey = trim((string)$courseData['week_key']);
			if ($rawWeekKey !== '') {
				if (strlen($rawWeekKey) > 32 || preg_match('/^\d{4}-(1[0-2]|[1-9])-\d{1,2}$/', $rawWeekKey) !== 1) {
					throw new \InvalidArgumentException('Invalid week_key format.');
				}
				$weekKey = $rawWeekKey;
			}
		}

		$editScope = trim((string)($courseData['edit_scope'] ?? 'current'));
		if (!in_array($editScope, ['current', 'all'], true)) {
			throw new \InvalidArgumentException('Invalid edit_scope value.');
		}

		$normalized = [
			'id' => isset($courseData['id']) && $courseData['id'] !== null && $courseData['id'] !== '' ? (int)$courseData['id'] : null,
			'activity_name' => $activityName,
			'type' => $type,
			'location' => $location,
			'staff' => $staff,
			'day' => $day,
			'start_time' => $normalizedStart,
			'end_time' => $normalizedEnd,
			'duration_hours' => $durationHours,
			'week_key' => $weekKey,
			'edit_scope' => $editScope,
		];

		// preserve explicit null/int parent_activity_id only when supplied in the payload
		if (array_key_exists('parent_activity_id', $courseData)) {
			$rawParent = $courseData['parent_activity_id'];
			$normalized['parent_activity_id'] = ($rawParent !== null && $rawParent !== '') ? (int)$rawParent : null;
		}

		return $normalized;
	}

	/**
	 * Parses an hourly slot time string (`HH:00` or `H:00`) into minutes since midnight.
	 *
	 * @param string $time Time string to validate
	 * @param string $fieldName Field label used in validation errors
	 * @return int Minutes since midnight
	 * @throws \InvalidArgumentException If format or 08:00-22:00 range is invalid
	 */
	private function parseValidatedSlotTime(string $time, string $fieldName): int {
		if (preg_match('/^(\d{1,2}):00$/', trim($time), $matches) !== 1) {
			throw new \InvalidArgumentException("Invalid {$fieldName} format. Expected HH:00.");
		}
		$hour = (int)$matches[1];
		if ($hour < 8 || $hour > 22) {
			throw new \InvalidArgumentException("{$fieldName} must be between 08:00 and 22:00.");
		}
		return $hour * 60;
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
	 * @param array<string, mixed> $courseData - activity as array (parsed json object)
	 * @return Activity
	 */
	public function saveActivity(string $userId, array $courseData, ?string $fallbackStaff = null): Activity {
		$normalizedData = $this->validateAndNormalizeCourseData($courseData, $fallbackStaff);
		$editScope = $normalizedData['edit_scope'];
		$existingActivity = null;

		if ($normalizedData['id'] !== null) {
			$existingActivity = $this->findActivityForUserById($userId, (int)$normalizedData['id']);
		}

		if ($existingActivity === null) { // if the activity does not exist, create it
			if ($editScope === 'all') { // if the edit_scope is 'all', clear overlapping activities on that slot
				$this->deleteOverlappingActivitiesForSlot($userId, $normalizedData, $normalizedData['week_key']);
			} else { // if the edit_scope is 'current', no need to delete any activities as the current one does not exist yet
				$this->assertNoTimeOverlap($userId, $normalizedData); // make sure that the activity does not overlap with another saved activity for the same user in the current week
			}

			$activity = new Activity(); // creates a new activity
			$activity->setUserId($userId); // sets the user id
			$this->applyCourseDataToActivity($activity, $normalizedData, false); // fills the activity with the data from the frontend

			$inserted = $this->mapper->insert($activity);
			if (array_key_exists($userId, $this->activityCache)) {
				$this->activityCache[$userId][] = $inserted;
			}
			return $inserted;
		}

		// if activity exists, update it based on the edit_scope (current or all)
		if ($editScope === 'all') {
			$matchingActivities = $this->findMatchingActivitiesForUser($userId, $existingActivity);
			$refParentId = $existingActivity->getParentActivityId();

			// if moving a recurring series to a different day of week, recompute valid week_keys
			// across the series' months so partial weeks at month boundaries are updated cleanly.
			if ($refParentId !== null && $normalizedData['day'] !== $existingActivity->getDay()) {
				return $this->rescheduleSeriesAcrossDayChange(
					$userId,
					$existingActivity,
					$matchingActivities,
					$normalizedData,
					$refParentId
				);
			}

			$seriesIds = [];
			foreach ($matchingActivities as $m) {
				$mId = $m->getId();
				if ($mId !== null) {
					$seriesIds[] = $mId;
				}
			}

			$savedActivity = $existingActivity;
			foreach ($matchingActivities as $matchingActivity) {
				// ensure the new time slot is clear in each specific week, excluding instances of the same series
				$this->deleteOverlappingActivitiesForSlot($userId, $normalizedData, $matchingActivity->getWeekKey(), $seriesIds);
				// apply the new data while preserving each row's week_key
				$this->applyCourseDataToActivity($matchingActivity, $normalizedData, true);
				$savedActivity = $this->mapper->update($matchingActivity);
			}

			return $savedActivity;
		}

		// update a single existing activity (editScope === 'current')
		$existingId = $existingActivity->getId();
		// verify that the new time does not overlap with other activities, ignoring its own old time slot
		$this->assertNoTimeOverlap($userId, $normalizedData, $existingId !== null ? [$existingId] : []);
		// apply new data and allow the week key to change if the user moved the activity to another week
		$this->applyCourseDataToActivity($existingActivity, $normalizedData, false);

		return $this->mapper->update($existingActivity);
	}

	/**
	 * Rebuilds week_keys for a recurring series when moved to another day of the week,
	 * preserving full month coverage across partial boundary weeks (e.g., when a Monday
	 * falls in the previous month while Friday of the same week falls in the current month).
	 *
	 * @param string $userId Nextcloud user UID
	 * @param Activity $existingActivity Reference activity being moved
	 * @param Activity[] $matchingActivities All current instances of the recurring series
	 * @param array<string, mixed> $normalizedData Validated target activity attributes
	 * @param int $parentActivityId Shared parent_activity_id of the recurring series
	 * @return Activity Updated or inserted instance for the current week (or last saved instance)
	 */
	private function rescheduleSeriesAcrossDayChange(
		string $userId,
		Activity $existingActivity,
		array $matchingActivities,
		array $normalizedData,
		int $parentActivityId
	): Activity {
		// collect every unique (year, month) covered by the existing series and target week
		$monthSet = [];
		foreach ($matchingActivities as $instance) {
			$wk = $instance->getWeekKey();
			if ($wk !== null && preg_match('/^(\d{4})-(\d{1,2})-\d{1,2}$/', $wk, $m) === 1) {
				$ymKey = sprintf('%04d-%02d', (int)$m[1], (int)$m[2]);
				$monthSet[$ymKey] = [(int)$m[1], (int)$m[2]]; // store as [year, month]
			}
		}
		$requestedWeekKey = $normalizedData['week_key'];
		if ($requestedWeekKey !== null && preg_match('/^(\d{4})-(\d{1,2})-\d{1,2}$/', $requestedWeekKey, $m) === 1) {
			$ymKey = sprintf('%04d-%02d', (int)$m[1], (int)$m[2]);
			$monthSet[$ymKey] = [(int)$m[1], (int)$m[2]];
		}
		ksort($monthSet);

		// compute every valid destination week_key for the new weekday across those months
		$targetDay = (string)$normalizedData['day'];
		$targetWeekKeys = [];
		foreach ($monthSet as [$year, $month]) {
			foreach ($this->getValidWeekKeysForDayInMonth($year, $month, $targetDay) as $wk) {
				$targetWeekKeys[] = $wk;
			}
		}

		// fallback if series had no parseable week_keys
		if ($targetWeekKeys === []) {
			$seriesIds = array_values(array_filter(array_map(static fn(Activity $a): ?int => $a->getId(), $matchingActivities), static fn(?int $id): bool => $id !== null));
			$savedActivity = $existingActivity;
			foreach ($matchingActivities as $matchingActivity) {
				$this->deleteOverlappingActivitiesForSlot($userId, $normalizedData, $matchingActivity->getWeekKey(), $seriesIds);
				$this->applyCourseDataToActivity($matchingActivity, $normalizedData, true);
				$savedActivity = $this->mapper->update($matchingActivity);
			}
			return $savedActivity;
		}

		$seriesIds = [];
		foreach ($matchingActivities as $m) {
			$mId = $m->getId();
			if ($mId !== null) {
				$seriesIds[] = $mId;
			}
		}

		// clear unrelated activities occupying destination slots while excluding this series' own IDs
		foreach ($targetWeekKeys as $wk) {
			$this->deleteOverlappingActivitiesForSlot($userId, $normalizedData, $wk, $seriesIds);
		}

		$normalizedWithParent = $normalizedData;
		$normalizedWithParent['parent_activity_id'] = $parentActivityId;

		$savedByWeek = [];
		$existingCount = count($matchingActivities);
		$targetCount = count($targetWeekKeys);
		$reuseCount = min($existingCount, $targetCount);

		// reuse existing database rows for the first N target week_keys
		for ($i = 0; $i < $reuseCount; $i++) {
			$instance = $matchingActivities[$i];
			$rowData = $normalizedWithParent;
			$rowData['week_key'] = $targetWeekKeys[$i];
			$this->applyCourseDataToActivity($instance, $rowData, false);
			$updated = $this->mapper->update($instance);
			$savedByWeek[$targetWeekKeys[$i]] = $updated;
		}

		// insert additional rows if the new weekday has more valid occurrences than before
		for ($i = $reuseCount; $i < $targetCount; $i++) {
			$newInstance = new Activity();
			$newInstance->setUserId($userId);
			$rowData = $normalizedWithParent;
			$rowData['week_key'] = $targetWeekKeys[$i];
			$this->applyCourseDataToActivity($newInstance, $rowData, false);
			$inserted = $this->mapper->insert($newInstance);
			if (array_key_exists($userId, $this->activityCache)) {
				$this->activityCache[$userId][] = $inserted;
			}
			$savedByWeek[$targetWeekKeys[$i]] = $inserted;
		}

		// delete leftover rows if the new weekday has fewer valid occurrences than before
		for ($i = $reuseCount; $i < $existingCount; $i++) {
			$extra = $matchingActivities[$i];
			$this->mapper->delete($extra);
			$this->removeFromUserCache($userId, $extra->getId());
		}

		if ($requestedWeekKey !== null && isset($savedByWeek[$requestedWeekKey])) {
			return $savedByWeek[$requestedWeekKey];
		}

		$lastSaved = end($savedByWeek);
		return $lastSaved instanceof Activity ? $lastSaved : $existingActivity;
	}

	/**
	 * Computes valid `week_key` identifiers for a given weekday within a month,
	 * skipping dates outside the month and Romanian public holidays (fixed + Orthodox).
	 *
	 * @param int $year Target calendar year
	 * @param int $month Target calendar month (1..12)
	 * @param string $dayName Weekday name (Monday..Sunday)
	 * @return string[] List of valid week keys (e.g. `['2026-7-0', '2026-7-1', ...]`)
	 */
	private function getValidWeekKeysForDayInMonth(int $year, int $month, string $dayName): array {
		$dayIndex = array_search($dayName, self::VALID_DAYS, true);
		if ($dayIndex === false) {
			return [];
		}

		// align week boundaries to Monday..Sunday in Europe/Bucharest, matching frontend dateUtils.ts
		$tz = new \DateTimeZone('Europe/Bucharest');
		$firstDayOfMonth = new \DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month), $tz);
		$lastDayOfMonth = $firstDayOfMonth->modify('last day of this month');

		$currentStart = $firstDayOfMonth;
		if ((int)$currentStart->format('N') !== 1) {
			$currentStart = $currentStart->modify('last monday');
		}

		$holidays = $this->getDefaultHolidayMonthDays($year);
		$weekKeys = [];
		$weekIndex = 0;

		while ($currentStart <= $lastDayOfMonth) {
			$targetDate = $currentStart->modify('+' . $dayIndex . ' days');
			if ((int)$targetDate->format('n') === $month && !in_array($targetDate->format('m-d'), $holidays, true)) {
				$weekKeys[] = "{$year}-{$month}-{$weekIndex}";
			}
			$currentStart = $currentStart->modify('+7 days');
			$weekIndex++;
		}

		return $weekKeys;
	}

	/**
	 * Returns default Romanian fixed and Orthodox Easter/Pentecost `m-d` strings for a year.
	 *
	 * @param int $year Calendar year
	 * @return string[] List of `m-d` strings (e.g. `'06-01'`)
	 */
	private function getDefaultHolidayMonthDays(int $year): array {
		$holidays = ['01-01', '01-02', '01-06', '01-07', '01-24', '05-01', '06-01', '08-15', '11-30', '12-01', '12-25', '12-26'];
		// compute Julian Orthodox Easter using Gauss's Computus algorithm and shift +13 days to Gregorian
		$a = $year % 19;
		$b = $year % 4;
		$c = $year % 7;
		$d = (19 * $a + 15) % 30;
		$e = (2 * $b + 4 * $c + 6 * $d + 6) % 7;
		$f = $d + $e;
		$month = ($f <= 9) ? 3 : 4;
		$day = ($f <= 9) ? (22 + $f) : ($f - 9);
		$oe = (new \DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, $day), new \DateTimeZone('Europe/Bucharest')))->modify('+13 days');
		// include Good Friday (-2), Easter Sunday (0), Easter Monday (+1), Pentecost (+49), Whit Monday (+50)
		foreach ([-2, 0, 1, 49, 50] as $offset) {
			$holidays[] = $oe->modify(($offset >= 0 ? '+' : '') . $offset . ' days')->format('m-d');
		}
		return $holidays;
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
            $this->removeFromUserCache($userId, $activity->getId());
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
                // if the scope is 'all' (for recurring activities), find all activities in the series
                if ($scope === 'all') {
                    $matchingActivities = $this->findMatchingActivitiesForUser($userId, $activity);
                    foreach ($matchingActivities as $matchingActivity) {
                        $this->mapper->delete($matchingActivity);
                        $this->removeFromUserCache($userId, $matchingActivity->getId());
                    }
                // else delete only the specific activity (if scope is 'current') 
                } else {
                    $this->mapper->delete($activity);
                    $this->removeFromUserCache($userId, $activity->getId());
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
            // clear the user's cache
            $this->clearUserCache($userId);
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
        if (array_key_exists($userId, $this->activityCache)) {
            foreach ($this->activityCache[$userId] as $activity) {
                if ($activity->getId() === $id) {
                    return $activity;
                }
            }
            return null;
        }
        return $this->mapper->findByIdAndUser($id, $userId);
    }

    /**
     * Find all activities for a user belonging to the same recurring series.
     * Standalone or decoupled activities (parent_activity_id === null) only match themselves.
     * @param string $userId - The id of the user.
     * @param Activity $referenceActivity - The activity to compare against.
     * @return Activity[] - An array of activities that belong to the same series.
     */
    private function findMatchingActivitiesForUser(string $userId, Activity $referenceActivity): array {
        $refParentId = $referenceActivity->getParentActivityId();
        if ($refParentId === null) {
            return [$referenceActivity];
        }

        $activities = $this->getCachedActivities($userId);
        $matchingActivities = [];

        foreach ($activities as $activity) {
            if ($activity->getParentActivityId() === $refParentId) {
                $matchingActivities[] = $activity;
            }
        }

        return $matchingActivities;
    }

}