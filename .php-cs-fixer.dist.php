<?php

declare(strict_types=1);

require_once __DIR__ . '/vendor-bin/cs-fixer/vendor/autoload.php';

use Nextcloud\CodingStandard\Config;

// PhpCsFixer\Config is packaged inside php-cs-fixer.phar, so type $config as mixed for IDE static analysis.
/** @var mixed $config */
$config = new Config();
$config->setUnsupportedPhpVersionAllowed(true);
$config
	->getFinder()
	->ignoreVCSIgnored(true)
	->notPath('build')
	->notPath('css')
	->notPath('dist')
	->notPath('js')
	->notPath('l10n')
	->notPath('node_modules')
	->notPath('src')
	->notPath('vendor')
	->notPath('vendor-bin')
	->in(__DIR__);

return $config;
