# Backend (PHP/Nextcloud API)
This section describes how the the backend APIs and business logic works.

The backend is implemented as a Nextcloud app written in PHP. It uses the Nextcloud API to interact with the Nextcloud platform.
I'll start with the foundation of the app, which is how it integrates itself as a plugin into the Nextcloud ecosystem.
Nextcloud apps are generated using the Nextcloud App Generator which is available at https://apps.nextcloud.com/developer/apps/generate. The generated app is a skeleton that contains the basic structure of a Nextcloud app, including the necessary files and directories.
The app structure is as follows:

```
appinfo/: Contains app metadata and configuration
css/: Contains the CSS
img/: Contains icons and images
js/: Contains the JavaScript files
lib/: Contains the PHP class files of your app
src/: Contains the source code of your vue.js app
templates/: Contains the templates
tests/: Contains the tests
```

In my case, where I use Nextcloud AIO, the genereted app archive must be extracted in the docker volume associated to the Nextcloud App container. For example, the volume should be located at `/var/lib/docker/volumes/nextcloud_aio_nextcloud_nextcloud-data/_data/custom_apps/`.

After pasting the app into the docker volume associated to the Nextcloud App container, the app should appear in the Nextcloud Apps page from where it should be enabled by a Nextcloud user with admin privileges. The app will then be automatically installed, the database migrations will be applied, and the necessary assets will be generated.

## [appinfo/info.xml](appinfo/info.xml)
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
`<version>` - when a new version of the app is published, the version number must be incremented; I used this field in order to run database migrations in case I needed to changing the version to a higher one; this puts Nextcloud into a state where it requires a necessary update; the update is run by the following command:
```bash
luca@debian-eos:/srv/docker-data/volumes/nextcloud_aio_nextcloud/_data/custom_apps/dctistafftimekeepingapp$ sudo docker exec --user www-data nextcloud-aio-nextcloud php occ app:update dctistafftimekeepingapp
[sudo] password for luca: 
dctistafftimekeepingapp is up-to-date or no updates could be found
```
*(in this case, there were no changes made to the database, so the app was up to date; however, the command would have run the database migrations if there were any)*
*Other ways of activating a databse migration:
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
- The versions can be changed to fit the current Nextcloud version, but it is recommeded to updaate the running Nextcloud version to these versions for best compatibility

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

## [lib/AppInfo/Application.php](libAppInfo/Application.php)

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



