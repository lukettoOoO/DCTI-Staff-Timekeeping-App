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

