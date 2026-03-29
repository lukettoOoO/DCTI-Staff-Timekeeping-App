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
use OCA\DCTIStaffTimekeepingApp\Data\UserDataService;
use OCP\AppFramework\Http\TextPlainResponse;
use OCP\Collaboration\Reference\RenderReferenceEvent;
use OCP\Http\Client\IClientService;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\AppFramework\Services\IInitialState;
use OCP\ITempManager;
use OCP\AppFramework\Http\DataResponse;
use PHPStan\PhpDocParser\Ast\PhpDoc\TemplateTagValueNode;

// handles the main user interface and HTTP requests

class PageController extends Controller {
	private IUserSession $userSession; // logged in user
	private UserDataService $userDataService; // custom class for user data extraction
	private IClientService $clientService;
	private TimetableDataService $timetableDataService;
	private IEventDispatcher $eventDispatcher;
	private IInitialState $initialStateService;
	private ITempManager $tempManager;

	public function __construct(
		string $appName, 
		IRequest $request,
		IUserSession $userSession,
		UserDataService $userDataService,
		IClientService $clientService,
		TimetableDataService $timetableDataService,
		IEventDispatcher $eventDispatcher,
		IInitialState $initialStateService,
		ITempManager $tempManager) {
			parent::__construct($appName, $request);
			$this->userSession = $userSession;
			$this->userDataService = $userDataService;
			$this->clientService = $clientService;
			$this->timetableDataService = $timetableDataService;
			$this->eventDispatcher = $eventDispatcher;
			$this->initialStateService = $initialStateService;
			$this->tempManager = $tempManager;
	}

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
			} catch (\Exception $e) {
				if (file_exists($tmpFilePath)) {
					unlink($tmpFilePath);
				}
				return new DataResponse(['error' => $e->getMessage()], 500);
			}
		}

		return new DataResponse(['error' => 'Failed to move uploaded file to tmp folder'], 500);
	}
}