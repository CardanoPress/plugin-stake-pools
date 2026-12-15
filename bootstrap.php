<?php // phpcs:ignore PSR1.Files.SideEffects.FoundWithSymbols

/**
 * Loads the plugin once cardanopress-stake-pools.php has checked the PHP version.
 *
 * @package ThemePlate
 * @since   1.0.0
 */

// Accessed directly
if (! defined('ABSPATH')) {
    exit;
}

use PBWebDev\CardanoPress\StakePools\Application;
use PBWebDev\CardanoPress\StakePools\Installer;

// Load the main plugin class
require_once plugin_dir_path(CP_STAKE_POOLS_FILE) . 'dependencies/vendor/autoload_packages.php';

// Instantiate the updater
// This release needs PHP 8.2, so it follows the PHP 8.2 feed; sites on older PHP stay on the 0.8 line's feed.
EUM_Handler::run(
    CP_STAKE_POOLS_FILE,
    'https://raw.githubusercontent.com/CardanoPress/plugin-stake-pools/main/update-data-php82.json'
);

function cpStakePools(): Application
{
    static $application;

    if (null === $application) {
        $application = new Application(CP_STAKE_POOLS_FILE);
    }

    return $application;
}

// Instantiate
cpStakePools()->setupHooks();
(new Installer(cpStakePools()))->setupHooks();
