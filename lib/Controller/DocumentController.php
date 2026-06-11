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

class DocumentController extends Controller {
	private IUserSession $userSession;
	private TimetableDataService $timetableDataService;
	private DocumentDataService $documentDataService;
	private ActivityService $activityService;
	private ITempManager $tempManager;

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
     */
	#[NoCSRFRequired]
    #[NoAdminRequired]
    #[FrontpageRoute(verb: 'GET', url: '/download/annex')]
    public function downloadAnnex(): DataDownloadResponse {
        $user = $this->userSession->getUser();
        if($user === null) {
            return new DataDownloadResponse('', '', 'text/plain');
        }

        $username = $this->request->getParam('userName', $user->getDisplayName());
        if (trim($username ?? '') === '') {
            $username = $user->getDisplayName() ?? $user->getUID();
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
        if(trim($username ?? '') === '') {
            $username = $user->getDisplayName() ?? $user->getUID();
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
