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

/**
 * API controller for activities (courses, meetings, etc.)
 * This is what interacts with the database, instead of rendering a page, this controller provides an API for receiving data from the frontend (through HTTP requests) and writing and reading to the database, returning JSON responses.
 */
class ActivityController extends Controller {
	private IUserSession $userSession;
	private ActivityService $activityService;
	private IDBConnection $dbConnection;

	/**
	 * @param string $appName
	 * @param IRequest $request - Request object that contains information about the HTTP request
	 * @param IUserSession $userSession - User session object that contains information about the current user
	 * @param ActivityService $activityService - Service that handles activity-related operations, providing CRUD operations regarding activities
	 * @param IDBConnection $dbConnection - Database connection object; provides access to the database, allows for transaction management
	 */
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
     * @return DataResponse
	 */
	#[NoCSRFRequired]
    #[NoAdminRequired]
    #[FrontpageRoute(verb: 'GET', url: '/activities')]
	public function getActivities(): DataResponse {
        // validate if the user is logged in
		$user = $this->userSession->getUser();
		if($user === null) {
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
            file_put_contents(__DIR__ . '/../debug_activity.log', $e->getMessage() . "\n" . $e->getTraceAsString());
			return new DataResponse(['error' => $e->getMessage()], 500);
		}
	}

	/**
	 * Store or update activity from JSON body. The JSON body contains all the data for a single activity, being sent to the server using a HTTP POST request.
     * The JSON body looks like this: { "id": null, "activity": "Activity Name", "type": "Course", "day": "Monday", "start_time": "08:00", "end_time": "17:00", "duration_hours": 1, "week_key": "2026-6-1" }
     * The JSON body can also contain additional fields: "location", "staff", "parent_activity_id", "edit_scope", this field indicates the scope of the change.
     * @return DataResponse
	 */
	#[NoCSRFRequired]
    #[NoAdminRequired]
    #[FrontpageRoute(verb: 'POST', url: '/activities/save')]
    public function saveActivity(): DataResponse {
        // validate if the user is logged in
        $user = $this->userSession->getUser();
        if($user === null) {
            return new DataResponse(['error' => 'User not logged in.'], 403);
        }
        // get the user id
        $userId = $user->getUID();
        
        // fulfill the request
        try {
            // start a transaction
            $this->dbConnection->beginTransaction();

            // get the request body and decode it
            $rawBody = file_get_contents('php://input');
            $body = json_decode($rawBody, true) ?? [];
            
            // extract activity data from the request body
            $activity = $body['activity'] ?? '';
            $type = $body['type'] ?? '';
            $day = $body['day'] ?? '';
            $start_time = $body['start_time'] ?? '';
            $end_time = $body['end_time'] ?? '';
            
            // validate if the request body contains all the required fields
            if (!$activity || !$type || !$day || !$start_time || !$end_time) {
                return new DataResponse([
                    'error' => 'Missing required fields: activity, type, day, start_time, end_time'
                ], 422); // 422 - Unprocessable Entity
            }

            // create the course data array with optional and required fields from the request body
            $courseData = [
                'id' => $body['id'] ?? null, // optional, null = create new activity, value = update existing activity
                'activity_name' => $activity, // required
                'type' => $type, // required
                'location' => $body['location'] ?? '', // optional
                'staff' => $body['staff'] ?: 'Unassigned', // optional, default value is 'Unassigned'
                'day' => $day, // required
                'start_time' => $start_time, // required
                'end_time' => $end_time, // required
                'duration_hours' => (float)($body['duration_hours'] ?? 1), // optional, default value is 1
                'week_key' => $body['week_key'] ?? null, // optional, specifies the week the activity belongs to
                'edit_scope' => $body['edit_scope'] ?? 'current', // optional, default value is 'current'
                'parent_activity_id' => isset($body['parent_activity_id']) ? (int)$body['parent_activity_id'] : null // optional
            ];
            
            // if the user is only editing the current occurrence of a recurring series, 
            // disconnect it from the parent activity by setting parent_activity_id to null
            // this turns it into a standalone activity, protecting it from future edits to the parent series
            if ($courseData['edit_scope'] === 'current') {
                $courseData['parent_activity_id'] = null;
            }

            // store activity by calling the activity service
            $savedActivity = $this->activityService->saveActivity($userId, $courseData);

            // commit the transaction
            $this->dbConnection->commit();
            // return the saved activity id to the frontend
            return new DataResponse([
                'success' => true,
                'activity_id' => $savedActivity->getId()
            ]);
        } catch (\InvalidArgumentException $e) {
            $this->dbConnection->rollBack(); // rollback transaction on invalid argument exception
            return new DataResponse(['error' => $e->getMessage()], 422); // 422 - Unprocessable Entity
        } catch (\Exception $e) {
            $this->dbConnection->rollBack(); // rollback transaction on exception
            return new DataResponse(['error' => 'Failed to save activity: ' . $e->getMessage()], 500); // 500 - Internal Server Error
        }
    }

