<?php

declare(strict_types=1);

namespace OCA\DCTIStaffTimekeepingApp\Controller;

use OCA\DCTIStaffTimekeepingApp\AppInfo\Application;
use OCA\DCTIStaffTimekeepingApp\Data\DocumentDataService;
use OCA\DCTIStaffTimekeepingApp\Data\TimetableDataService;
use OCA\DCTIStaffTimekeepingApp\Service\ActivityService;
use OCA\DCTIStaffTimekeepingApp\Util\UserIdentityHelper;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;
use OCP\ITempManager;
use OCP\IUser;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Handles requests for timetable uploads and Excel document generation/download.
 */
class DocumentController extends Controller {
	// hard cap (10 MB) on uploaded Excel timetables to prevent memory exhaustion
	private const MAX_UPLOAD_BYTES = 10 * 1024 * 1024; // 10 MB

	private IUserSession $userSession;
	private TimetableDataService $timetableDataService;
	private DocumentDataService $documentDataService;
	private ActivityService $activityService;
	private ITempManager $tempManager;
	private LoggerInterface $logger;

	/**
	 * @param string $appName Application identifier
	 * @param IRequest $request Current HTTP request wrapper
	 * @param IUserSession $userSession Current Nextcloud user session
	 * @param TimetableDataService $timetableDataService Service that parses uploaded .xlsx timetables
	 * @param DocumentDataService $documentDataService Service that generates Annex & Monthly Timesheet .xlsx files
	 * @param ActivityService $activityService Service that fetches user activities from the DB
	 * @param ITempManager $tempManager Nextcloud temporary file manager
	 * @param LoggerInterface $logger PSR-3 logger for internal error diagnostics
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		IUserSession $userSession,
		TimetableDataService $timetableDataService,
		DocumentDataService $documentDataService,
		ActivityService $activityService,
		ITempManager $tempManager,
		LoggerInterface $logger,
	) {
		parent::__construct($appName, $request);
		$this->userSession = $userSession;
		$this->timetableDataService = $timetableDataService;
		$this->documentDataService = $documentDataService;
		$this->activityService = $activityService;
		$this->tempManager = $tempManager;
		$this->logger = $logger;
	}

	/**
	 * Resolves a safe display name for exported documents, never falling back to an AD/LDAP UUID UID.
	 *
	 * @param IUser $user Authenticated Nextcloud user
	 * @return string Sanitized staff name (or empty string if unavailable)
	 */
	private function resolveSafeDocumentUserName(IUser $user): string {
		$requestedName = (string)$this->request->getParam('userName', '');
		$safeRequested = UserIdentityHelper::sanitizeDisplayName($requestedName, $user->getUID());
		if ($safeRequested !== '') {
			return $safeRequested;
		}
		return UserIdentityHelper::resolveUserDisplayName($user);
	}

	/**
	 * Parses and validates `month` (1..12) and `year` (2000..2100), defaulting to Europe/Bucharest local time.
	 *
	 * @return array{0: int, 1: int}|null Tuple `[month, year]` or null when out of range
	 */
	private function resolveValidatedMonthYear(): ?array {
		$now = UserIdentityHelper::bucharestNow();
		$month = (int)$this->request->getParam('month', $now->format('n'));
		$year = (int)$this->request->getParam('year', $now->format('Y'));

		if ($month < 1 || $month > 12 || $year < 2000 || $year > 2100) {
			return null;
		}

		return [$month, $year];
	}

	/**
	 * Decodes a JSON array query parameter safely, returning an empty array on blank or invalid JSON.
	 *
	 * @param string $paramName Query parameter name
	 * @param string $default Default raw value if absent
	 * @return array<int, mixed> Decoded list payload
	 */
	private function decodeJsonArrayParam(string $paramName, string $default = ''): array {
		$raw = (string)$this->request->getParam($paramName, $default);
		if (trim($raw) === '') {
			return [];
		}
		$decoded = json_decode($raw, true);
		return (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) ? $decoded : [];
	}

