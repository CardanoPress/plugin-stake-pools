<?php

/**
 * @package ThemePlate
 * @since   0.1.0
 */

namespace PBWebDev\CardanoPress\StakePools;

use PBWebDev\CardanoPress\Blockfrost;
use WP_Error;

class PoolData
{
    protected int $postId;
    protected string $poolId;
    protected string $network;

    public const EXPIRATION = 15; // in minutes

    public const INFO_STRUCTURE = [
        'pool_id' => '',
        'hex' => '',
        'vrf_key' => '',
        'blocks_minted' => 0,
        'blocks_epoch' => 0,
        'live_stake' => 0,
        'live_size' => 0.0,
        'live_saturation' => 0.0,
        'live_delegators' => 0,
        'active_stake' => 0,
        'active_size' => 0.0,
        'declared_pledge' => 0,
        'live_pledge' => 0,
        'margin_cost' => 0.0,
        'fixed_cost' => 0,
        'reward_account' => '',
        'owners' => [''],
        'registration' => [''],
        'retirement' => [''],
    ];

    public const DETAILS_STRUCTURE = [
        'url' => '',
        'hash' => '',
        'ticker' => '',
        'name' => '',
        'description' => '',
        'homepage' => '',
    ];

    /** The hexadecimal form, as WordPress writes a decimal one in more than one way. */
    private const BRACKETS = ['[' => '&#x5B;', ']' => '&#x5D;'];
    private const PLAIN_TEXT = ['<' => '&lt;', '>' => '&gt;'] + self::BRACKETS;

    public function __construct(int $postId)
    {
        $this->postId = $postId;
        $this->poolId = get_post_meta($this->postId, 'pool_id', true);
        $this->network = get_post_meta($this->postId, 'pool_network', true);
    }

    public function toArray()
    {
        if ('' === $this->poolId) {
            return array_merge(self::INFO_STRUCTURE, self::DETAILS_STRUCTURE);
        }

        $poolData = Application::getInstance()->cacheManager()->assign('post_' . $this->postId)->remember(
            'cp_stake_pool',
            [$this, 'getAll'],
            self::EXPIRATION * MINUTE_IN_SECONDS
        );

        if (empty($poolData) || ! is_array($poolData)) {
            return array_merge(self::INFO_STRUCTURE, self::DETAILS_STRUCTURE);
        }

        return $this->asPlainText($poolData);
    }

    /**
     * Shows any value as text, in one form for every bracket: those of the text, of print_r() and of JSON.
     *
     * @param mixed $value
     */
    public static function asHtml($value): string
    {
        return strtr(
            esc_html(print_r($value, true)),
            self::BRACKETS + ['&#091;' => self::BRACKETS['['], '&#093;' => self::BRACKETS[']']]
        );
    }

    /**
     * Themes print these values in their own copies of the templates, so a pool's texts read as written there too.
     *
     * Quotes are left alone: as entities they would end a string in a theme that prints the values as JSON.
     *
     * @param array<string, mixed> $poolData
     * @return array<string, mixed>
     */
    private function asPlainText(array $poolData): array
    {
        foreach (['url', 'homepage'] as $key) {
            if (is_string($poolData[$key] ?? null)) {
                $poolData[$key] = esc_url_raw($poolData[$key]);
            }
        }

        array_walk_recursive($poolData, static function (&$value): void {
            if (is_string($value)) {
                $value = strtr(self::spellOutEntities($value), self::PLAIN_TEXT);
            }
        });

        return $poolData;
    }

    /**
     * A page would show the character of an entity that a pool wrote in its text, not the entity itself.
     * WordPress adds the semicolon that a bracket's number lacks, so that form counts as an entity too.
     */
    private static function spellOutEntities(string $text): string
    {
        return (string) preg_replace_callback(
            '/&(#\d++;|#x[\da-f]++;|[a-z][a-z\d]*+;|#0*+9[13](?!\d))/i',
            static function (array $match): string {
                [$written, $name] = $match;

                if ('#' !== $name[0] && html_entity_decode($written, ENT_QUOTES | ENT_HTML5, 'UTF-8') === $written) {
                    return $written;
                }

                return '&amp;' . $name;
            },
            $text
        );
    }

    public function getInfo(): array
    {
        if (! Application::getInstance()->isReady()) {
            return self::INFO_STRUCTURE;
        }

        if (! Blockfrost::isReady($this->network)) {
            return [];
        }

        return (new Blockfrost($this->network))->getPoolInfo($this->poolId);
    }

    public function getDetails(): array
    {
        if (! Application::getInstance()->isReady()) {
            return self::DETAILS_STRUCTURE;
        }

        if (! Blockfrost::isReady($this->network)) {
            return [];
        }

        return (new Blockfrost($this->network))->getPoolDetails($this->poolId);
    }

    public function getAll()
    {
        $this->useOlderCoreApiKeys();

        $poolData = array_merge($this->getInfo(), $this->getDetails());

        if ($poolData === array_merge(self::INFO_STRUCTURE, self::DETAILS_STRUCTURE)) {
            return new WP_Error(Admin::OPTION_KEY, __('Application not ready', 'cardanopress-stake-pools'));
        }

        if (empty($poolData)) {
            return new WP_Error(Admin::OPTION_KEY, __('Blockfrost not ready', 'cardanopress-stake-pools'));
        }

        return $poolData;
    }

    /**
     * Core 2.0 reads its API Keys itself; an older core sets them on init, which a queued refresh can run before.
     */
    private function useOlderCoreApiKeys(): void
    {
        if (
            ! Application::getInstance()->isReady() ||
            version_compare(cardanoPress()->getData('Version'), '2.0.0', '>=') ||
            Blockfrost::isReady($this->network)
        ) {
            return;
        }

        $keys = cardanoPress()->option('blockfrost_project_id');

        Blockfrost::useProjectIds($keys['mainnet'] ?? '', $keys['testnet'] ?? '');
    }
}