	/**
     * Saves an entire list of activities and returns their new IDs.
     * @return DataResponse
     */
    #[NoCSRFRequired]
    #[NoAdminRequired]
    #[FrontpageRoute(verb: 'POST', url: '/activities/save-bulk')]
    public function saveActivities(): DataResponse {
        // validate if the user is logged in
        $user = $this->userSession->getUser();
        if($user === null) {
            return new DataResponse(['error' => 'User not logged in!'], 403);
        }
        // get the user id
        $userId = $user->getUID();

        try {
            // get the request body and decode it
            $rawBody = file_get_contents('php://input');
            $body = json_decode($rawBody, true) ?? [];
            // extract courses from the request body
            $courses = $body['courses'] ?? $body ?? []; // can be array or string from decoding the request body
            
            // if the courses are encoded in a string, decode it into an array
            if (is_string($courses)) {
                $courses = json_decode($courses, true) ?? [];
            }
            
            $savedIds = []; // array to store the ids of the saved activities

            // start a database transaction
            $this->dbConnection->beginTransaction();
            try {
                // loop through the extracted list of courses array `$courses` and perform the same operations as the `saveActivity()` method for each activity in the list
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
                    // save the activity
                    $savedActivity = $this->activityService->saveActivity($userId, $courseData);
                    // collect the ids of the saved activities
                    $savedIds[$index] = $savedActivity->getId();
                }
                // commit the transaction
                $this->dbConnection->commit();
            } catch (\Exception $e) {
                $this->dbConnection->rollBack(); // rollback transaction on exception
                throw $e;
            }

            return new DataResponse(['success' => true, 'saved_ids' => $savedIds]); // return the ids of the saved activities to the frontend
        } catch (\InvalidArgumentException $e) {
            return new DataResponse(['error' => $e->getMessage()], 422); // 422 - Unprocessable Entity
        } catch (\Exception $e) {
            file_put_contents("/tmp/debug_activity.log", $e->getMessage() . "\n" . $e->getTraceAsString()); return new DataResponse(['error' => $e->getMessage()], 500); // 500 - Internal Server Error
        }
    }

    /**
     * Deletes an activity by ID.
     * @param int|string $id - The ID of the activity to delete
     * @param string $scope - The scope of the deletion, can be 'current' or 'series'
     * @return DataResponse
     */
    #[NoCSRFRequired]
    #[NoAdminRequired]
    #[FrontpageRoute(verb: 'DELETE', url: '/activities/delete')]
    public function deleteActivity(int|string $id, string $scope = 'current'): DataResponse {
        // validate if the user is logged in
        $user = $this->userSession->getUser();
        if($user === null) {
            return new DataResponse(['error' => 'User not logged in.'], 403);
        }
        $userId = $user->getUID();
        try {
            // call activity service method deleteActivity()
            $this->activityService->deleteActivity((int)$id, $userId, $scope);
            // return success response
            return new DataResponse(['success' => true]);
        } catch (\Exception $e) {
            return new DataResponse(['error' => 'Failed to delete activity: ' . $e->getMessage()], 500); // 500 - Internal Server Error
        }
    }

    /**
     * Deletes all activities for the current user. Resets the calendar.
     * @return DataResponse
     */
	#[NoCSRFRequired]
    #[NoAdminRequired]
    #[FrontpageRoute(verb: 'DELETE', url: '/activities/delete-all')]
    public function deleteAllActivities(): DataResponse {
        // validate if the user is logged in
        $user = $this->userSession->getUser();
        if($user === null) {
            return new DataResponse(['error' => 'User not logged in.'], 403);
        }
        $userId = $user->getUID();
        
        try {
            $this->activityService->deleteAllActivitiesForUser($userId); // call activity service method deleteAllActivitiesForUser()
            return new DataResponse(['success' => true]); // return success response
        } catch (\Exception $e) {
            return new DataResponse(['error' => 'Failed to reset calendar: ' . $e->getMessage()], 500); // 500 - Internal Server Error
        }
    }
}
