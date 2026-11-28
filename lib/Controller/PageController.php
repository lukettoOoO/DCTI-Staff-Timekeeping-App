<?php

declare(strict_types=1);

namespace OCA\DCTIStaffTimekeepingApp\Controller;

use OCA\DCTIStaffTimekeepingApp\AppInfo\Application;
use OCA\DCTIStaffTimekeepingApp\Util\UserIdentityHelper;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IRequest;
use OCP\IUserSession;
use OCP\Collaboration\Reference\RenderReferenceEvent;
use OCP\EventDispatcher\IEventDispatcher;

/**
 * This class handles requests for rendering the main page of the app.
 * It uses the `TemplateResponse` class to render the frontend vue app.
 * It uses the `EventDispatcher` class to dispatch an event to render the reference sidebar if needed.
 */
class PageController extends Controller {
	private IEventDispatcher $eventDispatcher;
	private IInitialState $initialState;
	private IUserSession $userSession;

	/**
	 * Constructs the controller class and injects the services
	 * @param string $appName - the name of the application
	 * @param IRequest $request - requests interface; provides information about the current request
	 * @param IEventDispatcher $eventDispatcher - event dispatcher interface; provides a way to dispatch events
	 * @param IInitialState $initialState - Modern Nextcloud initial-state service (replaces deprecated OCP\IInitialStateService)
	 * @param IUserSession $userSession - Current user session service
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		IEventDispatcher $eventDispatcher,
		IInitialState $initialState,
		IUserSession $userSession
	) {
		parent::__construct($appName, $request);
		$this->eventDispatcher = $eventDispatcher;
		$this->initialState = $initialState;
		$this->userSession = $userSession;
	}

    /**
     * Renders the main page of the app and dispatches an event to render the reference sidebar if needed.
	 * The route is called when the app is launched using the Nextcloud sidebar. (the route being specified in the info.xml file)
	 * @param ?string $getParameter - optional parameter that can be passed to the route (ex. a file path)
	 * @return TemplateResponse - the response that is returned to the frontend, loading the frontend vue app
     */
    #[NoCSRFRequired] // this annotation is used to indicate that this route does not require CSRF protection
    #[NoAdminRequired] // this annotation is used to indicate that this route does not require admin privileges
    #[FrontpageRoute(verb: 'GET', url: '/')] // this annotation is used to indicate that this route responds to a GET request from the Nextcloud sidebar, and the URL is "/"
	public function index(?string $getParameter = null): TemplateResponse {
		$this->eventDispatcher->dispatchTyped(new RenderReferenceEvent()); // dispatches an event to render the reference sidebar if needed

		// pass the authenticated user's UID and sanitized displayName via Nextcloud initial state
		// instead of relying on the legacy window.OC.getCurrentUser() global in Nextcloud 35+
		$user = $this->userSession->getUser();
		$this->initialState->provideInitialState('currentUser', [
			'uid' => $user !== null ? $user->getUID() : '',
			'displayName' => UserIdentityHelper::resolveUserDisplayName($user),
		]);
		return new TemplateResponse(Application::APP_ID, 'index'); // calls templates/index.php template that loads up the frontend vue app
	}
}