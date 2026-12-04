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
	/**
	 * Constructor - registers the application ID with the Nextcloud AppFramework.
	 * Classes under `lib/` are automatically resolved by Nextcloud's PSR-4 autoloader
	 * (configured via `<namespace>` in `appinfo/info.xml`), so manual `require_once` calls are unnecessary.
	 */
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
		$context->registerService(\OCA\DCTIStaffTimekeepingApp\Db\ActivityMapper::class, function (\Psr\Container\ContainerInterface $c) {
			return new \OCA\DCTIStaffTimekeepingApp\Db\ActivityMapper($c->get(\OCP\IDBConnection::class));
		});
		$context->registerService(\OCA\DCTIStaffTimekeepingApp\Service\ActivityService::class, function (\Psr\Container\ContainerInterface $c) {
			return new \OCA\DCTIStaffTimekeepingApp\Service\ActivityService($c->get(\OCA\DCTIStaffTimekeepingApp\Db\ActivityMapper::class));
		});
		$context->registerService(\OCA\DCTIStaffTimekeepingApp\Data\TimetableDataService::class, function (\Psr\Container\ContainerInterface $c) {
			// Load vendor/autoload.php only when parsing uploaded .xlsx timetables
			self::ensureVendorAutoload();
			return new \OCA\DCTIStaffTimekeepingApp\Data\TimetableDataService();
		});
		$context->registerService(\OCA\DCTIStaffTimekeepingApp\Data\DocumentDataService::class, function (\Psr\Container\ContainerInterface $c) {
			// Load vendor/autoload.php only when generating .xlsx export workbooks
			self::ensureVendorAutoload();
			return new \OCA\DCTIStaffTimekeepingApp\Data\DocumentDataService($c->get(\OCP\ITempManager::class));
		});
	}

	/**
	 * Any code that should run once for every Nextcloud process.
	 * @param IBootContext $context - The boot context provided by the Nextcloud instance
	 */
	public function boot(IBootContext $context): void {
		// this is where the registered elements in the register() method are booted
	}
}
