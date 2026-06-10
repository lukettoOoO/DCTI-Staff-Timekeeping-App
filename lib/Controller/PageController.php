<?php

declare(strict_types=1);

namespace OCA\DCTIStaffTimekeepingApp\Controller;

use OCA\DCTIStaffTimekeepingApp\AppInfo\Application;
use OCA\DCTIStaffTimekeepingApp\Data\TimetableDataService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;
use OCP\IUserSession;
use OCP\Collaboration\Reference\RenderReferenceEvent;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\AppFramework\Services\IInitialState;
use OCP\ITempManager;
use OCP\AppFramework\Http\DataResponse;
use OCA\DCTIStaffTimekeepingApp\Service\ActivityService;
use OCA\DCTIStaffTimekeepingApp\Data\DocumentDataService;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\IDBConnection;

// handles the main user interface and HTTP requests

class PageController extends Controller {
	private IUserSession $userSession; // logged in user
	private TimetableDataService $timetableDataService;
	private IEventDispatcher $eventDispatcher;
	private IInitialState $initialStateService;
	private ITempManager $tempManager;
	private ActivityService $activityService;
	private DocumentDataService $documentDataService;
	private IDBConnection $dbConnection;

	public function __construct(
		string $appName, 
		IRequest $request,
		IUserSession $userSession,
		TimetableDataService $timetableDataService,
		IEventDispatcher $eventDispatcher,
		IInitialState $initialStateService,
		ITempManager $tempManager,
		ActivityService $activityService,
		DocumentDataService $documentDataService,
		IDBConnection $dbConnection) {
			parent::__construct($appName, $request);
			$this->userSession = $userSession;
			$this->timetableDataService = $timetableDataService;
			$this->eventDispatcher = $eventDispatcher;
			$this->initialStateService = $initialStateService;
			$this->tempManager = $tempManager;
			$this->activityService = $activityService;
			$this->documentDataService = $documentDataService;
			$this->dbConnection = $dbConnection;
	}

