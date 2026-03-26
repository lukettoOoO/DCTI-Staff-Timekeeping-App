<?php

declare(strict_types=1);

namespace OCA\DCTIStaffTimekeepingApp\Controller;

use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;
use OCP\IUserSession;
use OCA\DCTIStaffTimekeepingApp\Data\UserDataService;

// handles the main user interface and HTTP requests

class PageController extends Controller {
	private IUserSession $userSession; // logged in user
	private UserDataService $userDataService; // custom class for data extraction

    public function __construct(
		string $appName, 
		IRequest $request,
		IUserSession $userSession,
		UserDataService $userDataService) {
        	parent::__construct($appName, $request);
			$this->userSession = $userSession;
			$this->userDataService = $userDataService;
    }

    #[NoCSRFRequired]
    #[NoAdminRequired]
    #[FrontpageRoute(verb: 'GET', url: '/')]
    public function index(?string $getParameter): TemplateResponse {
		$errorMessage = '';

		// if user triggered write for the info file
        if($getParameter === 'write') {
			try {
				// extract all possible data from the user
				$content = $this->userDataService->getData($this->userSession->getUser()->getUID());
				$writeSuccess = $this->userDataService->writeContentToFile($content); // save info file in the user's root folder
				
				if($writeSuccess) {
					$getParameter = 'write_success';
				} else {
					$getParameter = 'error';
				}
			} catch (\Exception $e) {
				$getParameter = 'error';
				$errorMessage = $e->getMessage();
			}
		}
	
		// render 'index.php' template and pass the current state variables to frontend
		return new TemplateResponse(
				$this->appName,
				'index',
				['myMessage' => $getParameter ?: '',
				'writeError' => $errorMessage]
			);
    }
}