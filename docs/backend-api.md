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
- [lib/Data/TimetableDataService.php](#libakovdataservicephp)


The backend is implemented as a Nextcloud app written in PHP. It uses the Nextcloud API to interact with the Nextcloud platform.

### High-Level Backend Architecture

```mermaid
graph TD
    User((User / Browser))
    
    subgraph Nextcloud_Core [Nextcloud Core]
        NC[Nextcloud App Manager]
        Router[Nextcloud Router]
    end
    
    subgraph App_Initialization [App Initialization]
        InfoXML[appinfo/info.xml - Metadata and Routes]
        AppPHP[AppInfo/Application.php - Bootstrap]
    end
    
    subgraph Controllers
        PageCtrl[PageController - Serves Frontend]
        ActCtrl[ActivityController - JSON API]
        DocCtrl[DocumentController - Files API]
    end
    
    subgraph Services
        ActSvc[ActivityService - Database CRUD]
        TimeSvc[TimetableDataService - Extract Excel]
        DocSvc[DocumentDataService - Generate Excel]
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
    Vue -.->|Async API Calls| ActCtrl
    Vue -.->|Upload / Download| DocCtrl
    
    ActCtrl -->|Reads / Writes| ActSvc
    DocCtrl -->|Uses| TimeSvc
    DocCtrl -->|Uses| DocSvc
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
    <nextcloud min-version="31" max-version="32"/>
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
`<route>` - this is the route that will be called when the user clicks on the app icon; it follows the format: `<app-id>.<controller-class>.<method>`; in this case, the route `dctistafftimekeepingapp.page.index` will call the `index()` method of the `PageController` class in the `DCTIStaffTimekeepingApp` namespace (basically, this loads the main page of the app); the route is also defined in `appinfo/routes.php`, this forwards the request to the `index()` method of the `PageController` class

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
		parent::__construct(self::APP_ID);

		// ensuring PhpSpreadsheet and other composer packages are loaded
		require_once __DIR__ . '/../../vendor/autoload.php';
	}
```
- `parent::__construct(self::APP_ID)` - this calls the constructor of the parent class (`App`) and passes the app id as an argument; the app id is defined in `info.xml` as `dctistafftimekeepingapp`
- `require_once __DIR__ . '/../../vendor/autoload.php';` - this line ensures that the composer packages are loaded before the rest of the app code is executed; `__DIR__` is the current directory of the file, so `__DIR__ . '/../../vendor/autoload.php'` points to the `autoload.php` file in the `vendor` directory; the `vendor` directory is created by composer when running `composer install` or `composer update` 
*Composer (https://getcomposer.org/) is a PHP dependency manager:*
- *The libraries that the project needs are specified in `composer.json`; after adding new dependencies to the `composer.json` file, the `composer install` command must be run in the project directory to install the new dependencies*
- *`composer.lock` locks the exact versions of the packages it installed*
- *Composer autmatically generates an autoload script (`vendor/autoload.php`), this file uses PHP autoloading to load the classes of the dependencies; for example, `PhpSpreadsheet` is a library that provides classes for working with Excel files, and it is loaded using `require_once __DIR__ . '/../../vendor/autoload.php';`*
- So basically, the require_once line just loads all the composer packages required for the app to run
- `vendor/autoload.php` is the entry point for loading the composer packages and is automatically generated by composer
(https://getcomposer.org/doc/01-basic-usage.md)

```php
public function register(IRegistrationContext $context): void {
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

This is the controller class that handles the main page of the app; the request to the main page of the app is forwarded by the route defined by the annotation `#[FrontpageRoute(verb: 'GET', url: '/')]`
This is the main page that will load the frontend application; in this case, the frontend is a Vue.js application.

```php
	public function __construct(
		string $appName, 
		IRequest $request,
		IEventDispatcher $eventDispatcher,
		IInitialState $initialStateService) {
			parent::__construct($appName, $request);
			$this->eventDispatcher = $eventDispatcher;
			$this->initialStateService = $initialStateService;
	}
```
- This is a constructor that is used to inject services into the controller; in this case, it is injecting the `IEventDispatcher` and `IInitialState` services; the services are injected into the constructor using the `__construct()` method.
- `IRequest` - requests interface; provides information about the current request
- `IEventDispatcher` - event dispatcher interface; provides a way to dispatch events
- `IInitialState` - initial state interface; provides a way to provide initial state to the frontend
- `string $appName` - the name of the application; this is passed to the constructor by the `App` class

```php
#[NoCSRFRequired]
#[NoAdminRequired]
#[FrontpageRoute(verb: 'GET', url: '/')]
```
- `#[NoCSRFRequired]` - This annotation indicates that this route does not require CSRF protection; CSRF protection is a security measure that prevents cross-site request forgery attacks
- `#[NoAdminRequired]` - This annotation indicates that this route does not require Nextcloud admin privileges; No Admin Required
- `#[FrontpageRoute(verb: 'GET', url: '/')]` - This annotation indicates that this route is defined by a GET request and the URL is "/"

### `index(string? getParameter): TemplateResponse`
The `index` method is a method that is called when the frontend application is launched using the Nextcloud sidebar; this method is responsible for rendering the main page of the app and providing initial state data for the frontend
- `@param ?string $getParameter` - optional parameter that can be passed to the route using `?getParameter=value` in the browser URL (ex. a file path)
- `@return TemplateResponse` - the response that is returned to the frontend, loading the frontend vue app (basically returns an HTML page with the vue app embedded in it), `templates/index.php` is the template file that is used to render the main page of the app
Since the app uses a Nextcloud internal sidebar, `$this->eventDispatcher->dispatchTyped(new RenderReferenceEvent());` is used to tell Nextcloud that the app will use an internal sidebar, and that it will be injected into its internal Javascript/HTML code.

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

All controllers use the `Controller` class as its parent class, which is a base class for all controllers in Nextcloud; this class provides common functionality to all controllers, such as the ability to dispatch events and the ability to get the current user session. In order to use these tools the required services must be injected into the constructor of the controller.

Instead of rendering a page, `ActivityController` provides an API for receiving data from the frontend (through HTTP requests) and writing and reading to the database, returning JSON responses.
The ActivityController class uses the following tools:
- `IUserSession $userSession` - User session object that contains information about the current user, the methods in the class need to know who the current user is by using getters from `$userSession` in order to obtain the user name or id
- `ActivityService $activityService` - Service that handles activity-related operations, providing CRUD operations regarding activities; the activity objects/entities are prepared and handled within this service
All methods in this class return a `DataResponse` object; this is a Nextcloud built-in class for returning JSON data.

### `getActivities(): DataResponse`

When the Vue.js frontend first loads up, it always calls this method to get the activities for the current user from the database and returning them to the frontend in JSON format.
This method responds to a HTTP `GET` request via the route: `/activities`
Based on the current Nextcloud session it validates the user using `$this->userSession->isLoggedIn()`. If the user is not logged in, it returns an error JSON array. If the user is logged in, it calls the `getActivitiesForUser()` method of the `ActivityService` class to get the activities for the current user. The `getActivitiesForUser()` method of the `ActivityService` class returns a JSON array of activities for the current user. The JSON array is then returned to the frontend using Nextcloud's built-in method for returning JSON responses called `DataResponse`, where the JSON array is embedded within it. In case of error it returns a JSON array containing the error details.

The pattern `Validate User -> Try to perform action -> Return JSON response (or error)` is used throughout the `ActivityController` class.

### `saveActivity(): DataResponse`

This is where all the data input from the Add/Edit frontend modals ends up, handling a single activity save, not a bulk one.
This method responds to a HTTP `POST` request via the route: `/activities/save`.
The method validates the user, and then begins a database transaction using the `$dbConnection` database connection. 

PHP doesn't natively know how to read JSON from the request. Vue.js sends the activity data in JSON format through Axios. To read the JSON data from the request body, we use `file_get_contents('php://input')` to read the raw data from the request body and then `json_decode($rawBody, true)` to decode the JSON data into an array.

```php
$rawBody = file_get_contents('php://input');
$body = json_decode($rawBody, true) ?? [];
```
*`php://input` is a read-only stream that allows you to read raw data from the `POST` request body, and `json_decode($rawBody, true)` decodes the JSON data into an array.*
*PHP provides a number of miscellaneous I/O streams that allow access to PHP's own input and output streams, the standard input, output and error file descriptors, in-memory* and disk-backed temporary file streams, and filters that can manipulate other file resources as they are read from and written to.*
*`php://input` is a read-only stream that allows you to read raw data from the request body.*
(https://www.php.net/manual/en/wrappers.php.php)
The array is then broken down into each **required** activity variables: `$activity`, `$type`, `$day` `$ startTime`, `$endTime`. `$courseData` array is then created with the required and other optional values which can be received from the frontend or be given default values. (`'id'`, `'activity_name'`, `type`, `location`, `staff`, `day`, `start_time`, `end_time`, `duration_hours`, `week_key`, `edit_scope`, `parent_activity_id`)
The `'edit_scope'` is used to determine if the activity is a singular one (current instance only) or a weekly/recurring one. The valid values for `'edit_scope'` are: `'current'` (singular, modifies only this specific occurrence) and `'all'` (weekly/recurring, modifies the entire series). The value for `'parent_activity_id'` is the id of the parent activity if it is part of a recurring series; it is set to null if it becomes a singular standalone activity.
If the activity is a new one, the incoming id from the request body is `null`. The id will be assigned by the database upon creation of the new activity. (`INSERT` in database table `activities`)
If the activity is an existing one, the incoming id will be the id of the existing activity in the database. (`UPDATE` in database table `activities`)
The method passes the extracted `$courseData` to the `saveActivity()` method of the `ActivityService` class to do the necessary `INSERT` or `UPDATE` and return the saved object. Once this operation has been successful, `$this->dbConnection->commit()` is called to mark the success of the transaction and permanently save all the changes to the database.
The method returns a success JSON array with the id of the activity that was saved to the frontend. The id is being sent because Vue.js needs to know the id of the activity that was saved to update the frontend with the new id (if it was a new one).
If any exceptions have occurred during the process, the transaction is rolled back using `$this->dbConnection->rollBack()` in order to not leave any incomplete or corrupted data in the database and an error JSON array is returned to the frontend.

### `saveActivities(): DataResponse`

This method works similarly to `saveActivity()` method, except it saves multiple bulk activities using  `ActivityService`.
This method responds to a HTTP `POST` request via the route: `/activities/save-bulk`.
It first validates the user, extracts and decodes the JSON file from the `POST` request body (`php://input`). But this time, the request comes from the format in a list of activities form. So instead of expecting a single set of activity details, it expects a list of activities each with its own details: 
```php
$rawBody = file_get_contents('php://input');
$body = json_decode($rawBody, true) ?? [];
$courses = $body['courses'] ?? $body ?? [];
```
The activities may arrive from the frontend as an array or an encoded string of an array, the method handles both cases.
Then, it starts a database transaction using the `$dbConnection` database connection and starts iterating through the extracted list of courses array `$courses`, performing the same operations as the `saveActivity()` method for each activity in the list. The only difference is that this method collects the IDs of the saved activities in an array `$savedIds` and returns it to the frontend using Nextcloud's built-in method for returning JSON responses called `DataResponse`, where the JSON array is embedded within it.
After the loop, it calls $this->dbConnection->commit() to commit the transaction and permanently save all the changes to the database. In case of error it returns a JSON array containing the error details and uses `rollBack()` to undo the transaction.

### `deleteActivity(int|string $id, string $scope = 'current'): DataResponse`

This method responds to an HTTP `DELETE` request via the `'activities/delete`' route, taking two parameters: the id of the activity to delete and the scope of the deletion. The scope can be `'current'` or `'series'`.
Nextcloud reads directly from the url the parameter values (ex. `/activities/delete?id=45&scope=series`) and associates them with the method parameters by injecting them.
The `$scope` parameter selects between deleting only the current instance of the activity or all instances of the recurring activity in the calendar.
The method begins with validating the user. Then, the method passes the parameters to the `deleteActivity()` method of the `ActivityService` class to do the necessary deletion and return the result to the frontend.
It returns a simple JSON array with the result of the operation.

### `deleteAllActivities(): DataResponse`

This method responds to an HTTP `DELETE` request via the `/activities/delete-all` route.
The request is sent by the frontend when the user clicks on the "Reset" button of the calendar, which deletes all activities for the current user.
Like the `deleteActivity()` method, it begins with validating the user and then passes the required parameters to the `deleteAllActivitiesForUser()` method of the `ActivityService` class to do the necessary deletion and return the result to the frontend.
It returns a simple JSON array with the result of the operation.

## [lib/Controller/DocumentController.php](../lib/Controller/DocumentController.php)

This controller class is used mainly for Excel file read/write operations. It depends on `TimetableDataService` for timetable data parsing and extracting the activities and on `DocumentDataService` for generating the annex and monthly timesheet documents. It also uses `ActivityService` to get the activities saved in the database. `ITempManager` is an internal Nextcloud utility class for managing temporary files.

The document generation methods `downloadAnnex()` and `downloadMonthlyTimesheet()` in this class use `DataDownloadResponse` to return the generated Excel file to the frontend. `DataDownloadResponse` is a Nextcloud class that is used to return a file to the frontend in order for the browser to download it. It takes three parameters: the file content (a string containing the file data), the file name (the name of the file to be downloaded) and the file type (the mime type of the file).

The method `uploadExcel()` uses `DataResponse` to return the extracted activities from an uploaded Excel file. `DataResponse` is a Nextcloud class that is used to return a JSON response to the frontend.

### `downloadAnnex(): DataDownloadResponse`

This method responds to an HTTP `GET` request via the `'/download/annex' `route. Along with the request, the frontend provides: `userName`, `observations` filled in by the user, current `month` and `year`. The `userName` is provided to be able to create a file name for the annex document. `observations` are added to the annex document. 
It validates the user, extracts the month and year from the request, gets all activities for the user from the database, generates an annex template using the `DocumentDataService` and returns a `DataDownloadResponse` containing the file content, the file name and the file type.

The method uses `$username = $this->request->getParam('userName', $user->getDisplayName());` to extract the name of the user from the request. If no username is provided, it uses the user's display name from the user session. These names will be used to be filled in the annex document title. If the username contains spaces, they will be replaced by underscores to make the filename valid. If no username is found, the user's UID will be used.
The observations are extracted from the request too (being transmitted as URL parameters) and are decoded from JSON format into a PHP array. These observations will be filled in the annex.
The month and year are also extracted from the request.
The activities of the user are extracted from the database using the `getActivitiesForUser()` method from the `ActivityService` class. This method takes the user id as parameter and returns an array of activities for the given user.
The `generateAnnexTemplate()` method of the `DocumentDataService` class is then used to generate an annex template with the extracted activities and observations. This method takes as parameters an array of activities, an array of observations, a username and the month and year. It returns the path to the generated annex file.
`DataDownloadResponse` doesn't take the temp file on disk created by `generateAnnexTemplate()`, but rather the content of the file. So the `downloadAnnex()` method reads the file content from the path returned by `generateAnnexTemplate()` using `file_get_contents()` and then passes the content to `DataDownloadResponse`. It also closes the file handle for the opened temporary file and deletes the temporary file using `unlink()`. It also includes in the `DataDownloadResponse` the generated file name using the current logged in user's username (and the current month and year) and the file type (mime type). When `DataDownloadResponse` is returned to the frontend, it triggers the download of the annex file in the browser because Nextcloud adds specific headers to the response that tell the browser to download the file instead of displaying it. For example, it sets the `Content-Disposition` header to `attachment` and the `Content-Type` header to the mime type of the file.

### `downloadMonthlyTimesheet(): DataDownloadResponse`

This method responds to an HTTP GET request via the `'/download/monthly-timesheet'` route.
The method is similar to `downloadAnnex()` but it receives a different set of parameters through the request. It receives the data from the filled in fields in the document settings section of the frontend: `academicRank` (the academic rank of the staff), `crtNumber` (the id that is being put in the table of the timesheet document), `orthodoxEaster` (the date of the orthodox easter), `catholicEaster` (the date of the catholic easter) for the calculation of easter related holidays in the timesheet, `leaves` (for the completion of leave periods in the timesheet).
All these parameters are extracted one by one from the request using `getParam()`. After that, the `getActivitiesForUser()` method of the `ActivityService` class is called to get all the activities for the current user. Then, the `generateMonthlyTimesheetTemplate()` method of the `DocumentDataService` class is called to generate a monthly timesheet template with the extracted parameters from the request as parameters. It uses the same logic as `downloadAnnex()` to clean up the temp file and trigger the download by returning a `DataDownloadResponse`.

### `uploadExcel(): DataResponse`

This method responds to an HTTP `POST` request via the `'/upload-excel'` route. It returns a JSON file with the extracted activities from the uploaded parsed Excel file using the `TimetableDataService` class. The frontend uses this method to get the activities from the uploaded Excel file and display them in the frontend for the user to review and edit before saving them to the database and moving on to the calendar.

The method starts with validating the received file through the `POST` request which is obtained using `getUploadedFile()` method from the `IRequest` class. It checks if the file is empty, if it has an error, or if it is not an Excel file (by checking the file extension). 
It then uses `ITempManager` to create a temporary file and moves the uploaded file to the temporary file. This temporary file is only used to pass the file to the `TimetableDataService` class to be parsed. `TimetableDataService` parses and extracts all the activities from the Excel file, checks for valid time entries and returns an array of activities to be displayed in the frontend for the user to review and edit before saving them to the database and moving on to the calendar. The `DataResponse` class is used to return a JSON response to the frontend.
The method also deletes (unlinks) the temporary file to avoid memory leaks. It also handles errors and returns an empty response with the appropriate error message.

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
- **Defining global Named Ranges:**
```php
// Registers named cell ranges that formulas across any sheet can reference (e.g. 'anul', 'luna', 'primazi')
$spreadsheet->addNamedRange(new NamedRange('anul', $lunaSheet, '$B$1'));
$spreadsheet->addNamedRange(new NamedRange('luna', $lunaSheet, '$B$2'));
$spreadsheet->addNamedRange(new NamedRange('primazi', $lunaSheet, '$B$3'));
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

This class has two main functions for the two main documents generated by this app: `generateAnnexTemplate()` and `generateMonthlyTimesheetTemplate()`. Beside extensive usage of the `PhpSpreadsheet` library, they also have various helper methods that are used to generate the documents, such as `getWeeksForMonth()`, `getOrthodoxEasterDate()`, `getCatholicEasterDate()`, and `getWorkingDays()`.

### `generateAnnexTemplate(...): string`

This is the method which generates the annex by building its template and injecting the data into the template.
It returns the path of the generated temporary file in which the generated Excel file is stored.
The steps the method follows are:
1. Validate parameters
2. Instantiate the main spreadsheet and creating a separate sheet for each week in the month (the weeks are calculated using the `getWeeksForMonth` helper method from this class)
3. The template is created visually using the `buildSheet` method in this class
4. The spreadsheet is then saved to the server disk as a temporary file using `ITempManager` class
5. The method then returns the path to the temporary file which contains the generated annex Excel file.

The generated annex uses active Excel formulas for weekly totals and cross-sheet references:

- sheets are named `TCMDD-săpt-1` through `TCMDD-săpt-6`;
- header row 8 clearly displays the days of the week and dates (`D8:J8` for Monday through Sunday, with `C7:C8` merged above the 08–22 time slots);
- each daily total in row 23 (`D23:J23`) uses `COUNTIF` with the activity patterns (`A I*`, `B`, `C`, and `D*`) to dynamically count worked hours, while `A23:C23` is merged for the label "Total ore lucrate:";
- the weekly grand total is placed in the signature column `K23` using `=SUM(D23:J23)`;
- the workbook defines the named ranges `upt`, `dep`, and `titular`, linking the university header and staff name across all weekly sheets.

The generator calculates initial activity placement in PHP, while the daily and weekly total cells remain formulas in the downloaded workbook so they recalculate immediately after editing in Excel or LibreOffice.

### `getWeeksForMonth(int $year, int $month): array`

(https://www.php.net/manual/en/class.datetime.php)
The `DateTime` PHP library is pretty useful for manipulating dates because it understands English keywords. The weeks in the timekeeping documents must be strict, meaning that the weeks must start on a Monday and end on a Sunday.
The method finds the first monday of the month and then creates weeks of 7 days until the end of the month is included in a week.
It then returns an array of weeks, where each week is an array of 7 `DateTime` objects representing the days of the week (from Monday to Sunday), along with an index and a key for each week.
The week key is represented in the format `2026-6-1` (year-month-day of the week) so it can be matched with the `week_key` column in the `activities` table from the database.

### `buildSheet(...): void`

This method is called for every sheet representing a week in the annex.
`PhpSpreadsheet` library was used as described in the examples above in order to format the sheets based on the example annex documents I received from my coordinator.
1. The static layout and headers are constructed using the library
2. Fill in the days of the week headers
3. Initialize all the time slots with `'-'`
4. Mapping each monthly timesheet activity sub-category to an annex category (ex. `"Curs" => "A I (C)"`, `"Documentare pentru cercetare" => "B"`), initializing daily totals and non-working activities which should not count in the timekeeping
5. Injecting the activities in the cells:
    - Filtering the activities for the current week from the total activities array by matching their week key to the current week key for the sheet (week keys are represented in the format `2026-6-1`; activities are stored in the database with their corresponding `week_key` so they are extracted this way by the `ActivityService` class)
    - For each activity, it determines the exact calendar date (the DateTime object) based on the name index of the day, which allows it to check for holidays and overlapping months before injecting the data.
    - For each activity, it injects the data in the appropriate cell (ex. if the activity type is "Curs" and is on a Monday, it will be injected in column `D`, each column from `D` to `J` corresponds to a weekday)
    - The time slots for each activity are calculated based on the `start_time` and `end_time` of the activity (the times are split into one hour intervals)
    - If an activity takes three hours, for example, it must take over three cells (down the rows from `start_time`) in the annex table
    - The activities are placed in the table starting from under the header row (row 9 - baseRow) to the last row above the daily totals row (row 22)
    - I use the following formula to find the right row for each activity: `targetRow = baseRow + (currentHour - baseHour)`, where baseHour is 8 (because the timetable starts at 08:00) and baseRow is 9 (because row 9 is the first row of the timetable grid in the Excel template) so the formula becomes `$targetRow = 9 + ($currentHour - 8)`
    - Then I concatenate the current column letter corresponding to the day of the activity and the obtained `$targetRow` from the formula above, and set the obtained cell value to the abbreviation of the category of the activity
    - If the activity is not a leave, the hours of the activity are added to the daily totals of the respective day (right under the cells for hour 21:00)
    - **Delegation days (`Deplasare internă` / `Deplasare externă`)**: Delegation days take absolute precedence over the day. Any other activities scheduled on that same day are skipped. An 8-hour block (08:00 - 16:00, rows 9 to 16) is injected with the abbreviation `DI` or `DE`, remaining time slots are filled with `'-'`, and the daily total for that day is set to 8 hours.
6. Adding more formatting, calculating the grand total of hours worked in the respective week (excluding non-working activities like leaves), building the legend (it is just hardcoded data found in every sheet, formatted and injected)
7. Adding the observations section, starting from row `$startRow = 25`; looping through the passed observations list as argument and injecting each observation into the sheet, row by row

###  `generateMonthlyTimesheetTemplate(...): string`

This method generates the monthly timesheet which specifies how many worked hours does the user have per month, for each activity and for each week in one sheet. It also includes two different other sheets: one for calculating the current days of the month and one for keeping track of the non-working days of the year, like faculty leave periods and national holidays.
`PhpSpreadsheet` was again used extensively to generate this spreadsheet.

1. Instantiate spreadsheet and format layout of the main sheet (`Pontaj` - hours per week per activity), fill in the headers with title and month period
2. Each column (ex. `A`, `B`, `C`, ..., `W`) in this sheet (beside `Nr. Crt`, `"Zile / săptămâni"`, `"Nume și prenume\n cadru didactic"`, `"Grad didactic"`) is mapped to an activity sub-category (ex. `ore Curs`, ...)
3. Each table column header is being formatted and styled
4. Under the headers set the first day of the month and last day of the month
5. Index each table column header in the sheet under the period row
6. Map each activity (object) type to the column in the table where its worked hours will be counted 
7. Initialize holidays and calculate Orthodox and Catholic Easter dates (and their associated holiday dates like Pentecost or Good Friday) based on their respective helper methods `getOrthodoxEasterDate()` and `getCatholicEasterDate()`
8. The rows of the table in this sheet each represents a week in the current month, while the columns of the table each represents the worked hours for the respective activity type, in that respective week (ex. in the column for `ore Curs` (lectures) you will see the sum of hours the user has in lectures for that respective week)
    - Each row starts with the index (Nr. Crt), the week range (Zile / săptămâni), the name of the staff member (Nume și prenume\n cadru didactic) and their academic rank (Grad didactic)
    - A loop that goes through each week of the current month (calculated again with the helper method `getWeeksForMonth()`) will inject the worked hours for each activity in each week
    - The week range label (ex. `01…05`) is calculated by first filtering the 7 days of the current week to keep only the dates belonging to the current month
    - Calculates the working days in the week excluding weekends and holidays in order to calculate the expected working hours for each week (this is the number in red placed at the end of each row in the table) `$expectedHours = $workingDaysInWeek * 8;` (a total of required working hours for the week will also be calculated)
    - Filtering the activities for the current week from the total activities array by matching their week key to the current week key for the sheet (week keys are represented in the format `2026-6-1`; activities are stored in the database with their corresponding `week_key` so they are extracted this way by the `ActivityService` class)
    - **Delegation days handling**: If any day in the week has a delegation activity (`Deplasare internă` or `Deplasare externă`), delegation takes precedence over that day. Any other activities falling on that same day are skipped. For each delegation day in the week, Column `S` (`Zile Delegație`) is incremented by 1 (counting days, not hours), 8 hours are added to Column `V` (`TOTAL ore`), and the delegation type is noted in Column `U` (`Observații`).
    - The duration of each other activity is added to its corresponding cell in the table based on its sub-category, this is an easy task since I already mapped each sub-activity to its corresponding column letter in an array (`$typeToColumn`), also, the row is selected by `currentRow` which corresponds to the current week index and increments each loop; the durations are also added to a grand total of the week in column `'V'`
    - A week total is also calculated
    - An observation text is added in the observation column for that week (column `U`); this is done for non-working activities (leaves) and delegation days, displaying info about them if they occur in the current week
    - A grand month total is also calculated
9. More formatting and injecting the crt. number, user name, academic rank (data from frontend), grand totals (previously calculated), etc.
10. Adding general observations (data form frontend)

After this process, the `Luna` and `Zile_libere+CO` sheets are instantiated and created using the helper functions `buildCustomMonthSheet()` and `buildHolidaysSheet()`, respectively.

The monthly workbook preserves the functional formulas needed by the generated document. The `Luna` sheet contains formulas for `B3`, the Sunday/Monday date table (`B6:G7`), and the weekly intervals (`B10:B15`); cells outside the selected month are left empty and `G7` is intentionally unused. The `Pontaj` sheet uses formulas for `B5`, `B8`, `B10:B15`, and weekly totals `V10:V15`, which sum the editable weekly cells in `E:T` and `S`. The total row (`E:W`, except `U`, e.g. `E15:V15` and `W15` for a 5-week month) also uses `=SUM(...)` formulas across all generated week rows, ensuring both individual activity category totals and monthly grand totals recalculate dynamically when weekly cells are edited. Normed hours are calculated in `W10:W15` with `NETWORKDAYS`, using `EOMONTH(primazi,0)` for a final partial week; unused cells such as `V16`, `W16`, `X16`, and `V100` are not generated. The workbook is written with automatic full recalculation enabled so edits to the activity cells update the weekly totals when opened in Excel. The leave total is placed on the actual total row in `Zile_libere+CO`, immediately after the supplied leave periods. Named ranges such as `anul`, `luna`, `primazi`, `duminică1`–`duminică6`, `luni2`–`luni6`, and `săptămâna1`–`săptămâna6` connect these formulas across sheets.

### `getOrthodoxEasterDate(int $year): \DateTime`

This helper method calculates the exact date of Orthodox Easter Sunday for a given year. It uses Carl Friedrich Gauss's Easter algorithm (also known as the Computus algorithm) adapted for the Julian calendar. Because the initial calculation yields a date in the old Julian calendar, a `+13 days` offset is added at the end to correctly convert it into the modern Gregorian calendar (an offset valid for the years 1900 to 2099). The resulting `DateTime` object is used to dynamically establish the national holidays (Good Friday, Pentecost, etc.) that depend on it.
More info here: https://en.wikipedia.org/wiki/Date_of_Easter#Gauss'_Easter_algorithm


### `getCatholicEasterDate(int $year): \DateTime`

This helper method calculates the exact date of Catholic (Gregorian) Easter Sunday for a given year. It uses the Meeus/Jones/Butcher algorithm (often referred to as the Anonymous Gregorian algorithm). Unlike the algorithm used for Orthodox Easter, this calculation natively yields a date directly in the modern Gregorian calendar, meaning no additional offset or conversion is required at the end. The returned `DateTime` object serves the same purpose: dynamically establishing any Catholic-specific national holidays (if applicable).
More info here: https://en.wikipedia.org/wiki/Date_of_Easter#Anonymous_Gregorian_algorithm

### `buildHolidaysSheet(...): void`

This helper method dynamically constructs the "Zile Libere" (Holidays) sheet in the monthly timesheet document. It serves a dual purpose: listing all the official public holidays for the generated year and displaying the user's requested leave periods along with the actual working days consumed.

1. `$addHoliday` function is declared which is used to to add holidays in the `$holidays` array. Each element of this array contains `'name'` (which is the `formattedName` with date and name that will be displayed in the table in the sheet), `'bgColor'` (the background color), `'textColor'`, `'timestamp'` (for sorting the holidays). So each holiday already comes with its formatting details. Overlapping holidays (like sometimes easter-related holidays) are also handled in this function.
2. The holidays are added into the `$holidays` array using the `#addHoliday` method from above (hardcoded except easter dates)
3. Easter dates are once again calculated using the helper methods `getCatholicEasterDate()` and `getOrthodoxEasterDate()`
4. Sort the `$holidays` array by `'timestamp'` values
5. Formatting and styling the template of the sheet using the `PhpSpreadsheet` library like in the examples above
6. A loop until `$maxRows = max(count($holidays), count($leaves));` is started and the holidays table in the sheet is filled in with data from the `$holidays` array (columns A and B)
7. The `$leaves` array is filled with data from the frontend (the `'start'` date and the `'end` date') and based on data of this array the working days consumed by leaves are calculated and populated in the columns to the right of the holidays table (columns C) and the total number of working days consumed by leaves is calculated and populated in the last column of the table (column D)
    - The helper method `getWorkingDays(...)` is used which returns the exact number of working days the leave period takes, excluding weekends and holidays
    - This `$days` number is added to `totalLeaveDays` in order for it to be displayed in column D and formatted as `[days] zile`
    - The leave period is also formatted as `[start] - [end]` and populated in column C

### `buildCustomMonthSheet(Worksheet $sheet, array $weeks, int $month, int $year): void`

This helper method dynamically constructs the "Luna" (Month) sheet in the monthly timesheet document. This sheet displays the year, month, first day of month, the date of sunday and monday of each week in the month.

The method starts by writing the year, month and first day of the month at the top of the sheet. Styling and formatting is then applied to this section using the `PhpSpreadsheet` like in the examples above. 

The Sunday-Monday (DL) table is then formatted and styled the same way, positioned in cells from `B6` to `G8`. The size of this table may vary based on how many weeks are in the current month. The method uses an efficient algorithm to extract all Sundays and Mondays of the month. It sets a cursor to the 1st of the month, advances it day-by-day until it hits the first Sunday (`format('N') === 7`), and then jumps forward in 7-day increments (`+7 days`) to collect the rest of the Sundays. The exact same process is repeated to collect all Mondays (`format('N') === 1`). A loop is then started to iterate through each column of the DL table. On each iteration it checks if the current corresponding week of the column has a Sunday or a Monday in the current month and writes the date in the corresponding cell in row 6 or 7. The dates are extracted and populated in the cells of the table from the previously calculated `$sundays` and `$mondays` array and then the cells are formatted/styled.

The last section of this sheet represents a summarized table which represents the day intervals for each week in the current month. A header is being added and then the rest of the section is filled in with the list of week intervals. The dates are being filtered so only dates that are part of the current month are kept. For example if the 1st of the month is on a Thursday, then the first week will start on that Thursday and end on that Sunday, and then the next week will start on the following Monday and end on the following Sunday. So, for example the week starting on the 30th of the previous month and ending on the 5th of the current month will only display the 1st, 2nd, 3rd, 4th and 5th of the current month. The rest of this code block involves only formatting/styling using `PhpSpreadsheet`.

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

This is the class that extracts all the important data from the uploaded .xlsx file using the `extractTimetableData()` method which returns all the activities from the faculty time table in a structured format and involves the usage of the `PhpSpreadsheet` library but this time for parsing. (https://phpspreadsheet.readthedocs.io/en/latest/)

This class is used by `DocumentDataService`.

### `extractTimetableData(string $tempFilePath): array`

The method first checks if the uploaded file from the frontend exists and has the correct format by checking its mime type. *.xlsx* files are simply *.zip* archives which contain different metadata (*.xml* files) about the files. The file is valid only if its mime type is `application/zip` or the official Microsoft mime type `application/vnd.openxmlformats-officedocument.spreadsheetml.sheet`. 
`sharedStrings.xml` contains all the text content in the *.xlsx* file, so for this app, this is where the most valuable data is such as lecture names, the name of the staff that holds the lecture and the time intervals.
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
(The content of an *.xlsx* file)

The easiest way to parse a .xlsx file in PHP is by using `PhpSpreadsheet` library. Regular expressions are also used during the parsing and data extraction process because the timetable files made by the faculty’s staff do not explicitly use a strict standardised format. The file is loaded using the library. `$courses` will contain the successfully extracted and parsed courses while `$unparsed` will contain the unsuccessfully parsed courses, for debugging purposes.
I have discovered that the faculty's timesheet includes hidden sheets which contain the timetables of the previous years (probably used as an example to write the current sheet). So, I have added a check to skip hidden sheets. The method starts looping through the spreadsheet, sheet by sheet. It first extracts info about the dimensions of each sheet (`$highestRow` and `$highestColumn`) and skips processing empty sheets. For every sheet, it iterates through its rows. For each row on column B of the sheet (this is where the time intervals normally are in the current faculty timetable format) it checks if it is a time interval using the regex: `/^\d{2}-\d{2}$/` (For ex. 12-13). If it is a time interval it stores it in $currentTime.

| Regex Component | Description |
|-----------------|-------------|
| `^` | Asserts the start of the string. |
| `\d{2}` | Matches exactly two digits (0-9). |
| `-` | Matches the literal hyphen character. |
| `$` | Asserts the end of the string. |

*So the regex `/^\d{2}-\d{2}$/` matches strings that start with exactly two digits, followed by a hyphen, and end with exactly two digits.*
A new day is considered when reaching the `'08-09'` time interval. `$currentDayIndex` is incremented each time a new day is reached during the parsing and the actual current day (`$currentDay`) is determined using the `$daysOfWeek` array by accessing the day at its specific index.
Activities are extracted starting from column C (column index 3) of the sheet. Activities that are longer than one hour are spread down on multiple merged rows. For every new cell parsed the helper method `getMergeRange()` is used to tell if the cell is part of a merged block and also check the dimension of the merged block (for ex. `C5:C7`) (it returns the range of the merged cells; if the cells are not merged, it returns `null`). Now that a merged block is found, it is being split into two elements (boundaries): `$topLeftStr` (for ex. `C5`) and `$bottomRightStr` (for ex. `C7`). If the parsing has reached a cell address that is part of a merged block, but it is not the highest boundary of the block (`$topLeftStr`), it is not considered relevant and the loop skips to the next cell. If it wasn’t for this logic, for example, a course that is three hours (10-13) long would’ve been extracted three times as the same course, but at different time intervals (10-11, 11-12, 12-13) which is not correct. So if it's not the first cell in the area, that means that it was extracted.
```php
$mergeRange = $this->getMergeRange($cellAddress, $mergedCells); // $cellAddress is the current cell address that the loop has reached
if ($mergeRange) {
    [$topLeftStr, $bottomRightStr] = explode(':', $mergeRange);
    if($cellAddress !== $topLeftStr) {
        continue;
    }
}
```
The PHP method `preg_match()` is used to match regular expressions to the extracted strings from the cells. The regex `/^(.*?)\s*\(\s*(c|s|l|p|curs[^)]*|seminar)\s*\)(.*)$/ui` expects timetable data that has the following format: `[Course Name] ( [Type] ) [Everything Else]`. The method splits the text into three variables: `$courseName`, `$activityType`, `$remainder`. Organizational labels (like "Seria 2 (D)") are being skipped.

| Regex Component | Description |
|-----------------|-------------|
| `u` | Unicode mode |
| `i` | case-insensitive |
| `(.*?)` | any character (`.`), zero or more times (`*`), non-greedy (`?`) - this captures everything from the beginning up to the first parenthesis |
| `\s*` | matches optional whitespace before the opening parenthesis, inside the parenthesis or before closing parenthesis |
| `(c\|s\|l\|p\|curs[^)]*\|seminar)` | matches one of c, s, l, p, curs[^)]* (for ex. curs optional), seminar |
| `\)` | matches closing parenthesis |
| `(.*)` | captures everything after the parenthesized label |

The remainder string contains data such as the room or the staff of the activity. Multiple possibilities for location data are being checked using the following regular expressions. `/(?:sala|room)\s+([^,]+)/ui` looks for the word "sala" or "room". If it finds, for example, "sala B515", it saves "B515" as the location and uses `str_replace()` to erase "sala B515" from the remainder. `'/^([A-Z][0-9]{1,3}[a-zA-Z]?|SPM[0-9]{3}|P[0-9]+|S[0-9]+|D1|ASPC.*?|30[0-9]CP)$/ui'` looks for direct matches based on the locations legend provided in the timetable. `'/\s([A-Z][0-9]{1,3}[a-zA-Z]?|SPM[0-9]{3}|P[0-9]+|S[0-9]+|D1|ASPC.*?|30[0-9]CP)$/ui'` looks for the location at the end of the string.
The next data that is being extracted from the remainder is the staff name (`$staffName`). First, unnecessary trailing data is being split from the remainder string using the PHP method `preg_split()` with the regular expression `/ (sapt|week|luni|marti|miercuri|joi|vineri|monday|tuesday|wednesday|thursday|friday) /i`. After that, unnecessary whitespace or characters are being removed using PHP trimming methods and the staff name is extracted. 
Based on the number of merged cells that represents an activity (using `calculateDurationInHours()`), the total duration of an activity (`$durationHours`) is being calculated by subtracting the starting row index from the ending row index. The total duration of the activity and the parts of the `$currentTime` string are used to calculate the `$endHour = $startHour + $durationHours;`.
For additional checking of extracting duplicate activities, the method runs `md5()` hash on the entire extracted data to generate a unique `$key`. Using this key, the extracted data is added in the `$courses` array and unparsed data is added to `$unparsed` array. In the end, the extraction method returns an array with all the data extracted from the uploaded *.xlsx* timetable file.
```php
$courses[$key] = [
    'activity' => $courseName,
    'type' => $activityType,
    'staff' => $staffName,
    'location' => $location,
    'day' => $currentDay,
    'time' => $formattedTimeRange,
    'duration_hours' => $durationHours,
    'sheet_name' => $sheetName
];
```
All unparsed content is added to the $unparsed array:
```php
$unparsed[] = "[Sheet: $sheetName, Day: $currentDay, Time: $currentTime] Unknown format: " . $text;
```
The frontend will receive the following data:
```php
[
    'status' => 'OK',
    'extracted_count' => count($courses),
    'unparsed_count' => count($unparsed),
    'courses' => array_values($courses),
    'debug_unparsed' => array_values(array_unique($unparsed))
];
```

### `getMergeRange(string $cellCoordinate, array $mergedCells): ?string`

This is the helper method used to determine if a cell, identified by its coordinates, is part of a merged block. If it is, it returns the range of the merged cells (e.g., "C5:C7"). If the cell is not merged, it returns `null`.
The method takes two arguments: `$cellCoordinate` (the coordinate of the cell to check) and `$mergedCells` (an array of all merged cells). It iterates through the `$mergedCells` array and checks if the current cell coordinate is within the range of any merged cell. If it finds a match, it returns the range of the merged cell. Otherwise, it returns `null`.

### `calculateDurationInHours(string $mergeRange): int`

This method calculates the number of hours an activity lasts by analyzing the cell range it spans across (e.g., "C5:C7"). It first converts the top-left and bottom-right cell coordinates (like "C5" and "C7") into row indices (5 and 7). Then, it subtracts the starting row index from the ending row index to get the total number of rows the activity covers (7 - 5 = 2 rows) and returns the duration of the activity in hours.
```php
return ($bottomRow - $topRow) + 1;
```