    /**
     * Generates and provides data for the annex document for download, based on the user's activities and optional observations.
     */
	#[NoCSRFRequired] // this route is triggered by a simple link click, not a form submission, so CSRF protection is not needed
    #[NoAdminRequired] // no admin permissions required
    #[FrontpageRoute(verb: 'GET', url: '/download/annex')]
    public function downloadAnnex(): DataDownloadResponse {
        $user = $this->userSession->getUser();
        if($user === null) {
            return new DataDownloadResponse('', '', 'text/plain');
        }

        $username = $this->request->getParam('userName', $user->getDisplayName());
        if (trim($username) === '') {
            $username = $user->getDisplayName();
        }
        $userId = $user->getUID();

		// extract observations sent from vue from url parameter (if any)
        $observations = [];
        $obsParam = $this->request->getParam('observations', '');
        if ($obsParam !== '') {
            $decoded = json_decode($obsParam, true);
            if (is_array($decoded)) {
                $observations = $decoded;
            }
        }

        // extract month and year from frontend request
        // using by default current year and month
        $month = (int)$this->request->getParam('month', date('n'));
        $year = (int)$this->request->getParam('year', date('Y'));

        // extract all activities for the user to include in the annex
        $activities = $this->activityService->getActivitiesForUser($userId);

        // send to document service to generate the annex template with the activities and observations
        $filePath = $this->documentDataService->generateAnnexTemplate($activities, $observations, $username, $month, $year);

        $fileContent = file_get_contents($filePath);
        unlink($filePath); // delete temp file

        $fileName = 'Anexa_Pontaj_' . str_replace(' ', '_', $username) . '.xlsx';

        return new DataDownloadResponse($fileContent, $fileName, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    /**
     * Generates and provides data for the monthly timesheet document for download.
     */
    #[NoCSRFRequired]
    #[NoAdminRequired]
    #[FrontpageRoute(verb: 'GET', url: '/download/monthly-timesheet')]
    public function downloadMonthlyTimesheet(): DataDownloadResponse {
        $user = $this->userSession->getUser();
        if($user === null) {
            return new DataDownloadResponse('', '', 'text/plain');
        }

        $username = $this->request->getParam('userName', $user->getDisplayName());
        if(trim($username) === '') {
            $username = $user->getDisplayName();
        }
        $userId = $user->getUID();

        $observations = [];
        $obsParam = $this->request->getParam('observations', '');
        if ($obsParam !== '') {
            $decoded = json_decode($obsParam, true);
            if (is_array($decoded)) {
                $observations = $decoded;
            }
        }

        $month = (int)$this->request->getParam('month', date('n'));
        $year = (int)$this->request->getParam('year', date('Y'));
        $academicRank = $this->request->getParam('academicRank', '');
        $crtNumber = $this->request->getParam('crtNumber', '1');
        
        $orthodoxEaster = $this->request->getParam('orthodoxEaster', '');
        $catholicEaster = $this->request->getParam('catholicEaster', '');
        
        $leavesParam = $this->request->getParam('leaves', '[]');
        $leaves = [];
        if ($leavesParam !== '') {
            $decodedLeaves = json_decode($leavesParam, true);
            if (is_array($decodedLeaves)) {
                $leaves = $decodedLeaves;
            }
        }

        $activities = $this->activityService->getActivitiesForUser($userId);

        $filePath = $this->documentDataService->generateMonthlyTimesheetTemplate($activities, $observations, $username, $month, $year, $academicRank, $crtNumber, $orthodoxEaster, $catholicEaster, $leaves);

        $fileContent = file_get_contents($filePath);
        unlink($filePath);

        $fileName = 'Pontaj_' . $month . '_' . $year . '_' . str_replace(' ', '_', $username) . '.xlsx';

        return new DataDownloadResponse($fileContent, $fileName, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

	/**
	 * Get activities using GET request.
	 * @NoCSRFRequired
	 * @NoAdminRequired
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
	 * Extracts activity data from JSON request body and saves to database.
	 * @NoCSRFRequired
	 * @NoAdminRequired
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

            // Extract JSON body from request (axios sends data as JSON)
            $rawBody = file_get_contents('php://input');
            $body = json_decode($rawBody, true) ?? [];
            
            // Extract and validate required fields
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
     * @NoCSRFRequired
     * @NoAdminRequired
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

    /**
     * Renders the main page of the app, providing initial state data for the frontend and dispatching an event to render the reference sidebar if needed.
     */
    #[NoCSRFRequired]
    #[NoAdminRequired]
    #[FrontpageRoute(verb: 'GET', url: '/')]
	public function index(?string $getParameter): TemplateResponse {
		$this->eventDispatcher->dispatchTyped(new RenderReferenceEvent());
		$xlFilePath = "";
		$timetableData = [];
		$state = [
			'xl_file_path' => $xlFilePath,
			'timetable_data' => $timetableData
		];
		$this->initialStateService->provideInitialState('initial-state', $state);
		return new TemplateResponse(Application::APP_ID, 'index');
	}

    /**
     * Handles the uploading of an Excel file, validates it, extracts timetable data using the TimetableDataService, and returns the data in the response. 
     * This is triggered by the frontend when a user uploads their timetable Excel file.
     */
	#[NoCSRFRequired]
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/upload-excel')]
	public function uploadExcel(): DataResponse {
		$uploadedFile = $this->request->getUploadedFile('file');

		if (empty($uploadedFile)) {
			return new DataResponse(['error' => 'No file uploaded'], 400);
		}

		if ($uploadedFile['error'] !== UPLOAD_ERR_OK) {
			return new DataResponse(['error' => 'File upload error id: ' . $uploadedFile['error']], 400);
		}

		$extension = pathinfo($uploadedFile['name'], PATHINFO_EXTENSION);
		if (strtolower($extension) !== 'xlsx') {
			return new DataResponse(['error' => 'Invalid file type'], 400);
		}

		$tmpFilePath = $this->tempManager->getTemporaryFile('.xlsx');

		if (move_uploaded_file($uploadedFile['tmp_name'], $tmpFilePath)) {
			try {
				$timetableData = $this->timetableDataService->extractTimetableData($tmpFilePath);
				$currentUserData = $this->userSession->getUser();
				$username = $currentUserData->getDisplayName();

				if (file_exists($tmpFilePath)) {
					unlink($tmpFilePath);
				}

				return new DataResponse([
					'user' => $username,
					'status' => 'success',
					'data' => $timetableData
				]);
			} catch (\Throwable $e) {
				if (file_exists($tmpFilePath)) {
					unlink($tmpFilePath);
				}
				return new DataResponse(['error' => $e->getMessage()], 500);
			}
		}

		return new DataResponse(['error' => 'Failed to move uploaded file to tmp folder!'], 500);
	}
}