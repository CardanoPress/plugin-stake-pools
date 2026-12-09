<?php

/**
 * @package ThemePlate
 */

namespace Tests\Integration;

use CardanoPress\Dependencies\Psr\Log\NullLogger;
use PBWebDev\CardanoPress\StakePools\Admin;
use WP_UnitTestCase;

class AdminTest extends WP_UnitTestCase
{
    public static function set_up_before_class(): void
    {
        parent::set_up_before_class();

        require_once dirname(__DIR__, 2) . '/dependencies/vendor/autoload_packages.php';
    }

    public function tear_down(): void
    {
        unregister_taxonomy('stake-pool-category');
        unregister_post_type('stake-pool');
        $this->set_permalink_structure();

        parent::tear_down();
    }

    /**
     * Admin hooks are set up while WordPress includes the plugin, before translations may load.
     */
    public function test_setup_hooks_translates_nothing(): void
    {
        $domains = [];

        add_filter('gettext', function (string $translation, string $text, string $domain) use (&$domains): string {
            $domains[] = $domain;

            return $translation;
        }, 10, 3);

        (new Admin(new NullLogger()))->setupHooks();

        $this->assertNotContains('cardanopress-stake-pools', $domains);
    }

    /**
     * The activation request includes the plugin after init, so the activation flush must still see the taxonomy.
     */
    public function test_activation_flush_keeps_the_category_rewrite_rules(): void
    {
        $this->set_permalink_structure('/%postname%/');

        $admin = new Admin(new NullLogger());

        $admin->setupHooks();
        $admin->pluginActivating();

        $this->assertTrue(taxonomy_exists('stake-pool-category'));
        $this->assertContains('index.php?stake-pool-category=$matches[1]', get_option('rewrite_rules'));
    }
}
