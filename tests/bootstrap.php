<?php

declare(strict_types=1);

date_default_timezone_set('UTC');

$loader = require_once __DIR__ . '/../vendor/autoload.php';

$serverBootstrap = __DIR__ . '/../../../tests/bootstrap.php';
if (is_file($serverBootstrap)) {
	require_once $serverBootstrap;
	if (class_exists('OC_App') && is_callable(['OC_App', 'loadApp'])) {
		call_user_func(['OC_App', 'loadApp'], \OCA\DCTIStaffTimekeepingApp\AppInfo\Application::APP_ID);
	}
	if (class_exists('OC_Hook') && is_callable(['OC_Hook', 'clear'])) {
		call_user_func(['OC_Hook', 'clear']);
	}
} elseif ($loader instanceof \Composer\Autoload\ClassLoader) {
	// Nextcloud's OCP/NCU stub package has no autoload section in its composer.json,
	// so standalone unit tests register its PSR-4 prefixes explicitly.
	$ocpDir = __DIR__ . '/../vendor/nextcloud/ocp/OCP';
	$ncuDir = __DIR__ . '/../vendor/nextcloud/ocp/NCU';
	if (is_dir($ocpDir)) {
		$loader->addPsr4('OCP\\', $ocpDir . '/');
	}
	if (is_dir($ncuDir)) {
		$loader->addPsr4('NCU\\', $ncuDir . '/');
	}
}
