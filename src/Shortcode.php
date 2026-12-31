<?php

/**
 * @package ThemePlate
 * @since   0.1.0
 */

namespace PBWebDev\CardanoPress\StakePools;

use CardanoPress\Foundation\AbstractShortcode;

class Shortcode extends AbstractShortcode
{
    protected Application $application;

    public function __construct()
    {
        $this->application = Application::getInstance();
    }

    public function setupHooks(): void
    {
        add_shortcode('cp-stake-pools_component', [$this, 'doComponent']);
        add_shortcode('cp-stake-pools_template', [$this, 'doTemplate']);
        add_shortcode('cp-stake-pools_data', [$this, 'doData']);
    }

    public function doComponent($attributes, ?string $content = null): string
    {
        $html = '<div x-data="cardanoPressStakePools">';
        $html .= apply_filters('the_content', $content);
        $html .= '</div>';

        wp_enqueue_script(Manifest::HANDLE_PREFIX . 'script');

        return trim($html);
    }

    public function doTemplate(array $attributes): string
    {
        $args = shortcode_atts([
            'name' => '',
            'variables' => [],
            'if' => '',
        ], $attributes);

        if (empty($args['name'])) {
            return '';
        }

        if (isset($attributes['variables'])) {
            parse_str(str_replace('&amp;', '&', $args['variables']), $args['variables']);
        }

        // Wallets read this ID as hexadecimal text, so there is nothing to delegate to with any other text.
        if (! $this->isHexadecimal($args['variables']['poolHex'] ?? '')) {
            unset($args['variables']['poolHex']);
        }

        ob_start();
        $this->application->template($args['name'], $args['variables']);

        $html = ob_get_clean();

        if (empty($args['if'])) {
            return $html;
        }

        if (! $this->isAllowedCondition($args['if'])) {
            return '';
        }

        return '<template x-if="' . esc_attr($args['if']) . '">' . $html . '</template>';
    }

    /** @param mixed $value */
    private function isHexadecimal($value): bool
    {
        return is_string($value) && 1 === preg_match('/^\s*[\da-f]+\s*$/i', $value);
    }

    /**
     * Alpine evaluates x-if, so only simple identifiers are accepted, unless
     * the author of the current post is allowed to post unfiltered HTML.
     */
    protected function isAllowedCondition(string $condition): bool
    {
        $id = '!?\s*[a-zA-Z_]\w*';

        if (1 === preg_match('/^\s*' . $id . '(?:\s*(?:&&|\|\|)\s*' . $id . ')*\s*$/', $condition)) {
            return true;
        }

        $post = get_post();

        return $post && user_can((int) $post->post_author, 'unfiltered_html');
    }

    public function doData(array $attributes): string
    {
        $args = shortcode_atts([
            'key' => '',
            'id' => '',
        ], $attributes);

        if (empty($args['id'])) {
            $args['id'] = get_the_ID();
        }

        $pool = $this->application->getPoolData($args['id']);
        $value = $pool->toArray();

        return PoolData::asHtml($this->printOutput($value, $args['key']));
    }
}
