<?php

/**
 * @package ThemePlate
 */

namespace Tests\Integration;

use CardanoPress\Clients\BlockfrostClient;
use CardanoPress\Dependencies\GuzzleHttp\HandlerStack;
use CardanoPress\Dependencies\GuzzleHttp\Promise\Create;
use CardanoPress\Dependencies\GuzzleHttp\Psr7\Response;
use CardanoPress\Dependencies\Psr\Http\Message\RequestInterface;
use CardanoPress\Dependencies\Psr\Log\NullLogger;
use PBWebDev\CardanoPress\Blockfrost;
use PBWebDev\CardanoPress\StakePools\Application;
use WP_UnitTestCase;

class PoolDataTest extends WP_UnitTestCase
{
    /** @var string[] */
    private array $requested = [];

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

        Blockfrost::useProjectIds('mainnetKey', 'testnetKey');

        add_action('cardanopress_blockfrost_init', function (Blockfrost $blockfrost): void {
            $handler = function (RequestInterface $request) {
                $this->requested[] = $request->getUri()->getPath();

                return Create::promiseFor(new Response(200, [], '{"pool_id":"pool1abc"}'));
            };

            $blockfrost->setClient(new BlockfrostClient('mainnetKey', HandlerStack::create($handler)));
            $blockfrost->useLogger(new NullLogger());
        });
    }

    public function tear_down(): void
    {
        Blockfrost::useProjectIds('', '');

        parent::tear_down();
    }

    /** @return array<string, array{array<string, string>}> */
    public function for_pool_without_an_id(): array
    {
        return [
            'blank ID' => [['pool_id' => '', 'pool_network' => 'mainnet']],
            'no ID' => [['pool_network' => 'mainnet']],
        ];
    }

    /**
     * Every template, shortcode and the pool editor read the pool through toArray().
     *
     * @dataProvider for_pool_without_an_id
     */
    public function test_pool_without_an_id_requests_nothing(array $meta): void
    {
        $postId = self::factory()->post->create(['post_type' => 'stake-pool', 'meta_input' => $meta]);

        cpStakePools()->getPoolData($postId)->toArray();

        $this->assertSame([], $this->requested);
    }

    public function test_pool_with_an_id_requests_its_info_and_metadata(): void
    {
        $postId = self::factory()->post->create([
            'post_type' => 'stake-pool',
            'meta_input' => ['pool_id' => 'pool1abc', 'pool_network' => 'mainnet'],
        ]);

        cpStakePools()->getPoolData($postId)->toArray();

        $this->assertSame(['/api/v0/pools/pool1abc', '/api/v0/pools/pool1abc/metadata'], $this->requested);
    }

    /** @return array<string, array{string[], array<string, string>}> */
    public function for_pool_without_an_api_key(): array
    {
        return [
            'testnet without a key' => [
                ['mainnetKey', ''],
                ['pool_id' => 'pool1abc', 'pool_network' => 'testnet'],
            ],
            'no network' => [
                ['mainnetKey', 'testnetKey'],
                ['pool_id' => 'pool1abc'],
            ],
        ];
    }

    /**
     * @dataProvider for_pool_without_an_api_key
     */
    public function test_pool_without_an_api_key_for_its_network_requests_nothing(array $keys, array $meta): void
    {
        Blockfrost::useProjectIds(...$keys);

        $postId = self::factory()->post->create(['post_type' => 'stake-pool', 'meta_input' => $meta]);

        cpStakePools()->getPoolData($postId)->toArray();

        $this->assertSame([], $this->requested);
    }

    /**
     * @dataProvider for_pool_without_an_api_key
     */
    public function test_pool_without_an_api_key_reports_blockfrost_not_ready(array $keys, array $meta): void
    {
        Blockfrost::useProjectIds(...$keys);

        $postId = self::factory()->post->create(['post_type' => 'stake-pool', 'meta_input' => $meta]);
        $error = cpStakePools()->getPoolData($postId)->getAll();

        $this->assertWPError($error);
        $this->assertSame('Blockfrost not ready', $error->get_error_message());
    }

    /**
     * CardanoPress cannot be unloaded once loaded, so a stand-in application reports it missing.
     */
    public function test_pool_without_cardanopress_reports_application_not_ready(): void
    {
        $application = Application::getInstance();
        $postId = self::factory()->post->create([
            'post_type' => 'stake-pool',
            'meta_input' => ['pool_id' => 'pool1abc', 'pool_network' => 'mainnet'],
        ]);

        new class (CP_STAKE_POOLS_FILE) extends Application {
            public function isReady(): bool
            {
                return false;
            }
        };

        try {
            $error = cpStakePools()->getPoolData($postId)->getAll();
        } finally {
            (fn() => $this->setInstance($this))->call($application);
        }

        $this->assertWPError($error);
        $this->assertSame('Application not ready', $error->get_error_message());
        $this->assertSame([], $this->requested);
    }

    /**
     * The Pool Settings box reads the pool at init 9, before CardanoPress loads the API Keys at init 10.
     */
    public function test_pool_read_before_the_api_keys_load_waits_for_them(): void
    {
        $postId = self::factory()->post->create([
            'post_type' => 'stake-pool',
            'meta_input' => ['pool_id' => 'pool1abc', 'pool_network' => 'mainnet'],
        ]);

        Blockfrost::useProjectIds('', '');
        cpStakePools()->getPoolData($postId)->toArray();

        $this->assertSame([], $this->requested);

        Blockfrost::useProjectIds('mainnetKey', 'testnetKey');
        cpStakePools()->getPoolData($postId)->toArray();

        $this->assertSame(['/api/v0/pools/pool1abc', '/api/v0/pools/pool1abc/metadata'], $this->requested);

        Blockfrost::useProjectIds('', '');

        $this->assertSame('pool1abc', cpStakePools()->getPoolData($postId)->toArray()['pool_id']);
        $this->assertCount(2, $this->requested);
    }
}