	/**
	 * Generates and streams the weekly Annex Excel workbook (`Anexa_Pontaj_*.xlsx`) for download.
	 *
	 * @return DataDownloadResponse Binary .xlsx attachment or HTTP 400/403/500 text error
	 */
	#[NoCSRFRequired]
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/download/annex')]
	public function downloadAnnex(): DataDownloadResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new DataDownloadResponse('', '', 'text/plain', Http::STATUS_FORBIDDEN);
		}

		$monthYear = $this->resolveValidatedMonthYear();
		if ($monthYear === null) {
			return new DataDownloadResponse('Invalid month or year parameter.', 'error.txt', 'text/plain', Http::STATUS_BAD_REQUEST);
		}
		[$month, $year] = $monthYear;

		$userId = $user->getUID();
		$username = $this->resolveSafeDocumentUserName($user);
		$observations = $this->decodeJsonArrayParam('observations', '');
		// optional Catholic Easter/Pentecost flag (disabled by default; fixed + Orthodox always apply)
		$includeCatholicEaster = UserIdentityHelper::isTruthyParam($this->request->getParam('catholicEaster', ''));

		$filePath = null;
		try {
			$activities = $this->activityService->getActivitiesForUser($userId);
			$filePath = $this->documentDataService->generateAnnexTemplate(
				$activities,
				$observations,
				$username,
				$month,
				$year,
				$includeCatholicEaster
			);

			$fileContent = file_get_contents($filePath);
			if ($fileContent === false) {
				throw new \RuntimeException('Failed to read generated annex file.');
			}

			// build a sanitized download filename (uses 'Cadru_Didactic' fallback if name is blank or a UUID)
			$safeName = UserIdentityHelper::sanitizeFilenamePart($username, 'Cadru_Didactic');
			$fileName = 'Anexa_Pontaj_' . $month . '_' . $year . '_' . $safeName . '.xlsx';

			return new DataDownloadResponse(
				$fileContent,
				$fileName,
				'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
			);
		} catch (\Throwable $e) {
			$this->logger->error('Failed to generate annex document: ' . $e->getMessage(), [
				'app' => Application::APP_ID,
				'exception' => $e,
			]);
			return new DataDownloadResponse(
				'Failed to generate annex document.',
				'error.txt',
				'text/plain',
				Http::STATUS_INTERNAL_SERVER_ERROR
			);
		} finally {
			// ensure temporary workbook files are always cleaned up even if reading or streaming fails
			if ($filePath !== null && file_exists($filePath)) {
				@unlink($filePath);
			}
		}
	}

	/**
	 * Generates and streams the Monthly Aggregated Timesheet (`Pontaj_*.xlsx`) for download.
	 *
	 * @return DataDownloadResponse Binary .xlsx attachment or HTTP 400/403/500 text error
	 */
	#[NoCSRFRequired]
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/download/monthly-timesheet')]
	public function downloadMonthlyTimesheet(): DataDownloadResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new DataDownloadResponse('', '', 'text/plain', Http::STATUS_FORBIDDEN);
		}

		$monthYear = $this->resolveValidatedMonthYear();
		if ($monthYear === null) {
			return new DataDownloadResponse('Invalid month or year parameter.', 'error.txt', 'text/plain', Http::STATUS_BAD_REQUEST);
		}
		[$month, $year] = $monthYear;

		$userId = $user->getUID();
		$username = $this->resolveSafeDocumentUserName($user);
		$observations = $this->decodeJsonArrayParam('observations', '');
		$academicRank = (string)$this->request->getParam('academicRank', '');
		$crtNumber = (string)$this->request->getParam('crtNumber', '1');
		$orthodoxEaster = (string)$this->request->getParam('orthodoxEaster', '');
		// optional Catholic Easter/Pentecost flag (disabled by default)
		$includeCatholicEaster = UserIdentityHelper::isTruthyParam($this->request->getParam('catholicEaster', ''));
		$leaves = $this->decodeJsonArrayParam('leaves', '[]');

		$filePath = null;
		try {
			$activities = $this->activityService->getActivitiesForUser($userId);
			$filePath = $this->documentDataService->generateMonthlyTimesheetTemplate(
				$activities,
				$observations,
				$username,
				$month,
				$year,
				$academicRank,
				$crtNumber,
				$orthodoxEaster,
				$includeCatholicEaster ? '1' : '',
				$leaves
			);

			if ($filePath === null || !file_exists($filePath)) {
				throw new \RuntimeException('Failed to create monthly timesheet file.');
			}

			$fileContent = file_get_contents($filePath);
			if ($fileContent === false) {
				throw new \RuntimeException('Failed to read generated monthly timesheet file.');
			}

			// build a sanitized download filename without unsafe characters or AD UUIDs
			$safeName = UserIdentityHelper::sanitizeFilenamePart($username, 'Cadru_Didactic');
			$fileName = 'Pontaj_' . $month . '_' . $year . '_' . $safeName . '.xlsx';

			return new DataDownloadResponse(
				$fileContent,
				$fileName,
				'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
			);
		} catch (\Throwable $e) {
			$this->logger->error('Failed to generate monthly timesheet document: ' . $e->getMessage(), [
				'app' => Application::APP_ID,
				'exception' => $e,
			]);
			return new DataDownloadResponse(
				'Failed to generate monthly timesheet document.',
				'error.txt',
				'text/plain',
				Http::STATUS_INTERNAL_SERVER_ERROR
			);
		} finally {
			// always delete the temporary file regardless of success or error
			if ($filePath !== null && file_exists($filePath)) {
				@unlink($filePath);
			}
		}
	}

	/**
	 * Handles uploading and parsing of a faculty `.xlsx` timetable file.
	 *
	 * @return DataResponse JSON response containing `{ user, status, data }` or HTTP 400/403/413/422/500 error
	 */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/upload-excel')]
	public function uploadExcel(): DataResponse {
		// verify active Nextcloud session first so unauthenticated callers cannot trigger file parsing
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new DataResponse(['error' => 'User not logged in.'], Http::STATUS_FORBIDDEN);
		}

		$uploadedFile = $this->request->getUploadedFile('file');
		if (empty($uploadedFile)) {
			return new DataResponse(['error' => 'No file uploaded'], Http::STATUS_BAD_REQUEST);
		}

		$uploadError = $uploadedFile['error'] ?? UPLOAD_ERR_NO_FILE;
		if ($uploadError === UPLOAD_ERR_INI_SIZE || $uploadError === UPLOAD_ERR_FORM_SIZE) {
			return new DataResponse(['error' => 'Uploaded file exceeds the maximum allowed size.'], 413);
		}
		if ($uploadError !== UPLOAD_ERR_OK) {
			return new DataResponse(['error' => 'File upload error id: ' . $uploadError], Http::STATUS_BAD_REQUEST);
		}

		// enforce the 10 MB upload cap before moving or parsing the file
		$fileSize = (int)($uploadedFile['size'] ?? 0);
		if ($fileSize <= 0 || $fileSize > self::MAX_UPLOAD_BYTES) {
			return new DataResponse(['error' => 'File size must not exceed 10 MB.'], 413);
		}

		$extension = pathinfo((string)($uploadedFile['name'] ?? ''), PATHINFO_EXTENSION);
		if (strtolower($extension) !== 'xlsx') {
			return new DataResponse(['error' => 'Invalid file type'], Http::STATUS_BAD_REQUEST);
		}

		$tmpFilePath = $this->tempManager->getTemporaryFile('.xlsx');
		if ($tmpFilePath === false) {
			return new DataResponse(['error' => 'Failed to allocate temporary file.'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
		if (!move_uploaded_file((string)$uploadedFile['tmp_name'], $tmpFilePath)) {
			return new DataResponse(['error' => 'Failed to move uploaded file to tmp folder!'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		try {
			$timetableData = $this->timetableDataService->extractTimetableData($tmpFilePath);
			// return sanitized displayName (never an AD UUID)
			$displayName = UserIdentityHelper::resolveUserDisplayName($user);

			return new DataResponse([
				'user' => $displayName,
				'status' => 'success',
				'data' => $timetableData,
			]);
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['error' => $e->getMessage()], 422);
		} catch (\Throwable $e) {
			$this->logger->error('Failed to process uploaded Excel timetable: ' . $e->getMessage(), [
				'app' => Application::APP_ID,
				'exception' => $e,
			]);
			return new DataResponse(['error' => 'Failed to process the uploaded Excel file.'], Http::STATUS_INTERNAL_SERVER_ERROR);
		} finally {
			// ensure the temporary uploaded file is removed even if extraction fails
			if (file_exists($tmpFilePath)) {
				@unlink($tmpFilePath);
			}
		}
	}
}
