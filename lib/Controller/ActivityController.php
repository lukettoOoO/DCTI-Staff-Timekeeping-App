<?php

declare(strict_types=1);

namespace OCA\DCTIStaffTimekeepingApp\Controller;

use OCA\DCTIStaffTimekeepingApp\AppInfo\Application;
use OCA\DCTIStaffTimekeepingApp\Service\ActivityService;
use OCA\DCTIStaffTimekeepingApp\Util\UserIdentityHelper;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IDBConnection;
use OCP\IRequest;
use OCP\IUserSession;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;
use Psr\Log\LoggerInterface;

/**
 * API controller for activities (courses, meetings, etc.)
 * This is what interacts with the database, instead of rendering a page, this controller provides an API for receiving data from the frontend (through HTTP requests) and writing and reading to the database, returning JSON responses.
 */
class ActivityController extends Controller {
	private IUserSession $userSession;
	private ActivityService $activityService;
	private IDBConnection $dbConnection;
	private LoggerInterface $logger;
	private ILockingProvider $lockingProvider;

	/**
	 * @param string $appName
	 * @param IRequest $request - Request object that contains information about the HTTP request
	 * @param IUserSession $userSession - User session object that contains information about the current user
	 * @param ActivityService $activityService - Service that handles activity-related operations, providing CRUD operations regarding activities
	 * @param IDBConnection $dbConnection - Database connection object; provides access to the database, allows for transaction management
	 * @param LoggerInterface $logger - PSR-3 logger for internal diagnostics
	 * @param ILockingProvider $lockingProvider - Locking provider to serialize concurrent mutations per user
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		IUserSession $userSession,
		ActivityService $activityService,
		IDBConnection $dbConnection,
		LoggerInterface $logger,
		ILockingProvider $lockingProvider
	) {
		parent::__construct($appName, $request);
		$this->userSession = $userSession;
		$this->activityService = $activityService;
		$this->dbConnection = $dbConnection;
		$this->logger = $logger;
		$this->lockingProvider = $lockingProvider;
	}

	/**
	 * Executes a mutation callback under an exclusive per-user lock and database transaction.
	 * Under MariaDB READ-COMMITTED, two rapid requests (e.g. double-clicks) could otherwise both
	 * pass overlap checks concurrently; acquiring an exclusive lock serializes mutations per user.
	 *
	 * @template T
	 * @param string $userId Authenticated Nextcloud user UID
	 * @param callable(): T $callback Mutating unit of work to run inside the transaction
	 * @return T Return value from the callback
	 * @throws \RuntimeException If the lock cannot be acquired after retries (code 409)
	 */
	private function executeWithUserLockAndTransaction(string $userId, callable $callback): mixed {
		$lockKey = 'dctistafftimekeepingapp/activities/' . $userId;
		$acquired = false;

		// retry briefly in case a previous save/delete from the same user is finishing
		for ($attempt = 0; $attempt < 10; $attempt++) {
			try {
				$this->lockingProvider->acquireLock($lockKey, ILockingProvider::LOCK_EXCLUSIVE);
				$acquired = true;
				break;
			} catch (LockedException $e) {
				usleep(100000); // 100 ms backoff between lock acquisition attempts
			}
		}

		if (!$acquired) {
			throw new \RuntimeException('Another update is currently in progress. Please try again.', 409);
		}

		try {
			// drop any stale per-user cache before starting the transaction so overlap checks see fresh DB state
			$this->activityService->clearUserCache($userId);
			$this->dbConnection->beginTransaction();
			try {
				$result = $callback();
				$this->dbConnection->commit();
				return $result;
			} catch (\Throwable $e) {
				// catch \Throwable (including TypeError/Error) to guarantee rollback on any failure
				$this->dbConnection->rollBack();
				throw $e;
			}
		} finally {
			// always release the exclusive lock even if an exception was thrown
			try {
				$this->lockingProvider->releaseLock($lockKey, ILockingProvider::LOCK_EXCLUSIVE);
			} catch (\Throwable $releaseError) {
				$this->logger->warning('Failed to release activity lock: ' . $releaseError->getMessage(), [
					'app' => Application::APP_ID,
				]);
			}
		}
	}

	/**
	 * Fetches all saved activities for the currently authenticated user.
	 *
	 * @return DataResponse JSON payload containing `{ activities: [...] }` or an error message
	 */
	#[NoCSRFRequired]
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/activities')]
	public function getActivities(): DataResponse {
        // validate if the user is logged in
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new DataResponse(['error' => 'User not logged in.'], 403);
		}
        // get the user id
		$userId = $user->getUID();

