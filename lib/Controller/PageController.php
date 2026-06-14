<?php

declare(strict_types=1);

namespace OCA\DCTIStaffTimekeepingApp\Controller;

use OCA\DCTIStaffTimekeepingApp\AppInfo\Application;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;
use OCP\Collaboration\Reference\RenderReferenceEvent;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\AppFramework\Services\IInitialState;

class PageController extends Controller {
	private IEventDispatcher $eventDispatcher;
	private IInitialState $initialStateService;

	public function __construct(
		string $appName, 
		IRequest $request,
		IEventDispatcher $eventDispatcher,
		IInitialState $initialStateService) {
			parent::__construct($appName, $request);
			$this->eventDispatcher = $eventDispatcher;
			$this->initialStateService = $initialStateService;
	}

    /**
     * Renders the main page of the app, providing initial state data for the frontend and dispatching an event to render the reference sidebar if needed.
	 * The route is called when the app is launched using the Nextcloud sidebar. (the route being specified in the info.xml file)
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
}