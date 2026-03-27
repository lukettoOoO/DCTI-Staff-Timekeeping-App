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
use PHPStan\PhpDocParser\Ast\PhpDoc\TemplateTagValueNode;

// handles the main user interface and HTTP requests

class PageController extends Controller {
	private IUserSession $userSession; // logged in user
	private UserDataService $userDataService; // custom class for data extraction
	private IClientService $clientService;
	private TimetableDataService $timetableDataService;
	private IEventDispatcher $eventDispatcher;
	private IInitialState $initialStateService;

	public function __construct(
		string $appName, 
		IRequest $request,
		IUserSession $userSession,
		UserDataService $userDataService,
		IClientService $clientService,
		TimetableDataService $timetableDataService,
		IEventDispatcher $eventDispatcher,
		IInitialState $initialStateService) {
			parent::__construct($appName, $request);
			$this->userSession = $userSession;
			$this->userDataService = $userDataService;
			$this->clientService = $clientService;
			$this->timetableDataService = $timetableDataService;
			$this->eventDispatcher = $eventDispatcher;
			$this->initialStateService = $initialStateService;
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
}