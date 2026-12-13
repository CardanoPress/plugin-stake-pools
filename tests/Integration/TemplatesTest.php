<?php

/**
 * @package ThemePlate
 */

namespace Tests\Integration;

use Closure;
use CardanoPress\Dependencies\Psr\Log\NullLogger;
use PBWebDev\CardanoPress\StakePools\Admin;
use PBWebDev\CardanoPress\StakePools\Application;
use PBWebDev\CardanoPress\StakePools\Templates;
use WP_UnitTestCase;

class TemplatesTest extends WP_UnitTestCase
{
    private const THEME_TEMPLATE = '/theme/index.php';

    private string $root;

    public static function set_up_before_class(): void
    {
        parent::set_up_before_class();

        $root = dirname(__DIR__, 2);

        require_once $root . '/.cache/cardanopress/cardanopress.php';
        require_once $root . '/cardanopress-stake-pools.php';
    }

    public function set_up(): void
    {
        parent::set_up();

        $this->root = dirname(__DIR__, 2);

        (new Admin(new NullLogger()))->pluginActivating();
    }

    public function tear_down(): void
    {
        $this->useApplication(cpStakePools());
        unregister_taxonomy('stake-pool-category');
        unregister_post_type('stake-pool');

        parent::tear_down();
    }

    /** @return array<string, array{string, string}> */
    public function for_stake_pool_page(): array
    {
        return [
            'single' => ['single', 'single-stake-pool.php'],
            'archive' => ['archive', 'archive-stake-pool.php'],
        ];
    }

    /**
     * @dataProvider for_stake_pool_page
     */
    public function test_stake_pool_page_uses_the_plugin_template_with_core_running(string $page, string $file): void
    {
        $this->assertTrue(Application::getInstance()->isReady());

        $this->goToStakePoolPage($page);

        $this->assertSame($this->root . '/templates/' . $file, $this->loadTemplate());
    }

    /**
     * The plugin templates render through the core plugin, so without it they would fatal.
     *
     * @dataProvider for_stake_pool_page
     */
    public function test_stake_pool_page_keeps_the_theme_template_without_core_running(string $page): void
    {
        $this->useApplication($this->coreNotRunning());

        $this->goToStakePoolPage($page);

        $this->assertSame(self::THEME_TEMPLATE, $this->loadTemplate());
    }

    private function goToStakePoolPage(string $page): void
    {
        if ('archive' === $page) {
            $this->go_to(get_post_type_archive_link('stake-pool'));
        } else {
            $this->go_to(get_permalink(self::factory()->post->create(['post_type' => 'stake-pool'])));
        }
    }

    private function loadTemplate(): string
    {
        return (new Templates($this->root . '/templates'))->loadCustomTemplate(self::THEME_TEMPLATE);
    }

    private function coreNotRunning(): Application
    {
        return new class (CP_STAKE_POOLS_FILE) extends Application {
            public function isReady(): bool
            {
                return false;
            }
        };
    }

    private function useApplication(Application $application): void
    {
        Closure::bind(static function () use ($application): void {
            Application::$instance = $application;
        }, null, Application::class)();
    }
}
