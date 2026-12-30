<?php

/**
 * @package ThemePlate
 */

namespace Tests\Integration;

use CardanoPress\Clients\BlockfrostClient;
use CardanoPress\Dependencies\GuzzleHttp\HandlerStack;
use CardanoPress\Dependencies\GuzzleHttp\Promise\Create;
use CardanoPress\Dependencies\GuzzleHttp\Psr7\Response;
use CardanoPress\Dependencies\Psr\Log\NullLogger;
use PBWebDev\CardanoPress\Blockfrost;
use PBWebDev\CardanoPress\StakePools\Admin;
use PBWebDev\CardanoPress\StakePools\PoolData;
use PBWebDev\CardanoPress\StakePools\Shortcode;
use WP_Theme;
use WP_UnitTestCase;

class PoolTextTest extends WP_UnitTestCase
{
    private const NAME = 'Pool <b data-pool="1">one</b> & [pool-test] "two"';
    private const DESCRIPTION = "Fees < 2% & more [pool-test]x[/pool-test]\n"
        . '<!-- wp:html --><i data-pool>i</i><!-- /wp:html --> &#91;pool-test&#93; &lt;b&gt; &quot;three&quot;';

    /** @var array<string, callable> */
    private array $registered;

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

        $this->registered = $GLOBALS['shortcode_tags'];