        // get activities for the user
		try {
            // use the activity service to get activities for the user
			$activities = $this->activityService->getActivitiesForUser($userId);
            // return the activities in a JSON response to the frontend
			return new DataResponse(['activities' => $activities]);
        // in case of an error, return the error message with the status code 500 (internal server error)
		} catch (\Throwable $e) {
			// log full diagnostics to Nextcloud's PSR-3 logger without leaking internal details to the client
			$this->logger->error('Failed to fetch activities: ' . $e->getMessage(), [
				'app' => Application::APP_ID,
				'exception' => $e,
			]);
			return new DataResponse(['error' => 'Failed to load activities.'], 500);
		}
	}

	/**
	 * Creates or updates a single activity (or recurring series) from a JSON request body.
	 *
	 * @return DataResponse JSON payload with `{ success: true, activity_id }` or HTTP 403/409/422/500 error
	 */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/activities/save')]
	public function saveActivity(): DataResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new DataResponse(['error' => 'User not logged in.'], 403);
		}
		$userId = $user->getUID();
		// resolve a UUID-safe fallback staff name in case the frontend sends an empty staff string
		$fallbackStaff = UserIdentityHelper::resolveUserDisplayName($user);

		// parse and validate JSON input BEFORE acquiring a lock or opening a database transaction
		// so malformed/incomplete requests (HTTP 422) never leave an open transaction
		$rawBody = file_get_contents('php://input');
		if (!is_string($rawBody) || trim($rawBody) === '') {
			return new DataResponse(['error' => 'Empty request payload.'], 422);
		}

		$body = json_decode($rawBody, true);
		if (json_last_error() !== JSON_ERROR_NONE || !is_array($body)) {
			return new DataResponse(['error' => 'Invalid JSON payload.'], 422);
		}

		$activity = $body['activity'] ?? '';
		$type = $body['type'] ?? '';
		$day = $body['day'] ?? '';
		$startTime = $body['start_time'] ?? '';
		$endTime = $body['end_time'] ?? '';

		if (!$activity || !$type || !$day || !$startTime || !$endTime) {
			return new DataResponse([
				'error' => 'Missing required fields: activity, type, day, start_time, end_time',
			], 422);
		}

		$courseData = [
			'id' => $body['id'] ?? null,
			'activity_name' => $activity,
			'type' => $type,
			'location' => $body['location'] ?? '',
			'staff' => $body['staff'] ?? '',
			'day' => $day,
			'start_time' => $startTime,
			'end_time' => $endTime,
			'duration_hours' => (float)($body['duration_hours'] ?? 1),
			'week_key' => $body['week_key'] ?? null,
			'edit_scope' => $body['edit_scope'] ?? 'current',
			'parent_activity_id' => isset($body['parent_activity_id']) ? (int)$body['parent_activity_id'] : null,
		];

		// editing only the current occurrence decouples it from the recurring series
		if ($courseData['edit_scope'] === 'current') {
			$courseData['parent_activity_id'] = null;
		}

		try {
			$savedActivity = $this->executeWithUserLockAndTransaction(
				$userId,
				fn() => $this->activityService->saveActivity($userId, $courseData, $fallbackStaff)
			);

			return new DataResponse([
				'success' => true,
				'activity_id' => $savedActivity->getId(),
			]);
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['error' => $e->getMessage()], 422);
		} catch (\RuntimeException $e) {
			if ($e->getCode() === 409) {
				return new DataResponse(['error' => $e->getMessage()], 409);
			}
			$this->logger->error('Failed to save activity: ' . $e->getMessage(), [
				'app' => Application::APP_ID,
				'exception' => $e,
			]);
			return new DataResponse(['error' => 'Failed to save activity.'], 500);
		} catch (\Throwable $e) {
			$this->logger->error('Failed to save activity: ' . $e->getMessage(), [
				'app' => Application::APP_ID,
				'exception' => $e,
			]);
			return new DataResponse(['error' => 'Failed to save activity.'], 500);
		}
	}

	/**
	 * Saves a batch of activities atomically and returns their assigned database IDs.
	 *
	 * @return DataResponse JSON payload with `{ success: true, saved_ids }` or HTTP 403/409/422/500 error
	 */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/activities/save-bulk')]
	public function saveActivities(): DataResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new DataResponse(['error' => 'User not logged in!'], 403);
		}
		$userId = $user->getUID();
		$fallbackStaff = UserIdentityHelper::resolveUserDisplayName($user);

		// decode and validate the bulk JSON payload before locking or starting a DB transaction
		$rawBody = file_get_contents('php://input');
		if (!is_string($rawBody) || trim($rawBody) === '') {
			return new DataResponse(['error' => 'Empty request payload.'], 422);
		}

		$body = json_decode($rawBody, true);
		if (json_last_error() !== JSON_ERROR_NONE || !is_array($body)) {
			return new DataResponse(['error' => 'Invalid JSON payload.'], 422);
		}

		$courses = $body['courses'] ?? $body;
		if (is_string($courses)) {
			$courses = json_decode($courses, true);
			if (json_last_error() !== JSON_ERROR_NONE) {
				return new DataResponse(['error' => 'Invalid courses JSON payload.'], 422);
			}
		}
		if (!is_array($courses)) {
			return new DataResponse(['error' => 'Invalid courses payload.'], 422);
		}

		try {
			$savedIds = $this->executeWithUserLockAndTransaction($userId, function() use ($courses, $userId, $fallbackStaff): array {
				$ids = [];
				foreach ($courses as $index => $course) {
					if (!is_array($course)) {
						throw new \InvalidArgumentException('Invalid activity item in bulk payload.');
					}
					$courseData = [
						'id' => $course['id'] ?? null,
						'activity_name' => $course['activity'] ?? '',
						'type' => $course['type'] ?? '',
						'location' => $course['location'] ?? '',
						'staff' => $course['staff'] ?? '',
						'day' => $course['day'] ?? '',
						'start_time' => $course['start_time'] ?? '',
						'end_time' => $course['end_time'] ?? '',
						'duration_hours' => (float)($course['duration_hours'] ?? 1),
						'week_key' => $course['week_key'] ?? null,
						'parent_activity_id' => isset($course['parent_activity_id']) ? (int)$course['parent_activity_id'] : null,
						'edit_scope' => $course['edit_scope'] ?? 'current',
					];
					$savedActivity = $this->activityService->saveActivity($userId, $courseData, $fallbackStaff);
					$ids[$index] = $savedActivity->getId();
				}
				return $ids;
			});

			return new DataResponse(['success' => true, 'saved_ids' => $savedIds]);
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['error' => $e->getMessage()], 422);
		} catch (\RuntimeException $e) {
			if ($e->getCode() === 409) {
				return new DataResponse(['error' => $e->getMessage()], 409);
			}
			$this->logger->error('Failed to bulk save activities: ' . $e->getMessage(), [
				'app' => Application::APP_ID,
				'exception' => $e,
			]);
			return new DataResponse(['error' => 'Failed to save activities.'], 500);
		} catch (\Throwable $e) {
			$this->logger->error('Failed to bulk save activities: ' . $e->getMessage(), [
				'app' => Application::APP_ID,
				'exception' => $e,
			]);
			return new DataResponse(['error' => 'Failed to save activities.'], 500);
		}
	}

	/**
	 * Deletes a single activity or an entire recurring series by ID.
	 *
	 * @param int|string $id Database ID of the target activity
	 * @param string $scope Deletion scope: 'current' (single instance) or 'all' (entire series)
	 * @return DataResponse JSON result or HTTP 403/409/422/500 error
	 */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'DELETE', url: '/activities/delete')]
	public function deleteActivity(int|string $id, string $scope = 'current'): DataResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new DataResponse(['error' => 'User not logged in.'], 403);
		}
		$userId = $user->getUID();

		if (!in_array($scope, ['current', 'all'], true)) {
			return new DataResponse(['error' => 'Invalid deletion scope.'], 422);
		}

		try {
			// run inside user lock + transaction so multi-row series deletions stay atomic
			$this->executeWithUserLockAndTransaction($userId, function() use ($id, $userId, $scope): void {
				$this->activityService->deleteActivity((int)$id, $userId, $scope);
			});
			return new DataResponse(['success' => true]);
		} catch (\RuntimeException $e) {
			if ($e->getCode() === 409) {
				return new DataResponse(['error' => $e->getMessage()], 409);
			}
			$this->logger->error('Failed to delete activity: ' . $e->getMessage(), [
				'app' => Application::APP_ID,
				'exception' => $e,
			]);
			return new DataResponse(['error' => 'Failed to delete activity.'], 500);
		} catch (\Throwable $e) {
			$this->logger->error('Failed to delete activity: ' . $e->getMessage(), [
				'app' => Application::APP_ID,
				'exception' => $e,
			]);
			return new DataResponse(['error' => 'Failed to delete activity.'], 500);
		}
	}

	/**
	 * Deletes all activities belonging to the authenticated user (calendar reset).
	 *
	 * @return DataResponse JSON result or HTTP 403/409/500 error
	 */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'DELETE', url: '/activities/delete-all')]
	public function deleteAllActivities(): DataResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new DataResponse(['error' => 'User not logged in.'], 403);
		}
		$userId = $user->getUID();

		try {
			$this->executeWithUserLockAndTransaction($userId, function() use ($userId): void {
				$this->activityService->deleteAllActivitiesForUser($userId);
			});
			return new DataResponse(['success' => true]);
		} catch (\RuntimeException $e) {
			if ($e->getCode() === 409) {
				return new DataResponse(['error' => $e->getMessage()], 409);
			}
			$this->logger->error('Failed to reset calendar: ' . $e->getMessage(), [
				'app' => Application::APP_ID,
				'exception' => $e,
			]);
			return new DataResponse(['error' => 'Failed to reset calendar.'], 500);
		} catch (\Throwable $e) {
			$this->logger->error('Failed to reset calendar: ' . $e->getMessage(), [
				'app' => Application::APP_ID,
				'exception' => $e,
			]);
			return new DataResponse(['error' => 'Failed to reset calendar.'], 500);
		}
	}
}
