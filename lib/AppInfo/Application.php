<?php

declare(strict_types=1);

namespace OCA\DCTIStaffTimekeepingApp\AppInfo;

use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * The Application class is the entry point for the application. It is used to register the application with the Nextcloud instance, and to provide a way to access the application's services.
 * It implements the IBootstrap interface, which is used to bootstrap the application.
 * (https://docs.nextcloud.com/server/latest/developer_manual/app_development/bootstrap.html)
 */
class Application extends App implements IBootstrap {
	public const APP_ID = 'dctistafftimekeepingapp'; // application id - same as info.xml file id attribute

	/**
	 * Constructor - used to register the application with the Nextcloud instance, and to provide a way to access the application's services
	 */
	public function __construct() {
		parent::__construct(self::APP_ID); // call parent class constructor with the application id

		// ensuring PhpSpreadsheet and other composer packages are loaded
		require_once __DIR__ . '/../../vendor/autoload.php';
	}

	/**
	 * Registration context is used to register services and routes with the Nextcloud instance.
	 * Here the navigation entry is registered, which will appear as a new app in the Nextcloud dashboard (left sidebar).
	 * Other things can be registered here such as:
	 * - composer autoloader
	 * - application services
	 * - event listeners
	 * - routes
	 * - ...
	 * @param IRegistrationContext $context - The registration context provided by the Nextcloud instance
	 */
	public function register(IRegistrationContext $context): void {
		// in my case, the routes are directly defined through php annotations in the controller classes and Nextcloud automatically handles them
	}

	/**
	 * Any code that should run once for every Nextcloud process.
	 * @param IBootContext $context - The boot context provided by the Nextcloud instance
	 */
	public function boot(IBootContext $context): void {
		// this is where the registered elements in the register() method are booted
	}
}
