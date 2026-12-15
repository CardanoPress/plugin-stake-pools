<?php // phpcs:ignore PSR1.Files.SideEffects.FoundWithSymbols

/**
 * Plugin Name: CardanoPress - Stake Pools
 * Plugin URI:  https://github.com/CardanoPress/plugin-stake-pools
 * Author:      CardanoPress
 * Author URI:  https://cardanopress.io
 * Description: A CardanoPress extension for stake pools
 * Version:     0.8.7
 * License:     GPL-2.0-only
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * Text Domain: cardanopress-stake-pools
 *
 * Requires at least: 5.9
 * Requires PHP:      8.2
 *
 * Requires Plugins: cardanopress
 *
 * @package ThemePlate
 * @since   0.1.0
 */

// Accessed directly
if (! defined('ABSPATH')) {
    exit;
}

/* ==================================================
Global constants
================================================== */

if (! defined('CP_STAKE_POOLS_FILE')) {
    define('CP_STAKE_POOLS_FILE', __FILE__);
}

/*
 * The bundled framework needs PHP 8.2. Below it nothing else loads: a function declared at the top level
 * of this file would exist even after an early return.
 */
// @phpstan-ignore if.alwaysFalse (PHPStan analyses for PHP 8.2 and up, the versions this check lets through)
if (version_compare(PHP_VERSION, '8.2', '<')) {
    function cpStakePoolsRequiresPhp(): void
    {
        if (! current_user_can(is_network_admin() ? 'manage_network_plugins' : 'activate_plugins')) {
            return;
        }

        printf(
            '<div class="notice notice-error"><p>%s</p></div>',
            esc_html(
                sprintf(
                    /* translators: 1: required PHP version, 2: current PHP version, 3: last version for older PHP */
                    __('CardanoPress - Stake Pools 1.0 needs PHP %1$s or higher, and this site runs PHP %2$s. Stake Pools stays inactive until PHP is updated, or reinstall Stake Pools %3$s.', 'cardanopress-stake-pools'), // phpcs:ignore Generic.Files.LineLength.TooLong
                    '8.2',
                    PHP_VERSION,
                    '0.8.7'
                )
            )
        );
    }

    add_action('admin_notices', 'cpStakePoolsRequiresPhp');
    add_action('network_admin_notices', 'cpStakePoolsRequiresPhp');

    return;
}

require_once __DIR__ . '/bootstrap.php';