        // A block theme's header is only a comment, so the page renders without loading a theme.
        $blockThemes = array_filter(wp_get_themes(), static function (WP_Theme $theme): bool {
            return $theme->is_block_theme();
        });
        switch_theme((string) array_key_first($blockThemes));
        (new Admin(new NullLogger()))->pluginActivating();
        (new Shortcode())->setupHooks();
        add_shortcode('pool-test', static function (): string {
            return 'SHORTCODE-OUTPUT';
        });
    }

    public function tear_down(): void
    {
        $GLOBALS['shortcode_tags'] = $this->registered;
        unregister_taxonomy('stake-pool-category');
        unregister_post_type('stake-pool');
        unset($_REQUEST['post'], $GLOBALS['pagenow']);
        set_current_screen('front');

        Blockfrost::useProjectIds('', '');

        parent::tear_down();
    }

    /** @return array<string, array{string}> */
    public function for_page_template(): array
    {
        return [
            'single' => ['single-stake-pool'],
            'archive' => ['archive-stake-pool'],
        ];
    }

    /**
     * @dataProvider for_page_template
     */
    public function test_page_shows_pool_text_as_written(string $template): void
    {
        $this->go_to(get_permalink($this->poolWith($this->unusualText())));

        $this->assertShowsTextAsWritten($this->render($template));
    }

    /**
     * @dataProvider for_page_template
     */
    public function test_template_shortcode_shows_pool_text_as_written(string $template): void
    {
        $this->go_to(get_permalink($this->poolWith($this->unusualText())));

        $this->assertShowsTextAsWritten(do_shortcode('[cp-stake-pools_template name=' . $template . ']'));
    }

    public function test_page_shows_freshly_requested_pool_text_as_written(): void
    {
        $this->answerRequestsWith($this->unusualText());

        $id = self::factory()->post->create([
            'post_type' => 'stake-pool',
            'meta_input' => ['pool_id' => 'pool1abc', 'pool_network' => 'mainnet'],
        ]);

        $this->go_to(get_permalink($id));
        $this->assertShowsTextAsWritten($this->render('single-stake-pool'));
        $this->assertSame(self::NAME, get_post_meta($id, 'cp_stake_pool', true)['name']);
    }

    /**
     * Quotes and entities are part of the ID, so the button passes one text.
     */
    public function test_delegate_button_passes_a_pool_id_with_quotes_as_one_text(): void
    {
        $id = $this->poolWith(['hex' => 'a\'b"c&#39;d&#039;e&#x27;f&apos;g&quot;h&amp;apos;i\\']);

        $this->go_to(get_permalink($id));
        $this->assertSame(
            cpStakePools()->getPoolData($id)->toArray()['hex'],
            $this->delegatedPool($this->render('single-stake-pool'))
        );
    }

    /** @return array<string, array{string}> */
    public function for_pool_id_as_text(): array
    {
        return [
            'hexadecimal' => [str_repeat('0a', 28)],
            'number' => ['7'],
            'every ASCII character' => [implode('', range(' ', '~'))],
            'other languages' => ["caf\u{e9} \u{1f680}\n\u{2028}"],
        ] + $this->for_spelled_out_entity();
    }

    /**
     * @dataProvider for_pool_id_as_text
     */
    public function test_delegate_button_passes_the_pool_id_it_was_given(string $poolHex): void
    {
        $this->assertSame($poolHex, $this->delegatedPool($this->render('delegation', compact('poolHex'))));
    }

    /** @return array<string, array{string, string}> */
    public function for_hexadecimal_pool_id(): array
    {
        $id = str_repeat('0a', 28);

        return [
            'small letters' => [$id, $id],
            'capital letters' => [strtoupper($id), strtoupper($id)],
            'space after it' => [$id . '%20', $id . ' '],
        ];
    }

    /**
     * @dataProvider for_hexadecimal_pool_id
     */
    public function test_template_shortcode_shows_the_button_for_a_hexadecimal_pool_id(
        string $variable,
        string $expected
    ): void {
        $html = do_shortcode(
            '[cp-stake-pools_template name=delegation variables="poolHex=' . $variable . '&amp;text=Join us"]'
        );

        $this->assertSame($expected, $this->delegatedPool($html));
        $this->assertStringContainsString('Join us', $html);
    }

    /** @return array<string, array{string}> */
    public function for_other_pool_id(): array
    {
        return [
            'none' => ['text=Delegate'],
            'empty' => ['poolHex='],
            'blank' => ['poolHex=%20'],
            'pool ID in its other form' => ['poolHex=pool1abc'],
            'hexadecimal, then more text' => ['poolHex=0a0a pool'],
            'two lines' => ['poolHex=0a0a%0Apool'],
            'list' => ['poolHex%5B%5D=0a0a'],
        ];
    }

    /**
     * @dataProvider for_other_pool_id
     */
    public function test_template_shortcode_shows_no_button_for_another_pool_id(string $variables): void
    {
        $this->assertSame(
            '',
            do_shortcode('[cp-stake-pools_template name=delegation variables="' . $variables . '"]')
        );
    }

    public function test_editor_shows_pool_text_as_written(): void
    {
        $html = $this->renderEditor($this->poolWith($this->unusualText()));

        $this->assertShowsTextAsWritten($html);
        $this->assertShowsTextAsWritten(wp_kses_post($html));
    }

    public function test_data_shortcode_shows_a_text_as_written(): void
    {
        $id = $this->poolWith($this->unusualText());
        $name = do_shortcode('[cp-stake-pools_data key=name id=' . $id . ']');
        $description = do_shortcode('[cp-stake-pools_data key=description id=' . $id . ']');

        $this->assertShowsTextAsWritten($name . $description);
        $this->assertSame(self::NAME, $this->read($name));
        $this->assertSame(self::DESCRIPTION, $this->read($description));
    }

    public function test_data_shortcode_shows_all_data_as_json(): void
    {
        $id = $this->poolWith([
            'name' => "Bob's \"pool\" & co",
            'live_size' => 0.5,
            'owners' => ['stake1a', 'stake1b'],
        ]);
        $html = do_shortcode('[cp-stake-pools_data id=' . $id . ']');
        $data = json_decode(html_entity_decode($html, ENT_QUOTES | ENT_HTML5), true);

        $this->assertStringNotContainsString('"', $html);
        $this->assertSame("Bob's \"pool\" & co", $data['name']);
        $this->assertSame(0.5, $data['live_size']);
        $this->assertSame(['stake1a', 'stake1b'], $data['owners']);
    }

    public function test_data_shortcode_gives_back_unusual_text_in_lists_and_in_all_data(): void
    {
        $owners = [self::NAME, [self::DESCRIPTION, 'Bob &amp; Co', "caf\u{e9} \u{1f680} \\ /"]];
        $id = $this->poolWith(['owners' => $owners] + $this->unusualText());
        $list = do_shortcode('[cp-stake-pools_data key=owners id=' . $id . ']');
        $all = do_shortcode('[cp-stake-pools_data id=' . $id . ']');

        foreach ([$list, $all] as $html) {
            $this->assertSame($html, do_shortcode(do_shortcode($html)));
            $this->assertSame([], $this->tags($html));
        }

        $this->assertSame($owners, json_decode($this->read($list), true));

        $data = json_decode($this->read($all), true);

        $this->assertSame($owners, $data['owners']);
        $this->assertSame(self::NAME, $data['name']);
        $this->assertSame(self::DESCRIPTION, $data['description']);
    }

    /** @return array<string, array{string, string}> */
    public function for_data_value(): array
    {
        return [
            'text' => ['ticker', 'ABC'],
            'whole number' => ['live_delegators', '3'],
            'fraction' => ['live_saturation', '0.25'],
            'list' => ['owners', '&#x5B;&quot;stake1a&quot;&#x5D;'],
            'null' => ['retirement', ''],
            'empty text' => ['reward_account', ''],
            'empty list' => ['registration', '&#x5B;&#x5D;'],
            'unknown' => ['nothing', ''],
            'web address' => ['homepage', 'https://pool.example/?a=1&amp;b=2'],
        ];
    }

    /**
     * @dataProvider for_data_value
     */
    public function test_data_shortcode_prints_each_kind_of_value(string $key, string $expected): void
    {
        $id = $this->poolWith([
            'ticker' => 'ABC',
            'live_delegators' => 3,
            'live_saturation' => 0.25,
            'owners' => ['stake1a'],
            'retirement' => null,
            'reward_account' => '',
            'registration' => [],
            'homepage' => 'https://pool.example/?a=1&b=2',
        ]);

        $this->assertSame($expected, do_shortcode('[cp-stake-pools_data key=' . $key . ' id=' . $id . ']'));
    }

    /**
     * A theme's copy of a page template prints the values itself.
     */
    public function test_values_read_as_written_in_a_theme_template_that_prints_them(): void
    {
        $data = cpStakePools()->getPoolData($this->poolWith($this->unusualText()))->toArray();

        $this->assertShowsTextAsWritten('<pre>' . print_r($data, true) . '</pre>');
        $this->assertShowsTextAsWritten('<pre>' . esc_html(print_r($data, true)) . '</pre>');

        add_shortcode('theme', static function () use ($data): string {
            return '<p>' . $data['name'] . '</p><p>' . $data['description'] . '</p>';
        });

        $this->assertShowsTextAsWritten(do_shortcode('[theme]'));
        $this->assertShowsTextAsWritten(do_shortcode('[cp-stake-pools_component][theme][/cp-stake-pools_component]'));
    }

    public function test_ordinary_values_are_handed_out_unchanged(): void
    {
        $data = [
            'pool_id' => 'pool1abc',
            'hex' => 'ab12',
            'live_stake' => '42000000',
            'live_size' => 0.5,
            'live_delegators' => 3,
            'owners' => ['stake1a', 'stake1b'],
            'retirement' => [],
            'url' => 'https://pool.example/p.json',
            'ticker' => 'ABC',
            'name' => "Bob's \"best\" pool & caf\u{e9} \u{1f680}",
            'description' => "0% fee, 100% uptime; run by Bob & Co.\nJoin us: https://pool.example - don't wait!",
            'homepage' => 'https://pool.example/?a=1&b=2#top',
        ];

        $handedOut = cpStakePools()->getPoolData($this->poolWith($data))->toArray();

        $this->assertSame($data, array_intersect_key($handedOut, $data));
    }

    /**
     * print_r() and JSON put the field labels and list items in brackets of their own.
     */
    public function test_labels_and_lists_show_as_written_beside_shortcodes_of_the_same_name(): void
    {
        $id = $this->poolWith(['owners' => [7], 'retirement' => [[7, 'x' => [7]]]]);
        wp_update_post(['ID' => $id, 'post_content' => 'Owner: [name]']);

        foreach (['name', 'owners', 'x', '0', '7'] as $tag) {
            add_shortcode($tag, static function (): string {
                return 'SHORTCODE-OUTPUT';
            });
        }

        $editor = $this->renderEditor($id);

        $this->go_to(get_permalink($id));

        $outputs = [
            'single' => $this->render('single-stake-pool'),
            'archive' => $this->render('archive-stake-pool'),
            'single, by shortcode' => do_shortcode('[cp-stake-pools_template name=single-stake-pool]'),
            'archive, by shortcode' => do_shortcode('[cp-stake-pools_template name=archive-stake-pool]'),
            'editor' => $editor,
            'all data' => do_shortcode('[cp-stake-pools_data id=' . $id . ']'),
            'list' => do_shortcode('[cp-stake-pools_data key=owners id=' . $id . ']'),
            'nested list' => do_shortcode('[cp-stake-pools_data key=retirement id=' . $id . ']'),
        ];

        $this->assertStringContainsString('Owner: SHORTCODE-OUTPUT', $outputs['single']);

        foreach (str_replace('Owner: SHORTCODE-OUTPUT', '', $outputs) as $place => $html) {
            $this->assertStringContainsString('7', $html, $place);
            $this->assertStringNotContainsString('SHORTCODE-OUTPUT', do_shortcode(do_shortcode($html)), $place);
            $this->assertStringNotContainsString('SHORTCODE-OUTPUT', $this->reprint($html), $place);
        }
    }

    /** @return array<string, array{mixed}> */
    public function for_saved_data_that_is_not_a_list(): array
    {
        return [
            'text' => ['pool1abc'],
            'number' => [7],
            'yes' => [true],
            'object' => [(object) ['name' => 'Pool']],
        ];
    }

    /**
     * @dataProvider for_saved_data_that_is_not_a_list
     * @param mixed $saved
     */
    public function test_saved_data_that_is_not_a_list_reads_as_no_data($saved): void
    {
        $id = $this->poolWith([]);

        update_post_meta($id, 'cp_stake_pool', $saved);

        $this->assertSame(
            PoolData::INFO_STRUCTURE + PoolData::DETAILS_STRUCTURE,
            cpStakePools()->getPoolData($id)->toArray()
        );
    }

    /** @return array<string, array{string}> */
    public function for_spelled_out_entity(): array
    {
        return [
            'bracket' => ['&#91;pool-test&#93;'],
            'bracket, three digits' => ['&#091;pool-test&#093;'],
            'bracket, five digits' => ['&#00091;pool-test&#00093;'],
            'bracket, no semicolon' => ['&#91pool-test&#93 &#091pool-test&#093'],
            'bracket, hexadecimal' => ['&#x5B;pool-test&#X5d;'],
            'bracket, by name' => ['&lbrack;pool-test&rbrack;'],
            'less than' => ['&lt;b&gt;'],
            'quote' => ['&quot;two&quot; &#39;three&apos;'],
            'ampersand' => ['Bob &amp; Co'],
            'entity of an entity' => ['&amp;#91;pool-test&amp;#93; &amp;lt;'],
            'number of no character' => ['&#128; &#0; &#x110000;'],
            'mixed with brackets' => ['&#91;[pool-test]&#93;'],
            'not an entity' => ['R&D; AT&T &none; &#; &#x; & &;'],
        ];
    }

    /**
     * @dataProvider for_spelled_out_entity
     */
    public function test_spelled_out_entity_is_handed_out_as_written(string $text): void
    {
        $value = cpStakePools()->getPoolData($this->poolWith(['name' => $text]))->toArray()['name'];

        foreach ([$value, esc_html($value), esc_attr($value)] as $output) {
            $outputs = [$output, do_shortcode($output), do_shortcode(do_shortcode($output)), $this->reprint($output)];

            foreach ($outputs as $html) {
                $this->assertStringNotContainsString('SHORTCODE-OUTPUT', $html);
                $this->assertSame($text, $this->read($html));
            }
        }
    }

    /**
     * @dataProvider for_spelled_out_entity
     */
    public function test_text_in_an_attribute_is_handed_out_as_written(string $text): void
    {
        $text .= ' [pool-test]';
        $value = cpStakePools()->getPoolData($this->poolWith(['name' => $text]))->toArray()['name'];
        $html = $this->reprint('<a title="' . esc_attr($value) . '">Pool</a>');

        $this->assertStringNotContainsString('SHORTCODE-OUTPUT', $html);
        $this->assertStringContainsString('title="' . $text . '"', $this->read($html));
    }

    /** @return array<string, array{mixed, string}> */
    public function for_value_from_elsewhere(): array
    {
        return [
            'bracket' => ['[pool-test]', '[pool-test]'],
            'two digits' => ['&#91;pool-test&#93;', '[pool-test]'],
            'five digits' => ['&#00091;pool-test&#00093;', '[pool-test]'],
            'hexadecimal' => ['&#x5B;pool-test&#x5D;', '[pool-test]'],
            'field name' => [['&#91;pool-test&#93;' => 'x'], '[[pool-test]] => x'],
        ];
    }

    /**
     * A theme can show a value that did not come from toArray().
     *
     * @dataProvider for_value_from_elsewhere
     * @param mixed $value
     */
    public function test_value_from_elsewhere_shows_as_text($value, string $expected): void
    {
        $html = PoolData::asHtml($value);

        foreach ([$html, do_shortcode(do_shortcode($html)), $this->reprint($html)] as $output) {
            $this->assertStringContainsString($expected, $this->read($output));
        }
    }

    public function test_ampersand_that_starts_no_entity_is_left_alone(): void
    {
        $text = 'R&D; AT&T &none; &#912 &#; &#x; & &;';

        $this->assertSame($text, cpStakePools()->getPoolData($this->poolWith(['name' => $text]))->toArray()['name']);
    }

    /** @return array<string, array{string, string}> */
    public function for_address(): array
    {
        return [
            'not a web address' => ['data:text/plain,x', ''],
            'unknown scheme' => ['pool:abc', ''],
            'quote' => ['https://pool.example/"x', 'https://pool.example/x'],
            'no scheme' => ['pool.example', 'http://pool.example'],
            'blank' => ['', ''],
        ];
    }

    /**
     * @dataProvider for_address
     */
    public function test_only_web_addresses_are_handed_out_as_addresses(string $address, string $expected): void
    {
        $id = $this->poolWith(['url' => $address, 'homepage' => $address]);
        $data = cpStakePools()->getPoolData($id)->toArray();

        $this->assertSame($expected, $data['url']);
        $this->assertSame($expected, $data['homepage']);
    }

    /** @return array<string, string> */
    private function unusualText(): array
    {
        return ['name' => self::NAME, 'description' => self::DESCRIPTION];
    }

    /**
     * Saved as an earlier request would have, so nothing is requested and the texts are stored as given.
     *
     * @param array<string, mixed> $data
     */
    private function poolWith(array $data): int
    {
        return self::factory()->post->create([
            'post_type' => 'stake-pool',
            'meta_input' => [
                'pool_id' => 'pool1abc',
                'pool_network' => 'mainnet',
                'cp_stake_pool' => wp_slash($data + PoolData::INFO_STRUCTURE + PoolData::DETAILS_STRUCTURE),
                'tcs_cp_stake_pool' => time() + HOUR_IN_SECONDS,
            ],
        ]);
    }

    /** @param array<string, string> $data */
    private function answerRequestsWith(array $data): void
    {
        Blockfrost::useProjectIds('mainnetKey', 'testnetKey');

        add_action('cardanopress_blockfrost_init', static function (Blockfrost $blockfrost) use ($data): void {
            $handler = static function () use ($data) {
                return Create::promiseFor(new Response(200, [], (string) wp_json_encode($data)));
            };

            $blockfrost->setClient(new BlockfrostClient('mainnetKey', HandlerStack::create($handler)));
            $blockfrost->useLogger(new NullLogger());
        });
    }

    /** @param array<string, string> $variables */
    private function render(string $template, array $variables = []): string
    {
        ob_start();
        cpStakePools()->template($template, $variables);

        return (string) ob_get_clean();
    }

    /**
     * What the Delegate button hands to the wallet.
     *
     * @return mixed
     */
    private function delegatedPool(string $html)
    {
        $this->assertSame(1, preg_match('/x-on:click="handleDelegation\(([^"]*)\)"/', $html, $matches));

        return json_decode($this->read($matches[1]));
    }

    /**
     * A theme can print a value in a shortcode of its own that runs the output through wp_kses_post().
     */
    private function reprint(string $html): string
    {
        add_shortcode('theme-box', static function () use ($html): string {
            return wp_kses_post($html);
        });
        add_shortcode('theme-line', static function (): string {
            return '';
        });

        $output = do_shortcode(do_shortcode('[theme-box][theme-line]') . '[theme-line]');

        return do_shortcode(wp_kses_post($output) . '[theme-line]');
    }

    private function renderEditor(int $id): string
    {
        set_current_screen('stake-pool');

        $GLOBALS['pagenow'] = 'post.php';
        $_REQUEST['post'] = (string) $id;

        return (function (): string {
            return $this->getPoolData();
        })->call(new Admin(new NullLogger()));
    }

    private function assertShowsTextAsWritten(string $html): void
    {
        foreach ([$html, do_shortcode($html), do_shortcode(do_shortcode($html)), $this->reprint($html)] as $output) {
            $this->assertStringNotContainsString('data-pool', implode('', $this->tags($output)));
            $this->assertStringNotContainsString('<!-- wp:html', $output);
            $this->assertStringNotContainsString('SHORTCODE-OUTPUT', $output);
            $this->assertStringContainsString(self::NAME, $this->read($output));
            $this->assertStringContainsString(self::DESCRIPTION, $this->read($output));
        }
    }

    /** @return string[] */
    private function tags(string $html): array
    {
        preg_match_all('/<[^>]*>/', $html, $matches);

        return $matches[0];
    }

    private function read(string $html): string
    {
        return html_entity_decode($html, ENT_QUOTES | ENT_HTML5);
    }
}
