<?php

declare(strict_types=1);

namespace OCA\DCTIStaffTimekeepingApp\Controller;

use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\IRequest;
use OCP\IUserSession;
use OCP\AppFramework\Http\DataResponse;
use OCA\DCTIStaffTimekeepingApp\Service\ActivityService;
use OCP\IDBConnection;

class ActivityController extends Controller {
	private IUserSession $userSession;
	private ActivityService $activityService;
	private IDBConnection $dbConnection;

	public function __construct(
		string $appName, 
		IRequest $request,
		IUserSession $userSession,
		ActivityService $activityService,
		IDBConnection $dbConnection
    ) {
		parent::__construct($appName, $request);
		$this->userSession = $userSession;
		$this->activityService = $activityService;
		$this->dbConnection = $dbConnection;
	}

	/**
	 * Get activities using GET request.
	 */
	#[NoCSRFRequired]
    #[NoAdminRequired]
    #[FrontpageRoute(verb: 'GET', url: '/activities')]
	public function getActivities(): DataResponse {
		$user = $this->userSession->getUser();
		if($user === null) {
			return new DataResponse(['error' => 'User not logged in.'], 403);
		}
		$userId = $user->getUID();

		try {
			$activities = $this->activityService->getActivitiesForUser($userId);
			return new DataResponse(['activities' => $activities]);
		} catch (\Exception $e) {
			return new DataResponse(['error' => $e->getMessage()], 500);
		}
	}

	/**
	 * Store or update activity from JSON body.
	 */
	#[NoCSRFRequired]
    #[NoAdminRequired]
    #[FrontpageRoute(verb: 'POST', url: '/activities/save')]
    public function saveActivity(): DataResponse {
        $user = $this->userSession->getUser();
        if($user === null) {
            return new DataResponse(['error' => 'User not logged in.'], 403);
        }
        $userId = $user->getUID();
        
        try {
            $this->dbConnection->beginTransaction();

            $rawBody = file_get_contents('php://input');
            $body = json_decode($rawBody, true) ?? [];
            
            $activity = $body['activity'] ?? '';
            $type = $body['type'] ?? '';
            $day = $body['day'] ?? '';
            $start_time = $body['start_time'] ?? '';
            $end_time = $body['end_time'] ?? '';
            
            if (!$activity || !$type || !$day || !$start_time || !$end_time) {
                return new DataResponse([
                    'error' => 'Missing required fields: activity, type, day, start_time, end_time'
                ], 422);
            }

            $courseData = [
                'id' => $body['id'] ?? null,
                'activity_name' => $activity,
                'type' => $type,
                'location' => $body['location'] ?? '',
                'staff' => $body['staff'] ?: 'Unassigned',
                'day' => $day,
                'start_time' => $start_time,
                'end_time' => $end_time,
                'duration_hours' => (float)($body['duration_hours'] ?? 1),
                'week_key' => $body['week_key'] ?? null,
                'edit_scope' => $body['edit_scope'] ?? 'current',
                'parent_activity_id' => isset($body['parent_activity_id']) ? (int)$body['parent_activity_id'] : null
            ];
            
            if ($courseData['edit_scope'] === 'current') {
                $courseData['parent_activity_id'] = null;
            }
            $savedActivity = $this->activityService->saveActivity($userId, $courseData);
            $this->dbConnection->commit();
            return new DataResponse([
                'success' => true,
                'activity_id' => $savedActivity->getId()
            ]);
        } catch (\InvalidArgumentException $e) {
            $this->dbConnection->rollBack();
            return new DataResponse(['error' => $e->getMessage()], 422);
        } catch (\Exception $e) {
            $this->dbConnection->rollBack();
            return new DataResponse(['error' => 'Failed to save activity: ' . $e->getMessage()], 500);
        }
    }

	/**
     * Saves an entire list of activities and returns their new IDs.
     */
    #[NoCSRFRequired]
    #[NoAdminRequired]
    #[FrontpageRoute(verb: 'POST', url: '/activities/save-bulk')]
    public function saveActivities(): DataResponse {
        $user = $this->userSession->getUser();
        if($user === null) {
            return new DataResponse(['error' => 'User not logged in!'], 403);
        }
        $userId = $user->getUID();

        try {
            $rawBody = file_get_contents('php://input');
            $body = json_decode($rawBody, true) ?? [];
            $courses = $body['courses'] ?? $body ?? [];
            
            if (is_string($courses)) {
                $courses = json_decode($courses, true) ?? [];
            }
            
            $savedIds = [];

            $this->dbConnection->beginTransaction();
            try {
                foreach ($courses as $index => $course) {
                    $courseData = [
                        'id' => $course['id'] ?? null,
                        'activity_name' => $course['activity'] ?? '',
                        'type' => $course['type'] ?? '',
                        'location' => $course['location'] ?? '',
                        'staff' => $course['staff'] ?? 'Unassigned',
                        'day' => $course['day'] ?? '',
                        'start_time' => $course['start_time'] ?? '',
                        'end_time' => $course['end_time'] ?? '',
                        'duration_hours' => (float)($course['duration_hours'] ?? 1),
                        'week_key' => $course['week_key'] ?? null,
                        'parent_activity_id' => isset($course['parent_activity_id']) ? (int)$course['parent_activity_id'] : null,
                        'edit_scope' => $course['edit_scope'] ?? 'current'
                    ];
                    $savedActivity = $this->activityService->saveActivity($userId, $courseData);
                    $savedIds[$index] = $savedActivity->getId();
                }
                $this->dbConnection->commit();
            } catch (\Exception $e) {
                $this->dbConnection->rollBack();
                throw $e;
            }

            return new DataResponse(['success' => true, 'saved_ids' => $savedIds]);
        } catch (\InvalidArgumentException $e) {
            return new DataResponse(['error' => $e->getMessage()], 422);
        } catch (\Exception $e) {
            return new DataResponse(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Deletes an activity by ID.
     */
    #[NoCSRFRequired]
    #[NoAdminRequired]
    #[FrontpageRoute(verb: 'DELETE', url: '/activities/delete')]
    public function deleteActivity(int|string $id, string $scope = 'current'): DataResponse {
        $user = $this->userSession->getUser();
        if($user === null) {
            return new DataResponse(['error' => 'User not logged in.'], 403);
        }
        $userId = $user->getUID();
        try {
            $this->activityService->deleteActivity((int)$id, $userId, $scope);
            return new DataResponse(['success' => true]);
        } catch (\Exception $e) {
            return new DataResponse(['error' => 'Failed to delete activity: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Deletes all activities for the current user.
     */
	#[NoCSRFRequired]
    #[NoAdminRequired]
    #[FrontpageRoute(verb: 'DELETE', url: '/activities/delete-all')]
    public function deleteAllActivities(): DataResponse {
        $user = $this->userSession->getUser();
        if($user === null) {
            return new DataResponse(['error' => 'User not logged in.'], 403);
        }
        
        try {
            $this->activityService->deleteAllActivitiesForUser($user->getUID());
            return new DataResponse(['success' => true]);
        } catch (\Exception $e) {
            return new DataResponse(['error' => 'Failed to reset calendar: ' . $e->getMessage()], 500);
        }
    }
}
