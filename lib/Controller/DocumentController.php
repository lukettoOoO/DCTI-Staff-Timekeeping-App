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
use OCP\AppFramework\Http\DataDownloadResponse;
use OCA\DCTIStaffTimekeepingApp\Data\TimetableDataService;
use OCA\DCTIStaffTimekeepingApp\Data\DocumentDataService;
use OCA\DCTIStaffTimekeepingApp\Service\ActivityService;
use OCP\ITempManager;

/**
 * This class handles requests for document generation and download. 
 * It uses the DocumentDataService class to generate the annex and monthly timesheet documents. It also uses the ActivityService class to get the activities saved in the database.
 * It uses the ITempManager class to manage temporary files.
 * It uses the `Controller` class as its parent class, which is a base class for all controllers in Nextcloud.
 */
class DocumentController extends Controller {
	private IUserSession $userSession;
	private TimetableDataService $timetableDataService;
	private DocumentDataService $documentDataService;
	private ActivityService $activityService;
	private ITempManager $tempManager;

    /** 
     * @param string $appName 
     * @param IRequest $request - Request object that contains information about the HTTP request
     * @param IUserSession $userSession - User session object that contains information about the current user
     * @param TimetableDataService $timetableDataService - Service that handles timetable data parsing and extracting the activities
     * @param DocumentDataService $documentDataService - Service that handles document data generation (annex and monthly timesheet)
     * @param ActivityService $activityService - Service that handles activity data management (CRUD operations)
     * @param ITempManager $tempManager - Service that handles temporary Nextcloud files
     */
	public function __construct(
		string $appName, 
		IRequest $request,
		IUserSession $userSession,
		TimetableDataService $timetableDataService,
		DocumentDataService $documentDataService,
		ActivityService $activityService,
		ITempManager $tempManager
    ) {
		parent::__construct($appName, $request);
		$this->userSession = $userSession;
		$this->timetableDataService = $timetableDataService;
		$this->documentDataService = $documentDataService;
		$this->activityService = $activityService;
		$this->tempManager = $tempManager;
	}

