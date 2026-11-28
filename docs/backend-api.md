# Backend (PHP/Nextcloud API)
This section describes how the backend APIs and business logic work.


## Table of Contents

- [High-Level Backend Architecture](#high-level-backend-architecture)
- [appinfo/info.xml](#appinfoinfoxml)
- [lib/AppInfo/Application.php](#libappinfoapplicationphp)
- [lib/Controller/PageController.php](#libcontrollerpagecontrollerphp)
- [templates/index.php](#templatesindexphp)
- [lib/Controller/ActivityController.php](#libcontrolleractivitycontrollerphp)
- [lib/Controller/DocumentController.php](#libcontrollerdocumentcontrollerphp)
- [lib/Data/DocumentDataService.php](#libdatadocumentdataservicephp)
- [lib/Data/TimetableDataService.php](#libdatatimetabledataservicephp)
- [lib/Util/UserIdentityHelper.php](#libutiluseridentityhelperphp)


The backend is implemented as a Nextcloud app written in PHP. It uses the Nextcloud API to interact with the Nextcloud platform.

### High-Level Backend Architecture

```mermaid
graph TD
    User((User / Browser))
    
    subgraph Nextcloud_Core [Nextcloud Core]
        NC[Nextcloud App Manager]
        Router[Nextcloud Router]
        Lock[ILockingProvider / Logger]
    end
    
    subgraph App_Initialization [App Initialization]
        InfoXML[appinfo/info.xml - Metadata and Routes]
        AppPHP[AppInfo/Application.php - Lazy DI Bootstrap]
    end
    
    subgraph Controllers
        PageCtrl[PageController - InitialState & Template]
        ActCtrl[ActivityController - Locked JSON API]
        DocCtrl[DocumentController - Upload/Download API]
    end
    
    subgraph Services
        ActSvc[ActivityService - Validation & CRUD]
        TimeSvc[TimetableDataService - Extract Excel]
        DocSvc[DocumentDataService - Generate Excel]
        IdUtil[UserIdentityHelper - UUID & Timezone Utils]
    end
    
    subgraph Data_Layer [Data Layer]
        DB[(Database)]
        FSTemp[Temporary Files]
    end
    
    %% Bootstrapping Flow
    NC -->|Reads| InfoXML
    NC -->|Instantiates| AppPHP
    
    %% Routing
    User -->|HTTP Requests| Router
    Router -->|GET /| PageCtrl
    Router -->|API /activities| ActCtrl
    Router -->|API /upload and /download| DocCtrl
    
    %% Controllers to Services
    PageCtrl -->|Renders| Vue[templates/index.php - Vue App]
    PageCtrl -->|Sanitizes User| IdUtil
    Vue -.->|Async API Calls| ActCtrl
    Vue -.->|Upload / Download| DocCtrl
    
    ActCtrl -->|Serializes Writes| Lock
    ActCtrl -->|Reads / Writes| ActSvc
    ActSvc -->|Sanitizes Staff| IdUtil
    DocCtrl -->|Uses| TimeSvc
    DocCtrl -->|Uses| DocSvc
    DocCtrl -->|Sanitizes Names & Dates| IdUtil
    DocCtrl -->|Gets User Data| ActSvc
    
    %% Services to Data
    ActSvc -->|SQL Queries| DB
    TimeSvc -->|Parses .xlsx| FSTemp
    DocSvc -->|Generates .xlsx| FSTemp
```

I'll start with the foundation of the app, which is how it integrates itself as a plugin into the Nextcloud ecosystem.
Nextcloud apps are generated using the Nextcloud App Generator which is available at https://apps.nextcloud.com/developer/apps/generate. The generated app is a skeleton that contains the basic structure of a Nextcloud app, including the necessary files and directories.
The app structure is as follows:

```
appinfo/: Contains app metadata and configuration
css/: Contains the CSS
img/: Contains icons and images
js/: Contains the JavaScript files
lib/: Contains the PHP class files of the app
src/: Contains the source code of the vue.js app
templates/: Contains the templates
tests/: Contains the tests
```

In my case, where I use Nextcloud AIO, the generated app archive must be extracted in the docker volume associated with the Nextcloud App container. For example, the volume should be located at `/var/lib/docker/volumes/nextcloud_aio_nextcloud_nextcloud-data/_data/custom_apps/`.

After pasting the app into the docker volume associated with the Nextcloud App container, the app should appear in the Nextcloud Apps page from where it should be enabled by a Nextcloud user with admin privileges. The app will then be automatically installed, the database migrations will be applied, and the necessary assets will be generated.

## [appinfo/info.xml](../appinfo/info.xml)
```xml
<info xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
	  xsi:noNamespaceSchemaLocation="https://apps.nextcloud.com/schema/apps/info.xsd">
```
- The XML schema definition for this file is provided by Nextcloud
- This tells the Nextcloud instance to validate this xml file against the Nextcloud apps info schema
- In case the xml file is not valid, the app will not be installed or it will be disabled

This file is the first file Nextcloud reads when loading any app, when it scans the apps folder at startup. 
```xml
<id>dctistafftimekeepingapp</id>
<name>DCTI Staff Timekeeping App</name>
<!-- ... summary, description, version, licence, author ... -->
```
`<id>` - must be the same as the app folder name (`dctistafftimekeepingapp`), and it should be unique across all Nextcloud apps.
`<name>` - is the name of the app that will be displayed in the Nextcloud Apps page
`<version>` - when a new version of the app is published, the version number must be incremented; I used this field in order to run database migrations in case I needed to change the version to a higher one; this puts Nextcloud into a state where it requires a necessary update; the update is run by the following command:
```bash
luca@debian-eos:/srv/docker-data/volumes/nextcloud_aio_nextcloud/_data/custom_apps/dctistafftimekeepingapp$ sudo docker exec --user www-data nextcloud-aio-nextcloud php occ app:update dctistafftimekeepingapp
[sudo] password for luca: 
dctistafftimekeepingapp is up-to-date or no updates could be found
```
*(in this case, there were no changes made to the database, so the app was up to date; however, the command would have run the database migrations if there were any)*
*Other ways of activating a database migration:
- Re-activation of the app:
```bash
luca@debian-eos:/srv/docker-data/volumes/nextcloud_aio_nextcloud/_data/custom_apps/dctistafftimekeepingapp$ sudo docker exec --user www-data nextcloud-aio-nextcloud php occ app:disable dctistafftimekeepingapp
dctistafftimekeepingapp 1.0.2 disabled
luca@debian-eos:/srv/docker-data/volumes/nextcloud_aio_nextcloud/_data/custom_apps/dctistafftimekeepingapp$ sudo docker exec --user www-data nextcloud-aio-nextcloud php occ app:enable dctistafftimekeepingapp
dctistafftimekeepingapp 1.0.2 enabled
```
- Nextcloud could automatically detect a database migration, switching the whole container into a maintenance mode, requiring the user to run a full system update which is done using:
```bash
luca@debian-eos:/srv/docker-data/volumes/nextcloud_aio_nextcloud/_data/custom_apps/dctistafftimekeepingapp$ sudo docker exec --user www-data nextcloud-aio-nextcloud php occ upgrade
No upgrade required.

Note: This command triggers the upgrade actions associated with a new version. The new version's updated source files must be deployed in advance.
See the upgrade documentation: https://docs.nextcloud.com/server/33/go.php?to=admin-update for more information.
```

`<name>`, `<summary>`, `<description>`, `<author>` - used for describing the app and the information that is displayed in the Nextcloud Apps page

```xml
<namespace>DCTIStaffTimekeepingApp</namespace>
```
- This is the PHP namespace of the app, and it is used to organize the code of the app using PHP autoloading.
- PHP autoloading automatically uses `require` for the dependent files based on the namespace
- All Nextcloud custom apps automatically use the prefix `\OCA\` + app namespace specified here (`\OCA\DCTIStaffTimekeepingApp`)
- Any class in the `lib/` directory gets this prefix + class name, as a result, the full namespace is `\OCA\DCTIStaffTimekeepingApp\MyClass`
- Internal directories of this directory automatically get their corresponding namespace prefix (ex. `\OCA\DCTIStaffTimekeepingApp\Controller\PageController`)
- A class can be imported using the `use` keyword: `use \OCA\DCTIStaffTimekeepingApp\Controller\PageController;`

```xml
<dependencies>
    <nextcloud min-version="31" max-version="40"/>
</dependencies>
```
- This specifies the minimum and maximum versions of Nextcloud that the app is compatible with
- In case a user tries to install the app on a Nextcloud instance with a version outside this range, the app will not be installed or it will be disabled
- The versions can be changed to fit the current Nextcloud version, but it is recommended to update the running Nextcloud version to these versions for best compatibility

```xml
<navigations>
		<navigation>
			<id>dctistafftimekeepingapp</id>
			<name>Timekeeping</name>
			<route>dctistafftimekeepingapp.page.index</route>
			<icon>app.svg</icon>
			<type>link</type>
		</navigation>
	</navigations>
```
- This block specifies for the Nextcloud instance how the app should present itself in the Nextcloud sidebar
`<name>` - the name that will be displayed in the Nextcloud sidebar
`<icon>` - the icon that will be displayed in the Nextcloud sidebar, it must be placed in the `img/` directory
`<route>` - this is the route that will be called when the user clicks on the app icon; it follows the format: `<app-id>.<controller-class>.<method>`; in this case, the route `dctistafftimekeepingapp.page.index` will call the `index()` method of the `PageController` class in the `DCTIStaffTimekeepingApp` namespace (basically, this loads the main page of the app); the route is also defined via PHP attributes (`#[FrontpageRoute]`), which forwards the request to the `index()` method of the `PageController` class

## [lib/AppInfo/Application.php](../lib/AppInfo/Application.php)

This is the bootstrapping class, it is the entry point of the app, the class that Nextcloud reads when loading the app.
After Nextcloud reads `info.xml` it instantiates the `Application` class and then it calls the `boot()` method.
```php
class Application extends App implements IBootstrap
```
- `extends App` - the class extends the `App` class from the `OCP\AppFramework` namespace, which provides basic app functionality
- `implements IBootstrap` - the class implements the `IBootstrap` interface from the `OCP\AppFramework\Bootstrap` namespace, which provides the `boot()` method and the `register()` method which are called by Nextcloud during the app loading process in order to register the app and its components with Nextcloud; `register()` is called first to register the routes, services, event listeners, app info, etc. and then `boot()` is called which performs some additional configuration and initialization steps for the app, internally by Nextcloud; `boot()` is called once when the app is installed and enabled, and then it is called again every time Nextcloud starts, if the app is enabled.

```php
	public function __construct() {
		parent::__construct(self::APP_ID); // call parent class constructor with the application id
	}

	/**
	 * Lazily loads the app's Composer autoloader only when Excel-processing services are instantiated,
	 * avoiding PhpSpreadsheet autoload overhead on unrelated Nextcloud requests.
	 */
	private static function ensureVendorAutoload(): void {
		$autoloadPath = __DIR__ . '/../../vendor/autoload.php';
		if (file_exists($autoloadPath)) {
			require_once $autoloadPath;
		}
	}
```
- `parent::__construct(self::APP_ID)` - this calls the constructor of the parent class (`App`) and passes the app id as an argument; the app id is defined in `info.xml` as `dctistafftimekeepingapp`.
- **PSR-4 Autoloading (`lib/`):** Nextcloud automatically resolves all classes inside `lib/` under the `\OCA\DCTIStaffTimekeepingApp\` namespace, so manual `require_once` calls for app classes are not needed.
- **Lazy Composer Autoloading (`ensureVendorAutoload()`):** Instead of loading `vendor/autoload.php` eagerly inside `__construct()` on every Nextcloud request, `ensureVendorAutoload()` is invoked inside `register()` only when `TimetableDataService` or `DocumentDataService` (which depend on `PhpSpreadsheet`) are instantiated by the DI container. `__DIR__` is the current directory of the file, so `__DIR__ . '/../../vendor/autoload.php'` points to the `autoload.php` file in the `vendor` directory created by Composer when running `composer install` or `composer update`.
*Composer (https://getcomposer.org/) is a PHP dependency manager:*
- *The libraries that the project needs are specified in `composer.json`; after adding new dependencies to the `composer.json` file, the `composer install` command must be run in the project directory to install the new dependencies*
- *`composer.lock` locks the exact versions of the packages it installed*
- *Composer automatically generates an autoload script (`vendor/autoload.php`), this file uses PHP autoloading to load the classes of the dependencies; for example, `PhpSpreadsheet` is a library that provides classes for working with Excel files, and it is loaded lazily via `ensureVendorAutoload()` when an Excel service is requested*
- So basically, `ensureVendorAutoload()` loads all the Composer packages required for Excel processing on demand without slowing down unrelated Nextcloud requests.
- `vendor/autoload.php` is the entry point for loading the Composer packages and is automatically generated by Composer
(https://getcomposer.org/doc/01-basic-usage.md)

```php
public function register(IRegistrationContext $context): void {
	$context->registerService(TimetableDataService::class, static function (): TimetableDataService {
		self::ensureVendorAutoload();
		return new TimetableDataService();
	});

	$context->registerService(DocumentDataService::class, static function ($c): DocumentDataService {
		self::ensureVendorAutoload();
		return new DocumentDataService($c->get(ITempManager::class));
	});
}

public function boot(IBootContext $context): void {
}
```
*In each installed and enabled app that has an `Application` class that also implements `IBootstrap`, the `register` method will be called. This method receives a context argument* *via which the app can prime the dependency injection container and register other services lazily, e.g. by calling `$context->registerService(...)`. The emphasis is on* *laziness. At this very early stage of the process lifetime, no other apps nor all of the server components are ready. Therefore the app must not try to use anything except* *the API provided by the context. That shall ensure that all apps can safely run their registration logic before any services are queried (instantiated) from the DI container* *or related code is run.*
*Nextcloud will load groups of certain apps early, e.g. filesystem or session apps, and other later.*
*Nextcloud will query the app’s `Application` class (again), no matter whether it implements `IBootstrap` or not.*
*Nextcloud will invoke the `boot` method of every `Application` instance that implements `IBootstrap`. At this stage you may assume that all registrations via `IBootstrap::register` have completed.*
*Any code that should run once for every Nextcloud process goes into the `boot` method of an app’s `Application` class.*
(https://docs.nextcloud.com/server/latest/developer_manual/app_development/bootstrap.html)

*Routes can be visualized using the following Nextcloud AIO command:
```bash
# this returns all routes for the app, filtered by the app name
luca@debian-eos:/srv/docker-data/volumes/nextcloud_aio_nextcloud/_data/custom_apps/dctistafftimekeepingapp$ sudo docker exec --user www-data nextcloud-aio-nextcloud php occ route:list | grep dctistafftimekeepingapp
| dctistafftimekeepingapp.activity.deleteactivity                               | DELETE                 | /apps/dctistafftimekeepingapp/activities/delete                                                                         |
| dctistafftimekeepingapp.activity.deleteallactivities                          | DELETE                 | /apps/dctistafftimekeepingapp/activities/delete-all                                                                     |
| dctistafftimekeepingapp.activity.getactivities                                | GET                    | /apps/dctistafftimekeepingapp/activities                                                                                |
| dctistafftimekeepingapp.activity.saveactivities                               | POST                   | /apps/dctistafftimekeepingapp/activities/save-bulk                                                                      |
| dctistafftimekeepingapp.activity.saveactivity                                 | POST                   | /apps/dctistafftimekeepingapp/activities/save                                                                           |
| dctistafftimekeepingapp.document.downloadannex                                | GET                    | /apps/dctistafftimekeepingapp/download/annex                                                                            |
| dctistafftimekeepingapp.document.downloadmonthlytimesheet                     | GET                    | /apps/dctistafftimekeepingapp/download/monthly-timesheet                                                                |
| dctistafftimekeepingapp.document.uploadexcel                                  | POST                   | /apps/dctistafftimekeepingapp/upload-excel                                                                              |
| dctistafftimekeepingapp.page.index                                            | GET                    | /apps/dctistafftimekeepingapp/     
```

## [lib/Controller/PageController.php](../lib/Controller/PageController.php)

This is the controller class that handles the main page of the app; the request to the main page of the app is forwarded by the route defined by the annotation `#[FrontpageRoute(verb: 'GET', url: '/')]`.
This is the main page that will load the frontend application; in this case, the frontend is a Vue.js application, and the controller also injects sanitized initial user state on page load.

```php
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
```
- This is a constructor that is used to inject services into the controller; in this case, it is injecting `IEventDispatcher`, `IInitialState`, and `IUserSession`; the services are injected into the constructor using Nextcloud's dependency injection container.
- `IRequest` - requests interface; provides information about the current request
- `IEventDispatcher` - event dispatcher interface; provides a way to dispatch events
- `OCP\AppFramework\Services\IInitialState` - modern initial state interface (replacing the deprecated `OCP\IInitialStateService`); provides a way to inject initial state data into the frontend template
- `IUserSession` - user session interface; provides the authenticated Nextcloud user (`$user->getUID()`, `$user->getDisplayName()`)
- `string $appName` - the name of the application; this is passed to the constructor by the `App` class

```php
#[NoCSRFRequired]
#[NoAdminRequired]
#[FrontpageRoute(verb: 'GET', url: '/')]
```
- `#[NoCSRFRequired]` - This annotation indicates that this `GET` page-render route does not require CSRF protection; CSRF protection is a security measure that prevents cross-site request forgery attacks (all mutating API routes in the app enforce CSRF protection)
- `#[NoAdminRequired]` - This annotation indicates that this route does not require Nextcloud admin privileges; No Admin Required
- `#[FrontpageRoute(verb: 'GET', url: '/')]` - This annotation indicates that this route is defined by a GET request and the URL is "/"

### `index(?string $getParameter = null): TemplateResponse`
The `index` method is a method that is called when the frontend application is launched using the Nextcloud sidebar; this method is responsible for rendering the main page of the app and providing initial state data for the frontend:
- `@param ?string $getParameter` - optional parameter that can be passed to the route using `?getParameter=value` in the browser URL (ex. a file path)
- `@return TemplateResponse` - the response that is returned to the frontend, loading the frontend Vue app (basically returns an HTML page with the Vue app embedded in it), `templates/index.php` is the template file that is used to render the main page of the app

Since the app uses Nextcloud's reference/sidebar integration, `$this->eventDispatcher->dispatchTyped(new RenderReferenceEvent());` is used to tell Nextcloud that the app initializes its internal reference rendering.
In addition, `index()` reads the active user from `IUserSession` and registers `$this->initialState->provideInitialState('currentUser', ['uid' => $user !== null ? $user->getUID() : '', 'displayName' => UserIdentityHelper::resolveUserDisplayName($user)])`. This passes a clean `{ uid, displayName }` payload to the frontend while guaranteeing that Active Directory / `user_ldap` UUIDs (36-character GUIDs) are never exposed as readable staff display names.

## [templates/index.php](../templates/index.php)

This is called by `return new TemplateResponse(Application::APP_ID, 'index');` from `PageController::index()` and loads the frontend Vue.js application. 
It loads up the required scripts using `\OCP\Util::addScript(...)` and styles using `\OCP\Util::addStyle(...)` in order for the Nextcloud frontend to render the built Vue app. `APP_ID . '-main'` is basically the name of the main JavaScript/TypeScript file and the main CSS file after the build process (`js/dctistafftimekeepingapp-main.js`). The same happens for the compiled css in the `css/` directory.
```php
<div id="dctistafftimekeepingapp"></div>
```
This is what's known as a mount point for the Vue.js app, which will be rendered in this div. Vue.js completely takes over this div and renders the frontend application in it, with injection.

```mermaid
graph TD
    %% Initial Request
    User((Browser / User)) -- "Clicks App Icon (GET /)" --> Router[Nextcloud Router]
    Router -- "Matches #[FrontpageRoute]" --> Controller[PageController.php]
    
    %% Controller to Template
    Controller -- "return TemplateResponse('index')" --> Template[templates/index.php]
    
    %% The Template (The Stage)
    subgraph "The Stage (Nextcloud Template)"
        Template -- "addScript()" --> JS[Loads Compiled JS<br/>from js/ folder]
        Template -- "addStyle()" --> CSS[Loads Compiled CSS<br/>from css/ folder]
        Template -- "Provides Mount Point" --> Div[div#dctistafftimekeepingapp]
    end
    
    %% Vue Takes Over
    JS -. "Execution" .-> Vue{Vue.js App}
    Div -. "Target" .-> Vue
    CSS -. "Styling" .-> Vue
    
    %% Final Result
    Vue -- "Takes Full Control & Renders UI" --> User
    
    %% Future Interactions
    Vue -- "Subsequent API Calls (Axios)" --> OtherControllers[Other Controllers<br/>e.g., ActivityController]

    %% Styling for better look
    classDef vue fill:#41b883,stroke:#35495e,stroke-width:2px,color:#fff;
    classDef php fill:#777bb3,stroke:#333,stroke-width:2px,color:#fff;
    classDef template fill:#e3663b,stroke:#333,stroke-width:2px,color:#fff;
    
    class Vue vue;
    class Controller,Router,OtherControllers php;
    class Template,Div,JS,CSS template;
```

## [lib/Controller/ActivityController.php](../lib/Controller/ActivityController.php)

All controllers use the `Controller` class as their parent class, which is a base class for all controllers in Nextcloud; this class provides common functionality to all controllers, such as request handling and response helpers. In order to use additional Nextcloud services, the required dependencies must be injected into the constructor of the controller.

Instead of rendering a page, `ActivityController` provides an API for receiving data from the frontend (through HTTP requests) and writing and reading to the database, returning JSON responses.
The `ActivityController` class uses the following injected services:
- `IUserSession $userSession` - User session object that contains information about the current user; the methods in the class resolve the authenticated user via `$this->userSession->getUser()` so all reads and mutations are strictly scoped to the server-side session UID (preventing IDOR).
- `ActivityService $activityService` - Service that handles activity-related operations, providing validation, per-user caching, recurring series rescheduling, and CRUD operations regarding activities; the activity objects/entities are prepared and handled within this service.
- `IDBConnection $dbConnection` - Database connection used to manage explicit transactions (`beginTransaction()`, `commit()`, `rollBack()`).
- `LoggerInterface $logger` - Nextcloud's PSR-3 logger used to record unexpected server-side exceptions internally without leaking stack traces to clients or writing ad-hoc debug files to disk.
- `ILockingProvider $lockingProvider` - Nextcloud's locking provider (backed by Redis or DB) used to acquire an exclusive per-user lock (`dctistafftimekeepingapp/activities/{uid}`) around every mutating operation.

All methods in this class return a `DataResponse` object; this is a Nextcloud built-in class for returning JSON data.

**Security & Concurrency Guarantees:**
- **CSRF Protection:** All mutating endpoints (`POST /activities/save`, `POST /activities/save-bulk`, `DELETE /activities/delete`, `DELETE /activities/delete-all`) enforce Nextcloud's built-in CSRF validation (`#[NoCSRFRequired]` is omitted; `@nextcloud/axios` automatically includes Nextcloud's `requesttoken`).
- **Per-User Locking & Transactions (`READ-COMMITTED`):** The private helper `executeWithUserLockAndTransaction()` retries up to 10 times (`100 ms` backoff) to acquire an exclusive lock per user (returning HTTP `409 Conflict` if another mutation is still in progress), evicts stale in-memory cache via `ActivityService::clearUserCache()`, starts a database transaction, commits on success, rolls back on any `\Throwable`, and guarantees lock release in `finally`.
- **Safe Error Handling:** Input/validation errors (`\InvalidArgumentException`) return HTTP `422 Unprocessable Entity` with a clear message; unexpected server errors are logged via `$this->logger->error()` and return generic HTTP `500` error messages.

### `getActivities(): DataResponse`

When the Vue.js frontend first loads up, it always calls this method to get the activities for the current user from the database and return them to the frontend in JSON format.
This method responds to an HTTP `GET` request via the route: `/activities`.
Based on the current Nextcloud session, it validates the user using `$this->userSession->getUser()`. If the user is not logged in, it returns an error JSON array with HTTP `403`. If the user is logged in, it calls the `getActivitiesForUser()` method of the `ActivityService` class to get the activities for the current user. The `getActivitiesForUser()` method returns an array of formatted activities for the current user, which is then returned to the frontend using Nextcloud's built-in `DataResponse`. In case of an unexpected error, it logs the exception via `$this->logger` and returns a generic error JSON array (HTTP `500`).

The pattern `Validate User -> Validate Payload -> Lock & Transaction -> Try to perform action -> Return JSON response (or error)` is used throughout the `ActivityController` class.

### `saveActivity(): DataResponse`

This is where all the data input from the Add/Edit frontend modals ends up, handling a single activity save, not a bulk one.
This method responds to a CSRF-protected HTTP `POST` request via the route: `/activities/save`.
The method validates the active user session first and resolves a UUID-safe fallback staff display name using `UserIdentityHelper::resolveUserDisplayName($user)`.

PHP doesn't natively know how to read JSON from the request. Vue.js sends the activity data in JSON format through Axios. To read the JSON data from the request body, we use `file_get_contents('php://input')` to read the raw data from the request body and then `json_decode($rawBody, true)` to decode the JSON data into an array.

```php
$rawBody = file_get_contents('php://input');
$body = json_decode($rawBody, true);
```
*`php://input` is a read-only stream that allows you to read raw data from the `POST` request body, and `json_decode($rawBody, true)` decodes the JSON data into an array.*
*PHP provides a number of miscellaneous I/O streams that allow access to PHP's own input and output streams, the standard input, output and error file descriptors, in-memory and disk-backed temporary file streams, and filters that can manipulate other file resources as they are read from and written to.*
*`php://input` is a read-only stream that allows you to read raw data from the request body.*
(https://www.php.net/manual/en/wrappers.php.php)

Crucially, JSON decoding and required-field validation happen **before** acquiring the user lock or opening a database transaction so that malformed payloads immediately return HTTP `422` without ever leaving an open transaction.
The decoded array is then broken down into each **required** activity variable: `$activity`, `$type`, `$day`, `$startTime`, `$endTime`. A `$courseData` array is created with the required and optional values received from the frontend or given safe defaults (`id`, `activity`, `type`, `location`, `staff`, `day`, `start_time`, `end_time`, `duration_hours`, `week_key`, `edit_scope`, `parent_activity_id`).
The `edit_scope` is used to determine if the activity is a singular one (current instance only) or a weekly/recurring one. The valid values for `edit_scope` are: `'current'` (singular, modifies only this specific occurrence) and `'all'` (weekly/recurring, modifies the entire series). The value for `parent_activity_id` is the ID of the parent activity if it is part of a recurring series; when `edit_scope === 'current'`, it is explicitly set to `null` so the edited occurrence is cleanly decoupled from the recurring series and becomes a standalone activity.
If the activity is a new one, the incoming `id` from the request body is `null`. The ID will be assigned by the database upon creation of the new activity (`INSERT` in database table `dctistaff_activities`).
If the activity is an existing one, the incoming `id` will be the ID of the existing activity in the database (`UPDATE` in database table `dctistaff_activities`).

Inside `executeWithUserLockAndTransaction()`, the method passes `$courseData` and `$fallbackStaff` to `ActivityService::saveActivity()` to perform server-side validation, overlap checking, and the necessary `INSERT` or `UPDATE`, returning the saved entity. Once this operation succeeds, `$this->dbConnection->commit()` permanently saves all changes to the database.
The method returns a success JSON array (`{ "success": true, "activity_id": ... }`) with the ID of the saved activity because Vue.js needs to know the newly assigned ID to update the frontend state.
If an `\InvalidArgumentException` occurs (validation or time overlap), the transaction is rolled back and HTTP `422` is returned; if any other `\Throwable` occurs, the transaction is rolled back, logged via `$this->logger`, and a generic HTTP `500` error is returned so incomplete or corrupted data is never left in the database.

### `saveActivities(): DataResponse`

This method works similarly to `saveActivity()`, except it saves multiple bulk activities atomically using `ActivityService`.
This method responds to a CSRF-protected HTTP `POST` request via the route: `/activities/save-bulk`.
It first validates the user session, extracts and decodes the JSON payload from the `POST` request body (`php://input`), and validates that the payload is valid JSON **before** locking or starting a transaction. Instead of expecting a single set of activity details, it expects a list of activities, each with its own details:
```php
$rawBody = file_get_contents('php://input');
$body = json_decode($rawBody, true);
$courses = $body['courses'] ?? $body;
```
The activities may arrive from the frontend as an array or a JSON-encoded string of an array; the method handles both cases and validates that the resulting list is a non-empty array of course objects.
Then, inside a single `executeWithUserLockAndTransaction()` block, it starts a database transaction using `$dbConnection` and iterates through the `$courses` array, calling `ActivityService::saveActivity()` for each entry (with the user's UUID-safe `$fallbackStaff`). The method collects the IDs of all saved activities in `$savedIds` and returns `{ "success": true, "saved_ids": [...] }` to the frontend using `DataResponse`.
After the loop, `$this->dbConnection->commit()` commits the transaction and permanently saves all changes to the database. In case of any error (validation error `422`, lock conflict `409`, or unexpected failure `500`), `rollBack()` undoes the entire batch so partial imports are never committed.

### `deleteActivity(int|string $id, string $scope = 'current'): DataResponse`

This method responds to a CSRF-protected HTTP `DELETE` request via the `/activities/delete` route, taking two parameters: the ID of the activity to delete and the scope of the deletion. The valid scope values are `'current'` or `'all'` (any other value returns HTTP `422`).
Nextcloud reads the parameter values directly from the URL (ex. `/activities/delete?id=45&scope=all`) and associates them with the method parameters by injecting them.
The `$scope` parameter selects between deleting only the current instance of the activity (`'current'`) or all instances of the recurring activity series in the calendar (`'all'`).
The method begins by validating the user session and `$scope`. Then, inside `executeWithUserLockAndTransaction()`, it calls `ActivityService::deleteActivity((int)$id, $userId, $scope)` to perform the deletion atomically and returns a simple JSON array (`{ "success": true }`) with the result of the operation.

### `deleteAllActivities(): DataResponse`

This method responds to a CSRF-protected HTTP `DELETE` request via the `/activities/delete-all` route.
The request is sent by the frontend when the user clicks on the "Reset" button of the calendar, which deletes all activities for the current user.
Like `deleteActivity()`, it begins by validating the user session and then executes `ActivityService::deleteAllActivitiesForUser($userId)` inside `executeWithUserLockAndTransaction()`, returning a simple JSON array (`{ "success": true }`) with the result of the operation.

## [lib/Controller/DocumentController.php](../lib/Controller/DocumentController.php)

This controller class is used mainly for Excel file read/write operations. It depends on `TimetableDataService` for timetable data parsing and extracting the activities, and on `DocumentDataService` for generating the annex and monthly timesheet documents. It also uses `ActivityService` to get the activities saved in the database, `ITempManager` (an internal Nextcloud utility class for managing temporary files), `IUserSession`, and `LoggerInterface`.

The document generation methods `downloadAnnex()` and `downloadMonthlyTimesheet()` in this class use `DataDownloadResponse` to return the generated Excel file to the frontend. `DataDownloadResponse` is a Nextcloud class that is used to return a file to the frontend in order for the browser to download it. It takes three parameters: the file content (a string containing the file data), the file name (the name of the file to be downloaded), and the file type (the MIME type of the file).

The method `uploadExcel()` uses `DataResponse` to return the extracted activities from an uploaded Excel file. `DataResponse` is a Nextcloud class that is used to return a JSON response to the frontend.

Three private helpers keep validation consistent across download endpoints:
- `resolveSafeDocumentUserName(IUser $user): string` — checks the optional `userName` query parameter via `UserIdentityHelper::sanitizeDisplayName()`, falling back to `UserIdentityHelper::resolveUserDisplayName($user)` and **never** falling back to an AD/LDAP UUID UID.
- `resolveValidatedMonthYear(): ?array` — extracts `month` and `year` (defaulting to the current date in `Europe/Bucharest` via `UserIdentityHelper::bucharestNow()`) and validates `1 <= month <= 12` and `2000 <= year <= 2100` (returning HTTP `400` if invalid).
- `decodeJsonArrayParam(string $paramName, string $default = ''): array` — safely decodes JSON array query parameters (`observations`, `leaves`), returning `[]` on blank or malformed input.

### `downloadAnnex(): DataDownloadResponse`

This method responds to an HTTP `GET` request via the `/download/annex` route. Along with the request, the frontend provides: `userName`, `observations` filled in by the user, current `month` and `year`, and optional `catholicEaster` (disabled by default; fixed Romanian and Orthodox Easter/Pentecost holidays always apply).
It validates the user session (HTTP `403` if unauthenticated), validates `month` and `year` (HTTP `400` if out of range), gets all activities for the user from the database, generates an annex template using `DocumentDataService`, and returns a `DataDownloadResponse` containing the file content, the sanitized file name, and the file MIME type.

The method resolves `$username` through `resolveSafeDocumentUserName($user)`. If a valid `userName` query parameter is provided, it is sanitized and used; otherwise, the user's Nextcloud display name from the user session is used (and if the user comes from AD/LDAP without a readable display name, the 36-character UUID is explicitly suppressed rather than written into the document). For the download filename, `UserIdentityHelper::sanitizeFilenamePart($username, 'Cadru_Didactic')` replaces spaces and unsafe characters with underscores (falling back to `'Cadru_Didactic'` if empty or a UUID), producing `Anexa_Pontaj_{month}_{year}_{safeName}.xlsx`.
The `observations` are extracted from the request (transmitted as URL parameters) and decoded from JSON format into a PHP array via `decodeJsonArrayParam()`. These observations will be filled in at the bottom of each weekly annex sheet.
The `catholicEaster` parameter is parsed via `UserIdentityHelper::isTruthyParam()` so Catholic Easter/Pentecost holidays are excluded only when explicitly requested.
The activities of the user are extracted from the database using `ActivityService::getActivitiesForUser($userId)`.
`DocumentDataService::generateAnnexTemplate()` is then called with the extracted activities, observations, username, month, year, and `$includeCatholicEaster`, returning the path to the generated temporary annex file.
`DataDownloadResponse` doesn't take the temp file on disk created by `generateAnnexTemplate()`, but rather the content of the file. So `downloadAnnex()` reads the file content using `file_get_contents()` and passes it to `DataDownloadResponse`, guaranteeing that the temporary file is always deleted with `@unlink()` in a `finally` block (even if an exception occurs). Any unexpected failure is logged via `$this->logger` and returns a generic HTTP `500` error response. When `DataDownloadResponse` is returned to the frontend, it triggers the download of the annex file in the browser because Nextcloud sets the `Content-Disposition` header to `attachment` and the `Content-Type` header to `application/vnd.openxmlformats-officedocument.spreadsheetml.sheet`.

### `downloadMonthlyTimesheet(): DataDownloadResponse`

This method responds to an HTTP `GET` request via the `/download/monthly-timesheet` route.
The method is similar to `downloadAnnex()`, performing the same session, `month`/`year`, and UUID-safe username/filename validation (`Pontaj_{month}_{year}_{safeName}.xlsx`), but receives a different set of parameters filled in from the Document Settings section of the frontend: `academicRank` (the academic rank of the staff), `crtNumber` (the ID placed in the table of the timesheet document), `orthodoxEaster` (optional Orthodox Easter metadata), `catholicEaster` (optional boolean flag via `UserIdentityHelper::isTruthyParam()`, disabled by default), `observations` (JSON array), and `leaves` (JSON array of `{ start, end }` periods for the `Concedii Cd` summary table on the `Zile_libere+CO` sheet).
All these parameters are extracted from the request via `getParam()` / `decodeJsonArrayParam()`. After that, `ActivityService::getActivitiesForUser($userId)` fetches all activities for the current user, and `DocumentDataService::generateMonthlyTimesheetTemplate()` generates the workbook. It uses the same `try`/`catch`/`finally` logic as `downloadAnnex()` to log errors internally, guarantee temp-file cleanup, and trigger the browser download by returning a `DataDownloadResponse`.

### `uploadExcel(): DataResponse`

This method responds to a CSRF-protected HTTP `POST` request (`#[NoCSRFRequired]` is omitted) via the `/upload-excel` route. It returns a JSON response with the extracted activities from the uploaded parsed Excel file using `TimetableDataService`. The frontend uses this method to get the activities from the uploaded Excel file and display them for the user to review and edit before saving them to the database and moving on to the calendar.

The method starts by validating the authenticated user session **first** (`$this->userSession->getUser()`, returning HTTP `403` immediately if unauthenticated before inspecting any uploaded files). Next, it obtains the uploaded file via `$this->request->getUploadedFile('file')` and validates that:
- a file was uploaded and PHP did not report an upload error (`UPLOAD_ERR_OK`),
- the file size does not exceed `MAX_UPLOAD_BYTES` (`10 MB`, returning HTTP `413 Payload Too Large` if exceeded),
- the file has a `.xlsx` extension (returning HTTP `400` otherwise).

It then uses `ITempManager` to create a temporary file and moves the uploaded file to it (`move_uploaded_file()`). This temporary file is passed to `TimetableDataService::extractTimetableData()`, which parses and extracts all valid timetable activities and returns them so the frontend can display them for review and editing. The response returns `{ "user": UserIdentityHelper::resolveUserDisplayName($user), "status": "success", "data": ... }` (ensuring AD/LDAP UUIDs are never returned as a display name).
The `finally` block guarantees that the temporary file is always deleted (`@unlink()`) to avoid leftover disk files. Validation errors (`\InvalidArgumentException`) return HTTP `422`, while unexpected exceptions are logged internally via `$this->logger` and return a generic HTTP `500` error message.

## [lib/Data/DocumentDataService.php](../lib/Data/DocumentDataService.php)

This class is used by the `DocumentController` class to generate Excel files (annex and monthly timesheet) and for other document related operations. It uses the `PhpSpreadsheet` library to generate the Excel files.
Generation of an Excel file involves (a lot of) manual method calls of the `PhpSpreadsheet` library. The `PhpSpreadsheet` library provides a set of classes and methods that allow you to create and manipulate Excel files. It is a powerful library that allows you to create complex Excel files with various formatting and features. Documentation: https://phpspreadsheet.readthedocs.io/en/latest/. Each detail is handled by the method in this library: formatting of each cell, merging of cells, fonts, borders, alignment, and value injection.
Because the usage of the library is quite extensive in my code (and that's why there are so many lines of code here), I will give some examples of use cases of the most used methods of the library:
- **Instantiating the spreadsheet and managing sheets:**
```php
$spreadsheet = new Spreadsheet(); // instantiating the spreadsheet (an Excel workbook object)
$sheet = $spreadsheet->getActiveSheet(); // get the default sheet
$newSheet = $spreadsheet->createSheet(); // create an additional sheet
$newSheet->setTitle('TCMDD-săpt-1'); // set sheet title
```
- **Writing values to cells:**
```php
$sheet->setCellValue('A1', 'Universitatea Politehnica Timișoara');
// can also include line breaks if WrapText is enabled
$sheet->setCellValue('A7', "Nume și prenume\ncadru didactic");
```
- **Safe writing of user-supplied strings (`setSafeUserCell`):**
```php
// Force explicit string type and mark quotePrefix when leading '=', '+', '-', or '@' appears
$sheet->setCellValueExplicit($coord, $clean, DataType::TYPE_STRING);
if ($clean !== '' && preg_match('/^[\s]*[=+\-@]/u', $clean) === 1) {
    $sheet->getStyle($coord)->setQuotePrefix(true);
}
```
This protects staff names, academic ranks, `Nr. Crt.`, observations, leave labels, and unknown activity abbreviations against Excel Formula Injection while preventing `PhpSpreadsheet`'s formula parser from crashing when an observation begins with `=`.
- **Writing formulas to cells:**
```php
// Strings starting with '=' are automatically interpreted as formulas by PhpSpreadsheet and Excel
$sheet->setCellValue('B3', '=DATE(anul,luna,1)');

// Formulas can also be stored in an associative array and applied iteratively across cells
$monthFormulas = [
    'B6' => '=IF(WEEKDAY(primazi,1)=1,primazi,primazi-WEEKDAY(primazi,1)+8)',
    'B10' => '=IFERROR(TEXT(DAY(primazi),"00")&"…"&TEXT(DAY(duminică1),"00"),"")',
];
foreach ($monthFormulas as $cell => $formula) {
    $sheet->setCellValue($cell, $formula);
}
```
- **Defining global Named Ranges and Named Formulas:**
```php
// Registers named cell ranges that formulas across any sheet can reference (e.g. 'anul', 'luna', 'primazi')
$spreadsheet->addNamedRange(new NamedRange('anul', $lunaSheet, '$B$1'));
$spreadsheet->addNamedRange(new NamedRange('luna', $lunaSheet, '$B$2'));
$spreadsheet->addNamedRange(new NamedRange('primazi', $lunaSheet, '$B$3'));

// Registers a workbook-level NamedFormula array constant for active public holiday serial dates
$spreadsheet->addNamedFormula(
    new NamedFormula('sarbatori', null, '{' . implode(',', $holidaySerials) . '}')
);
```
- **Merging cells:**
```php
$sheet->mergeCells('C4:I4'); // merges all cells from C4 to I4 into a single cell
```
- **Styling fonts (bold/italic, font family, font size):**
```php
// setting bold font for a specific cell
$sheet->getStyle('E5')->getFont()->setBold(true);
// setting global default font family and size for the entire spreadsheet
$sheet->getParent()->getDefaultStyle()->getFont()->setName('Calibri')->setSize(11);
```
- **Adjusting column widths and row heights:**
```php
$sheet->getColumnDimension('A')->setWidth(18); // set column width
$sheet->getRowDimension(4)->setRowHeight(40); // set row height
```
- **Aligning text and wrapping:**
```php
$sheet->getStyle('A7')->getAlignment()
    ->setWrapText(true) // allow text to break on a new line
    ->setHorizontal(Alignment::HORIZONTAL_CENTER)
    ->setVertical(Alignment::VERTICAL_CENTER);

```
- **Adding borders and background colors:**
```php
$sheet->getStyle('A1:B10')->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
$sheet->getStyle('A1:B1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFD9D9D9');
```
- **Applying multiple styles at once using arrays:**
```php
$thinBorder = [
    'borders' => [
        'allBorders' => [
            'borderStyle' => Border::BORDER_THIN,
            'color' => ['argb' => '000000'],
        ],
    ],
];
$sheet->getStyle('A1:C10')->applyFromArray($thinBorder);
```
- **Rotating text vertically:**
```php
$sheet->getStyle('E7')->getAlignment()->setTextRotation(90); // rotates text 90 degrees upwards
```
- **Changing font color:**
```php
$sheet->getStyle('W15')->getFont()->getColor()->setARGB('FFFF0000'); // makes the text red
```
- **Toggling gridlines visibility:**
```php
$sheet->setShowGridlines(true); // or false to hide the default Excel cell grid
```

- **Saving the generated file:**
```php
$writer = new Xlsx($spreadsheet);
// Instruct Excel to calculate all formulas upon opening instead of precalculating during file creation
$writer->setPreCalculateFormulas(false);
$writer->setForceFullCalc(true);
$writer->save($tempFilePath); // saves the physical file to the server disk
```
Both `generateAnnexTemplate()` and `generateMonthlyTimesheetTemplate()` configure `setPreCalculateFormulas(false)` and `setForceFullCalc(true)` so Excel/LibreOffice recalculates all formulas reliably on open and user-supplied text starting with `=` never triggers server-side formula parser errors.

This class has two main functions for the two main documents generated by this app: `generateAnnexTemplate()` and `generateMonthlyTimesheetTemplate()`. Beside extensive usage of the `PhpSpreadsheet` library, they also have various helper methods that are used to generate the documents, such as `getPublicHolidaysForYear()`, `getWeeksForMonth()`, `getOrthodoxEasterDate()`, `getCatholicEasterDate()`, `getWorkingDays()`, `setSafeUserCell()`, `buildHolidaysSheet()`, and `buildCustomMonthSheet()`.

### `generateAnnexTemplate(...): string`

This is the method which generates the annex by building its template and injecting the data into the template.
It returns the path of the generated temporary file in which the generated Excel file is stored.
The steps the method follows are:
1. Validate parameters — defaulting `month` and `year` to `UserIdentityHelper::bucharestNow()` (`Europe/Bucharest`) and resolving `$includeCatholic` via `UserIdentityHelper::isTruthyParam($catholicEaster)`
2. Instantiate the main spreadsheet and create a separate sheet for each week in the month (the weeks are calculated using the `getWeeksForMonth` helper method from this class)
3. The template is created visually using the `buildSheet` method in this class
4. The spreadsheet is saved to the server disk as a temporary file using `ITempManager` with `setPreCalculateFormulas(false)` and `setForceFullCalc(true)`
5. The method then returns the path to the temporary file which contains the generated annex Excel file.

The generated annex uses active Excel formulas for weekly totals and cross-sheet references:

- sheets are named `TCMDD-săpt-1` through `TCMDD-săpt-6`;
- header row 8 clearly displays the days of the week and dates (`D8:J8` for Monday through Sunday, with `C7:C8` merged above the 08–22 time slots);
- each daily total in row 23 (`D23:J23`) uses `COUNTIF` with the activity patterns (`A I*`, `A II`, `B`, `C`, and `D*`) to dynamically count worked hours, while `A23:C23` is merged for the label "Total ore lucrate:";
- the weekly grand total is placed in the signature column `K23` using `=SUM(D23:J23)`;
- the workbook defines the named ranges `upt`, `dep`, and `titular`, linking the university header and staff name across all weekly sheets.

The generator calculates initial activity placement in PHP, while the daily and weekly total cells remain formulas in the downloaded workbook so they recalculate immediately after editing in Excel or LibreOffice.

### `getWeeksForMonth(int $year, int $month): array`

(https://www.php.net/manual/en/class.datetime.php)
The `DateTime` PHP library is pretty useful for manipulating dates because it understands English keywords. The weeks in the timekeeping documents must be strict, meaning that the weeks must start on a Monday and end on a Sunday.
The method computes the month bounds in the `Europe/Bucharest` timezone, finds the Monday of the week containing the 1st of the month, and creates weeks of 7 days until the end of the month is included in a week.
It then returns an array of weeks, where each week is an array of 7 `DateTime` objects representing the days of the week (from Monday to Sunday), along with an `index` and a `key` for each week.
The week key is represented in the format `2026-6-1` (year-month-week index) so it can be matched with the `week_key` column in the `dctistaff_activities` table from the database.

### `buildSheet(...): void`

This method is called for every sheet representing a week in the annex.
`PhpSpreadsheet` library was used as described in the examples above in order to format the sheets based on the example annex documents I received from my coordinator.
1. The static layout and headers are constructed using the library, writing the staff name into `A9` via `setSafeUserCell()` so it is protected against formula injection.
2. Fill in the days of the week headers (`D8:J8`).
3. Initialize all the time slots (`08-09`..`21-22`) with `'-'`.
4. Mapping each monthly timesheet activity sub-category to an annex category (ex. `"Curs" => "A I (C)"`, `"Documentare pentru cercetare" => "B"`, plus legacy `"cap. A II" => "A II"`, `"cap. B" => "B"`, `"cap. C" => "C"`), initializing daily totals, loading active public holidays via `getPublicHolidaysForYear($year, $includeCatholic)` (fixed Romanian + Orthodox Easter/Pentecost by default, plus Catholic Easter/Pentecost only when `$includeCatholic` is `true`), and identifying non-working activities which should not count in the timekeeping.
5. Injecting the activities in the cells:
    - Filtering the activities for the current week from the total activities array by matching their week key to the current week key for the sheet (week keys are represented in the format `2026-6-1`; activities are stored in the database with their corresponding `week_key` so they are extracted this way by the `ActivityService` class)
    - For each activity, it determines the exact calendar date (the `DateTime` object) based on the name index of the day, which allows it to check for active public holidays and overlapping months before injecting the data.
    - For each activity, it injects the data in the appropriate cell (ex. if the activity type is "Curs" and is on a Monday, it will be injected in column `D`; each column from `D` to `J` corresponds to a weekday)
    - The time slots for each activity are calculated based on the `start_time` and `end_time` of the activity (the times are split into one-hour intervals)
    - If an activity takes three hours, for example, it must take over three cells (down the rows from `start_time`) in the annex table
    - The activities are placed in the table starting from under the header row (row 9 - baseRow) to the last row above the daily totals row (row 22)
    - I use the following formula to find the right row for each activity: `targetRow = baseRow + (currentHour - baseHour)`, where `baseHour` is 8 (because the timetable starts at 08:00) and `baseRow` is 9 (because row 9 is the first row of the timetable grid in the Excel template), so the formula becomes `$targetRow = 9 + ($currentHour - 8)`
    - Then I concatenate the current column letter corresponding to the day of the activity and the obtained `$targetRow` from the formula above, and set the obtained cell value to the abbreviation of the category of the activity (via `setSafeUserCell()` for safety)
    - If the activity is not a leave, the hours of the activity are counted in the daily totals of the respective day (right under the cells for hour 21:00)
    - **Delegation days (`Deplasare internă` / `Deplasare externă`)**: Delegation days take absolute precedence over the day. Any other activities scheduled on that same day are skipped. An 8-hour block (08:00 - 16:00, rows 9 to 16) is injected with the abbreviation `DI` or `DE`, remaining time slots are filled with `'-'`, and the daily total for that day is set to 8 hours.
6. Adding more formatting, writing `COUNTIF` daily totals (`D23:J23`) and `=SUM(D23:J23)` weekly grand total (`K23`), and building the legend (`L7:N23`, which is hardcoded data found in every sheet, formatted and injected).
7. Adding the observations section, starting from row `$startRow = 25`; looping through the passed observations list as argument and injecting each observation into the sheet row by row via `setSafeUserCell()`.

### `generateMonthlyTimesheetTemplate(...): string`

This method generates the monthly timesheet (`Pontaj_*.xlsx`) which specifies how many worked hours the user has per month, for each activity and for each week in one sheet. It also includes two other sheets: one for calculating the current days of the month (`Luna`) and one for keeping track of the non-working days of the year, such as faculty leave periods (`Concedii Cd`) and national holidays (`Zile_libere+CO`).
`PhpSpreadsheet` was again used extensively to generate this spreadsheet.

1. Instantiate spreadsheet and format layout of the main sheet (`Pontaj` - hours per week per activity), fill in the headers with title and month period (computed in `Europe/Bucharest`).
2. Each column (ex. `A`, `B`, `C`, ..., `W`) in this sheet (beside `Nr. Crt`, `"Zile / săptămâni"`, `"Nume și prenume\n cadru didactic"`, `"Grad didactic"`) is mapped to an activity sub-category (ex. `ore Curs`, ...).
3. Each table column header is formatted and styled (including 90-degree vertical rotation on `E7:W7`).
4. Under the headers set the first day of the month and last day of the month.
5. Index each table column header (`0..22`) in the sheet under the period row.
6. Map each activity type to the column in the table (`E..T`) where its worked hours will be counted, including legacy type mappings (`cap. A II -> L`, `cap. B -> M`, `cap. C -> T`).
7. Load the centralized list of active public holidays via `getPublicHolidaysForYear($year, $includeCatholic)` — always including the 12 fixed Romanian legal holidays and Orthodox Easter/Pentecost holidays (via `getOrthodoxEasterDate()`), and including Catholic Easter/Pentecost holidays (via `getCatholicEasterDate()`) only when `$includeCatholic` is `true`.
8. The rows of the table in this sheet each represent a week in the current month, while the columns of the table each represent the worked hours for the respective activity type in that week (ex. in the column for `ore Curs` (lectures) you will see the sum of hours the user has in lectures for that respective week):
    - Each row starts with the index (`Nr. Crt`), the week range (`Zile / săptămâni`), the name of the staff member (`Nume și prenume\n cadru didactic`), and their academic rank (`Grad didactic`).
    - A loop that goes through each week of the current month (calculated again with `getWeeksForMonth()`) injects the worked hours for each activity in each week.
    - The week range label (ex. `01…05`) is calculated by first filtering the 7 days of the current week to keep only the dates belonging to the current month.
    - Calculates the working days in the week excluding weekends and active public holidays in order to compute the expected working hours for each week (this is the number in red placed at the end of each row in column `W`): `$expectedHours = $workingDaysInWeek * 8;` (and a monthly total of required working hours is also computed).
    - Filtering the activities for the current week from the total activities array by matching their week key to the current week key for the sheet (week keys are represented in the format `2026-6-1`; activities are stored in the database with their corresponding `week_key` so they are extracted this way by `ActivityService`).
    - **Delegation days handling**: If any day in the week has a delegation activity (`Deplasare internă` or `Deplasare externă`), delegation takes precedence over that day. Any other activities falling on that same day are skipped. For each delegation day in the week, Column `S` (`Zile Delegație`) is incremented by 1 (counting days, not hours), 8 hours are added to Column `V` (`TOTAL ore`), and the delegation type is noted in Column `U` (`Observații`).
    - The duration of each other activity is added to its corresponding cell in the table based on its sub-category; since each sub-activity is mapped to its corresponding column letter in `$typeToColumn` and the row is tracked by `$currentRow` (incrementing for each week), the durations are summed cleanly per category and added to the weekly total in column `V`.
    - A week total is also calculated.
    - An observation text is added in the observation column for that week (column `U`); this is done for non-working activities (leaves) and delegation days, displaying info about them if they occur in the current week.
    - A grand month total is also calculated.
9. More formatting and injecting `crtNumber` (`A10` uses numeric type when digits-only, otherwise `setSafeUserCell()`), `userName` (`C10` via `setSafeUserCell()`), `academicRank` (`D10` via `setSafeUserCell()`), grand totals, etc.
10. Adding general observations from the frontend via `setSafeUserCell()`.

After this process, the `Luna` and `Zile_libere+CO` sheets are instantiated and created using the helper functions `buildCustomMonthSheet()` and `buildHolidaysSheet()`, respectively.

The monthly workbook preserves the functional formulas needed by the generated document. The `Luna` sheet contains formulas for `B3`, the Sunday/Monday date table (`B6:G7`), and the weekly intervals (`B10:B15`); cells outside the selected month are left empty and `G7` is intentionally unused. The `Pontaj` sheet uses formulas for `B5`, `B8`, `B10:B15`, and weekly totals `V10:V15`, which sum the editable weekly cells in `E:T` and `S`. The total row (`E:W`, except `U`, e.g. `E15:V15` and `W15` for a 5-week month) also uses `=SUM(...)` formulas across all generated week rows, ensuring both individual activity category totals and monthly grand totals recalculate dynamically when weekly cells are edited. Normed hours are calculated once per valid week row in `W10:W15` using `=NETWORKDAYS(start,end,sarbatori)*8` (with `EOMONTH(primazi,0)` for a final partial week), where `sarbatori` is registered as an invisible workbook-level `NamedFormula` array constant of active public holiday Excel serial dates so `NETWORKDAYS` automatically deducts Romanian public holidays without adding any extra columns to `Luna`. Unused cells such as `V16`, `W16`, `X16`, and `V100` are not generated. The workbook is written with `setPreCalculateFormulas(false)` and `setForceFullCalc(true)` so edits to the activity cells update the weekly totals immediately when opened in Excel or LibreOffice. The leave total (`=SUM(D4:D{n})`) is placed on the actual total row in `Zile_libere+CO`, immediately after the validated leave periods. Named ranges `anul`, `luna`, `primazi`, `duminică1`–`duminică6`, `luni2`–`luni6`, and `săptămâna1`–`săptămâna6` connect these formulas across sheets.

### `getPublicHolidaysForYear(int $year, bool $includeCatholicEaster = false): array`

Centralizes Romanian public holiday computation for `$year` across the Annex, Monthly Timesheet, `Zile_libere+CO`, and `sarbatori` `NamedFormula`. It always includes the 12 fixed legal holidays and Orthodox Good Friday / Easter / Easter Monday / Pentecost / Whit Monday, and appends Catholic Easter / Pentecost holidays only when `$includeCatholicEaster` is `true`. Overlapping holidays on the same calendar date (for example when Orthodox and Catholic Easter coincide) are merged cleanly and sorted chronologically.

### `getOrthodoxEasterDate(int $year): \DateTime`

This helper method calculates the exact date of Orthodox Easter Sunday for a given year in the `Europe/Bucharest` timezone. It uses Carl Friedrich Gauss's Easter algorithm (also known as the Computus algorithm) adapted for the Julian calendar. Because the initial calculation yields a date in the old Julian calendar, a `+13 days` offset is added at the end to correctly convert it into the modern Gregorian calendar (an offset valid for the years 1900 to 2099). The resulting `DateTime` object is used to dynamically establish the national holidays (Good Friday, Easter Monday, Pentecost, Whit Monday) that depend on it.
More info here: https://en.wikipedia.org/wiki/Date_of_Easter#Gauss'_Easter_algorithm

### `getCatholicEasterDate(int $year): \DateTime`

This helper method calculates the exact date of Catholic (Gregorian) Easter Sunday for a given year in the `Europe/Bucharest` timezone. It uses the Meeus/Jones/Butcher algorithm (often referred to as the Anonymous Gregorian algorithm). Unlike the algorithm used for Orthodox Easter, this calculation natively yields a date directly in the modern Gregorian calendar, meaning no additional offset or conversion is required at the end. The returned `DateTime` object serves the same purpose: dynamically establishing Catholic-specific holidays when the optional Catholic Easter checkbox is enabled.
More info here: https://en.wikipedia.org/wiki/Date_of_Easter#Anonymous_Gregorian_algorithm

### `buildHolidaysSheet(...): void`

This helper method dynamically constructs the `Zile_libere+CO` (Holidays & Leaves) sheet in the monthly timesheet document. It serves a dual purpose: listing all active official public holidays for the generated year and displaying the user's requested leave periods (`Concedii Cd`) along with the actual working days consumed.

1. Calls `getPublicHolidaysForYear($year, $includeCatholic)` to retrieve the sorted, de-duplicated array of active holidays for `$year` (each entry already carries its formatted date/name, background color, text color, and date object; overlapping dates are merged automatically).
2. Formats and styles the template of the sheet using the `PhpSpreadsheet` library like in the examples above.
3. Validates every entry in `$leaves` (from the frontend's `{ start, end }` inputs), ensuring both dates parse cleanly in `Europe/Bucharest` and strictly enforcing `start <= end` (invalid or reversed ranges are safely skipped). Multi-year spans (such as December–January) load holidays for every year covered by the leave span.
4. Starts a loop until `$maxRows = max(count($holidays), count($validLeaves))` to populate the holidays table in columns `A` and `B`.
5. For each validated leave period, computes the working days consumed using `getWorkingDays(...)` (excluding weekends and active public holidays):
    - The formatted leave period `[start] - [end]` is written safely to column `C` via `setSafeUserCell()`.
    - The numeric working day count is written to column `D` with the number format `0" zile"`.
    - Immediately below the last validated leave row, the `Total` row uses `=SUM(D4:D{lastRow})` so Excel recalculates the leave total dynamically if the user edits a cell.

### `buildCustomMonthSheet(Worksheet $sheet, array $weeks, int $month, int $year): void`

This helper method dynamically constructs the `Luna` (Month) sheet in the monthly timesheet document. This sheet displays the year, month, first day of month, and the date of Sunday and Monday of each week in the month. (Active public holiday serial dates are registered separately at the workbook level via the `sarbatori` `NamedFormula`, keeping `Luna` free of extra holiday columns.)

The method starts by writing the year, month, and first day of the month (`=DATE(anul,luna,1)`) at the top of the sheet. Styling and formatting are then applied to this section using `PhpSpreadsheet` like in the examples above.

The Sunday-Monday (`DL`) table is then formatted and styled the same way, positioned in cells from `B6` to `G8`. The size of this table may vary based on how many weeks are in the current month. The method uses an efficient algorithm (in `Europe/Bucharest`) to extract all Sundays and Mondays of the month. It sets a cursor to the 1st of the month, advances it day-by-day until it hits the first Sunday (`format('N') === 7`), and then jumps forward in 7-day increments (`+7 days`) to collect the rest of the Sundays. The exact same process is repeated to collect all Mondays (`format('N') === 1`). A loop iterates through each column of the `DL` table, writing dynamic Excel formulas for each active Sunday and Monday in the month (leaving out-of-month cells blank and keeping `G7` intentionally unused) and formatting the cells as `dd.mm.yyyy`.

The last section of this sheet represents a summarized table of the day intervals for each week in the current month (`B10:B15`). A header is added and the section is filled with dynamic interval formulas referencing `primazi`, `duminică1`–`duminică6`, and `luni2`–`luni6` so only dates belonging to the current month are shown. For example, if the 1st of the month is on a Thursday, then the first week will start on that Thursday and end on that Sunday, and the next week will start on the following Monday and end on the following Sunday; a week starting on the 30th of the previous month and ending on the 5th of the current month will only display `01…05`. The rest of this code block involves formatting and styling using `PhpSpreadsheet`.

### Diagram of annex generation and result:

```mermaid
graph TD
    A[Start: generateAnnexTemplate] --> B{Month and year provided?}
    B -- No --> C[Default to current date]
    B -- Yes --> D[Call getWeeksForMonth]
    C --> D
    D --> E[Instantiate Spreadsheet]
    
    E --> F[Loop: For each Week]
    
    subgraph buildSheet_logic
        G[Create/Select Sheet and set title]
        H[Set structure, dimensions, and titles]
        I[Draw table headers and Date columns]
        J[Initialize grid with placeholders]
        K[Filter activities for current week]
        L[Process Activities]
        M[Write Daily and Grand Totals]
        N[Draw Legend]
        O[Apply Colors and Borders]
        P[Write Observations at the bottom]
        
        G --> H --> I --> J --> K --> L
        L --> M --> N --> O --> P
    end
    
    F --> G
    
    P --> U{More weeks?}
    U -- Yes --> F
    U -- No --> V[Set active sheet to 0]
    V --> W[Save file using Xlsx writer]
    W --> X[Return Temp File Path]
```

- **A sheet example of the resulted Annex:**

![Annex Result Example](./screenshots/annex_result_example.png)

### Diagram of monthly timesheet generation and result:

```mermaid
graph TD
    A[Start: generateMonthlyTimesheetTemplate] --> B[Init Spreadsheet and Main Sheet]
    B --> C[Draw Document Headers]
    C --> D[Render Complex Rotated Table Headers]
    D --> E[Compute Easter and Combine Holidays]
    E --> F[Init GrandTotals Array]
    
    F --> G[Loop: For Each Week]
    
    subgraph weekly_aggregation
        G --> H{Are days in current month?}
        H -- No --> G
        H -- Yes --> I[Compute Expected Hours for week]
        I --> J[Filter Activities for Week]
        J --> K[Iterate Activities]
        K --> L[Map type to Column Letter]
        L --> M[Sum durations per category]
        M --> N[Write Week Interval Row and Category Sums]
        N --> O[Accumulate into GrandTotals]
    end
    
    O --> P{More weeks?}
    P -- Yes --> G
    P -- No --> Q[Draw Grand Total Row]
    
    Q --> R[Apply Master Styling and Borders]
    R --> S[Append Observations]
    S --> T[Create Luna Sheet]
    T --> U[Create Zile Libere Sheet]
    U --> V[Save Xlsx and Return Path]
```

- **An example of the resulted Monthly Timesheet:**

![Monthly Timesheet Timekeeping Example](./screenshots/monthly_timesheet_timekeeping_example.png)
![Monthly Timesheet Month Example](./screenshots/monthly_timesheet_month_example.png)
![Monthly Timesheet Holidays & Leaves Example](./screenshots/monthly_timesheet_holidays_and_leaves_example.png)

## [lib/Data/TimetableDataService.php](../lib/Data/TimetableDataService.php)

This is the class that extracts all the important data from the uploaded `.xlsx` file using the `extractTimetableData()` method, which returns all the activities from the faculty timetable in a structured format and involves the usage of the `PhpSpreadsheet` library, this time for parsing (https://phpspreadsheet.readthedocs.io/en/latest/).

This class is called directly by `DocumentController::uploadExcel()`.

### `extractTimetableData(string $tempFilePath): array`

The method first checks if the uploaded file from the frontend exists and has the correct format by checking its MIME type. *.xlsx* files are simply *.zip* archives which contain different metadata (*.xml* files) about the workbook. The file is valid only if its MIME type is `application/zip` or the official Microsoft MIME type `application/vnd.openxmlformats-officedocument.spreadsheetml.sheet`. If validation fails, the temporary file is deleted immediately and `\InvalidArgumentException` is thrown without echoing raw binary file bytes back to the client.
`sharedStrings.xml` contains all the text content in the *.xlsx* file, so for this app, this is where the most valuable data lives — such as lecture names, the name of the staff that holds the lecture, and the time intervals.
```bash
.
├── _rels
├── [Content_Types].xml
├── docProps
│   ├── app.xml
│   └── core.xml
└── xl
    ├── _rels
    │   └── workbook.xml.rels
    ├── sharedStrings.xml
    ├── styles.xml
    ├── theme
    │   └── theme1.xml
    ├── workbook.xml
    └── worksheets
        ├── sheet1.xml
        ...
        └── sheet15.xml

7 directories, 23 files
```
*(The content of an `.xlsx` file)*

The easiest way to parse a `.xlsx` file in PHP is by using the `PhpSpreadsheet` library. Regular expressions are also used during the parsing and data extraction process because the timetable files made by the faculty's staff do not explicitly use a strict standardized format. To keep RAM and CPU usage low under concurrent uploads, the file is loaded with `\PhpOffice\PhpSpreadsheet\Reader\Xlsx` configured with `setReadEmptyCells(false)` and `setIncludeCharts(false)` (deliberately **not** calling `setReadDataOnly(true)`, because that would discard `mergeCells` metadata needed to compute multi-hour durations). Worksheet dimensions are defensively capped at `MAX_ROWS = 500` and `MAX_COLS = 150`, and `$sheet->cellExists()` is checked before reading cells so empty cells are never instantiated in memory. In the `finally` block, `$spreadsheet->disconnectWorksheets()` and `@unlink($tempFilePath)` explicitly break circular references and free both memory and temporary files. `$courses` will contain the successfully extracted and parsed courses while `$unparsed` will contain the unsuccessfully parsed non-trivial cells, for debugging purposes.

I discovered that the faculty's timetable includes hidden sheets which contain the timetables of previous years (probably used as an example to write the current sheet). So I added a check (`$sheet->getSheetState() !== Worksheet::SHEETSTATE_VISIBLE`) to skip hidden sheets. The method loops through the spreadsheet, sheet by sheet, extracts the dimensions of each sheet (`$highestRow` and `$highestColumn`, clamped by `MAX_ROWS` and `MAX_COLS`), and skips empty sheets. For every sheet, it iterates through its rows. For each row in column `B` (where the time intervals normally sit in the faculty timetable format), it checks whether the cell holds a valid time interval using the flexible regex `/^(\d{1,2})(?:[:.]00)?\s*[-–]\s*(\d{1,2})(?:[:.]00)?$/u` (matching formats like `8-9`, `08-09`, `08 - 09`, `08–09`, `08:00-09:00`, or `8.00-9.00`). Valid slots (`8 <= start <= 21`, `start < end <= 22`) are normalized to `HH-HH` and stored in `$currentTime`.

| Regex Component | Description |
| :--- | :--- |
| `^` | Asserts the start of the string. |
| `(\d{1,2})` | Matches 1 or 2 digits for the start/end hour (`8..22`). |
| `(?:[:.]00)?` | Optionally matches `:00` or `.00` without capturing it. |
| `\s*[-–]\s*` | Matches a literal hyphen (`-`) or en-dash (`–`) with optional surrounding spaces. |
| `$` | Asserts the end of the string. |

A new day is detected when reaching a new `08:00` block (`$slotStart === 8 && $currentTime !== $normalizedTime`). `$currentDayIndex` is incremented each time a new day is reached during parsing, and the actual current day (`$currentDay`) is determined from `$daysOfWeek` (`Monday`..`Sunday`) by accessing the day at that index.

Activities are extracted starting from column `C` (column index 3) of the sheet. Activities that are longer than one hour are spread down across multiple merged rows. Rather than scanning all merged ranges for every cell, `buildMergeMap()` pre-indexes every merged range once per worksheet into an `O(1)` associative lookup table mapping each cell coordinate to `['topLeft' => string, 'duration' => int]`. If the parsing loop reaches a cell address that belongs to a merged block, but it is not the top-left anchor (`$mergeInfo['topLeft']`), the loop skips to the next cell. Without this logic, a 3-hour course (`10-13`) would be extracted three times at `10-11`, `11-12`, and `12-13`, which would be incorrect.
```php
$mergeInfo = $mergeMap[$cellAddress] ?? null; // O(1) lookup from pre-indexed merge map
if ($mergeInfo !== null && $cellAddress !== $mergeInfo['topLeft']) {
    continue;
}
```

The PHP method `preg_match()` is used to match regular expressions against the extracted cell text. The regex `/^(.*?)\s*\(\s*(c|s|l|p|curs[^)]*|sem(?:inar)?[^)]*|lab(?:orator)?[^)]*|pr(?:oiect)?[^)]*)\s*\)(.*)$/ui` expects timetable data in the format `[Course Name] ( [Type] ) [Everything Else]` and splits the text into `$courseName`, `$activityType` (normalized to `c`/`s`/`l`/`p` via `normalizeActivityType()`), and `$remainder`. Organizational labels (like `"Seria 2 (D)"`, `"Anul 3"`, `"Grupa 1"`) are skipped.

| Regex Component | Description |
| :--- | :--- |
| `u` | Unicode mode |
| `i` | Case-insensitive |
| `(.*?)` | Any character (`.`), zero or more times (`*`), non-greedy (`?`) — captures everything from the beginning up to the type parentheses |
| `\s*` | Matches optional whitespace before, inside, or after the parentheses |
| `(c\|s\|l\|p\|curs[^)]*\|sem(?:inar)?[^)]*\|lab(?:orator)?[^)]*\|pr(?:oiect)?[^)]*)` | Matches short codes (`c`, `s`, `l`, `p`) or full/abbreviated Romanian labels (`curs`, `sem`/`seminar`, `lab`/`laborator`, `pr`/`proiect`) |
| `\)` | Matches the closing parenthesis |
| `(.*)` | Captures everything after the parenthesized label |

The `$remainder` string contains data such as the room/location and the staff member of the activity. Multiple possibilities for location data are checked using regular expressions: `/(?:sala|room)\s+([^,]+)/ui` looks for the word `"sala"` or `"room"` (for example, `"sala B515"` saves `"B515"` as `$location` and removes `"sala B515"` from `$remainder`), `/^([A-Z][0-9]{1,3}[a-zA-Z]?|SPM[0-9]{3}|P[0-9]+|S[0-9]+|D1|ASPC.*?|30[0-9]CP)$/ui` looks for direct matches based on the locations legend provided in the timetable, and `/\s([A-Z][0-9]{1,3}[a-zA-Z]?|SPM[0-9]{3}|P[0-9]+|S[0-9]+|D1|ASPC.*?|30[0-9]CP)$/ui` looks for the location at the end of the string.

The next piece of data extracted from `$remainder` is the staff name (`$staffName`). First, unnecessary trailing notes are split off using `preg_split()` with `/(sapt|week|luni|marti|miercuri|joi|vineri|monday|tuesday|wednesday|thursday|friday)/i`. After that, comma-separated metadata and unnecessary whitespace or punctuation are trimmed to isolate the staff name.

Based on the merged cell height stored in `$mergeInfo['duration']` (defaulting to `1` for unmerged cells), the end hour is calculated as `$endHour = min(22, $startHour + $durationHours)` and `$durationHours = max(1, $endHour - $startHour)` so activities are always clamped within the valid `08:00–22:00` timetable grid. Extracted `activity`, `staff`, and `location` strings are truncated to 255 UTF-8 characters via `mb_substr(..., 0, 255, 'UTF-8')` so bulk inserts never fail under MariaDB strict mode.

For duplicate prevention, the method computes an `md5()` hash on the extracted course tuple to generate a unique `$key` and inserts unique entries into `$courses`. Cells that fail the activity regex (and are non-trivial, i.e., longer than 15 characters, not purely uppercase alphanumeric codes, and not containing `"sala"`) are recorded in `$unparsed` via the `else` branch for diagnostics. If no courses were extracted from the entire workbook, `\InvalidArgumentException` is thrown.
```php
$courses[$key] = [
    'activity' => $courseName,
    'type' => $activityType,
    'staff' => $staffName,
    'location' => $location,
    'day' => $currentDay,
    'time' => $formattedTimeRange,
    'duration_hours' => $durationHours,
    'sheet_name' => $sheetName,
];
```
Unparsed content is added to `$unparsed`:
```php
$unparsed[] = "[Sheet: $sheetName, Day: $currentDay, Time: $currentTime] Unknown format: " . $text;
```
The frontend receives the following payload:
```php
[
    'status' => 'OK',
    'extracted_count' => count($courses),
    'unparsed_count' => count($unparsed),
    'courses' => array_values($courses),
    'debug_unparsed' => array_values(array_unique($unparsed)),
];
```

### `buildMergeMap(Worksheet $sheet, int $maxRow, int $maxCol): array`

This private helper pre-indexes every merged cell range from `$sheet->getMergeCells()` into an `O(1)` associative lookup map keyed by cell coordinate (`['topLeft' => string, 'duration' => int]`). For each range (e.g., `"C5:C7"`), it converts the top-left and bottom-right coordinates into column and row indices, calculates the row span (`$duration = max(1, ($brRow - $tlRow) + 1)`), clamps the indexed bounds to `$maxRow` and `$maxCol` to protect against malformed spreadsheets with oversized merges, and populates every coordinate inside the block. This replaces repeated linear scans over all merged ranges per cell and directly provides both the anchor check and the hour duration.

### `normalizeActivityType(string $rawType): string`

Normalizes matched parenthesized type markers (`curs*`, `sem*`/`seminar*`, `lab*`/`laborator*`, `pr*`/`proiect*`) to canonical short codes (`c`, `s`, `l`, `p`) used consistently by the frontend importer and activity mapping.

## [lib/Util/UserIdentityHelper.php](../lib/Util/UserIdentityHelper.php)

Provides centralized identity sanitization, filename safety, boolean parameter parsing, and timezone helpers shared across `PageController`, `ActivityController`, `ActivityService`, `DocumentController`, and `DocumentDataService`.

### `isUuid(?string $value): bool`

Detects 36-character Active Directory / `user_ldap` UUID/GUID strings (with or without surrounding curly braces) using `UUID_REGEX` (`/^\{?[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\}?$/i`).

| Regex Component | Description |
| :--- | :--- |
| `^\{?` / `\}?$` | Anchors matching optional surrounding curly braces `{...}`. |
| `[0-9a-f]{8}-([0-9a-f]{4}-){3}[0-9a-f]{12}` | Standard 8-4-4-4-12 hexadecimal UUID segments (case-insensitive via `i`). |

### `sanitizeDisplayName(?string $name, ?string $uid = null): string` & `resolveUserDisplayName(?IUser $user): string`

Strips control characters, rejects raw UUID strings or cases where `user_ldap` falls back to returning `$user->getUID()` as the display name, and guarantees that an AD/LDAP UUID is never returned as a readable staff name in the UI, database `staff` field, or exported Excel documents.

### `sanitizeFilenamePart(?string $value, string $fallback = 'Cadru_Didactic'): string`

Sanitizes staff names for `Content-Disposition` download filenames by rejecting UUIDs, replacing whitespace and unsafe path/header characters with `_`, collapsing repeated underscores, truncating to 80 UTF-8 characters, and falling back to `'Cadru_Didactic'` if the resulting name is empty.

### `isTruthyParam(mixed $value): bool` & `bucharestNow(): \DateTimeImmutable`

- `isTruthyParam()` consistently converts `'0'`, `'false'`, `'no'`, `'off'`, `'null'`, and empty values to `false` (used for the optional `catholicEaster` query parameter).
- `bucharestNow()` returns the current timestamp in `Europe/Bucharest` instead of Nextcloud's default `UTC` PHP timezone, avoiding month/year rollover mismatches around midnight at the end of a month.
