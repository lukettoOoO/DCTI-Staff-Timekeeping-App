<?php

declare(strict_types=1);

namespace OCA\DCTIStaffTimekeepingApp\Controller;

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
use OCP\Http\Client\IClientService;


// handles the main user interface and HTTP requests

class PageController extends Controller {
	private IUserSession $userSession; // logged in user
	private UserDataService $userDataService; // custom class for data extraction
	private IClientService $clientService;
	private TimetableDataService $timetableDataService;

    public function __construct(
		string $appName, 
		IRequest $request,
		IUserSession $userSession,
		UserDataService $userDataService,
		IClientService $clientService,
		TimetableDataService $timetableDataService) {
        	parent::__construct($appName, $request);
			$this->userSession = $userSession;
			$this->userDataService = $userDataService;
			$this->clientService = $clientService;
			$this->timetableDataService = $timetableDataService;
    }

    #[NoCSRFRequired]
    #[NoAdminRequired]
    #[FrontpageRoute(verb: 'GET', url: '/')]
	public function index(?string $getParameter): TextPlainResponse {
		$timetableFilePath = $this->timetableDataService->downloadTimetable('https://uptro29158-my.sharepoint.com/:x:/g/personal/ana_dan_upt_ro/IQDDx-awZXBRRLYZuHigTmGPAcwxeBOV6yr2kTruw5XhFwA?download=1');
		$timetableData = $this->timetableDataService->extractTimetableData($timetableFilePath);

		return new TextPlainResponse(json_encode($timetableData) ?? 'Error: Unable to download timetable data');
	}
}