    /**
     * Generates and provides data for the annex document for download, based on the user's activities and optional observations.
     * It uses the user's session to get the current user and the Nextcloud files API to store the generated document in the user's files.
     * It uses the DocumentDataService to generate the annex document and returns a DataDownloadResponse containing the file content, the file name and the file type.
     * It uses the TempManager to create a temporary file that will be deleted after the file is downloaded.
     * @return DataDownloadResponse - response containing the file content, the file name and the file type
     */
	#[NoCSRFRequired]
    #[NoAdminRequired]
    #[FrontpageRoute(verb: 'GET', url: '/download/annex')]
    public function downloadAnnex(): DataDownloadResponse {
        // get current user from session
        $user = $this->userSession->getUser();
        // if user is not found, return an empty response
        if($user === null) {
            return new DataDownloadResponse('', '', 'text/plain');
        }

        // get username from request (if provided), otherwise from user session
        $username = $this->request->getParam('userName', $user->getDisplayName());
        // if username is empty, use user's display name or UID
        if (trim($username ?? '') === '') {
            $username = $user->getDisplayName() ?? $user->getUID();
        }
        // get user ID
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
        $month = (int)$this->request->getParam('month', date('n')); // date('n') returns the month as a number without leading zeros
        $year = (int)$this->request->getParam('year', date('Y')); // date('Y') returns the year as a 4-digit number

        // extract all activities for the user to include in the annex
        $activities = $this->activityService->getActivitiesForUser($userId);

        // send to document service to generate the annex template with the activities and observations
        $filePath = $this->documentDataService->generateAnnexTemplate($activities, $observations, $username, $month, $year);

        // read the file content and delete the temp file
        $fileContent = file_get_contents($filePath);
        unlink($filePath); // delete temp file

        // generate the file name
        $fileName = 'Anexa_Pontaj_' . $month . '_' . $year . '_' . str_replace(' ', '_', $username) . '.xlsx';
        
        // return the file content and the file name and the file type as a DataDownloadResponse and trigger the download
        return new DataDownloadResponse($fileContent, $fileName, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    /**
     * Generates and provides data for the monthly timesheet document for download.
     * @return DataDownloadResponse - response containing the file content, the file name and the file type
     */
    #[NoCSRFRequired]
    #[NoAdminRequired]
    #[FrontpageRoute(verb: 'GET', url: '/download/monthly-timesheet')]
    public function downloadMonthlyTimesheet(): DataDownloadResponse {
        // get current user from session
        $user = $this->userSession->getUser();
        // if user is not found, return an empty response
        if($user === null) {
            return new DataDownloadResponse('', '', 'text/plain');
        }

        // get username from request (if provided), otherwise from user session
        $username = $this->request->getParam('userName', $user->getDisplayName());
        // if username is empty, use user's display name or UID
        if(trim($username ?? '') === '') {
            $username = $user->getDisplayName() ?? $user->getUID();
        }
        // get user ID
        $userId = $user->getUID();

        // extract observations sent from frontend request
        $observations = [];
        $obsParam = $this->request->getParam('observations', '');
        if ($obsParam !== '') {
            $decoded = json_decode($obsParam, true);
            if (is_array($decoded)) {
                $observations = $decoded;
            }
        }

        // extract month and year from frontend request
        $month = (int)$this->request->getParam('month', date('n'));
        $year = (int)$this->request->getParam('year', date('Y'));
        
        // extract academic rank and crt. number from frontend request
        $academicRank = $this->request->getParam('academicRank', '');
        $crtNumber = $this->request->getParam('crtNumber', '1');
        
        // extract orthodox easter and catholic easter dates from frontend request
        $orthodoxEaster = $this->request->getParam('orthodoxEaster', '');
        $catholicEaster = $this->request->getParam('catholicEaster', '');
        
        // extract leaves from frontend request
        $leavesParam = $this->request->getParam('leaves', '[]');
        $leaves = [];
        if ($leavesParam !== '') {
            $decodedLeaves = json_decode($leavesParam, true);
            if (is_array($decodedLeaves)) {
                $leaves = $decodedLeaves;
            }
        }

        // get all activities for the current user
        $activities = $this->activityService->getActivitiesForUser($userId);

        // generate the monthly timesheet template and return the path to the generated file
        $filePath = $this->documentDataService->generateMonthlyTimesheetTemplate($activities, $observations, $username, $month, $year, $academicRank, $crtNumber, $orthodoxEaster, $catholicEaster, $leaves);

        // read the file content and delete the temp file
        $fileContent = file_get_contents($filePath);
        unlink($filePath);

        // generate the file name
        $fileName = 'Pontaj_' . $month . '_' . $year . '_' . str_replace(' ', '_', $username) . '.xlsx';

        // return the file content and the file name and the file type as a DataDownloadResponse and trigger the download
        return new DataDownloadResponse($fileContent, $fileName, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    /**
     * Handles the uploading of an Excel file, validates it, extracts timetable data using the TimetableDataService, and returns the data in the response. 
     * This is triggered by the frontend when a user uploads their timetable Excel file.
     * @return DataResponse - response containing the timetable data
     */
	#[NoCSRFRequired]
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/upload-excel')]
	public function uploadExcel(): DataResponse {
		// get the uploaded file from the request
		$uploadedFile = $this->request->getUploadedFile('file');

		// if no file is uploaded, return an error response
		if (empty($uploadedFile)) {
			return new DataResponse(['error' => 'No file uploaded'], 400);
		}

		// if file upload error, return an error response
		if ($uploadedFile['error'] !== UPLOAD_ERR_OK) {
			return new DataResponse(['error' => 'File upload error id: ' . $uploadedFile['error']], 400);
		}

		// if file is not an Excel file, return an error response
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
