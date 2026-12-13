<?php

/**
 * @package ThemePlate
 * @since   0.1.0
 */

namespace PBWebDev\CardanoPress\StakePools;

use CardanoPress\Foundation\AbstractTemplates;

class Templates extends AbstractTemplates
{
    public const OVERRIDES_PREFIX = 'cardanopress/stake-pools/';

    protected function initialize(): void
    {
    }

    protected function getLoaderFile(): string
    {
        // The templates render through the core plugin, so without it the theme's own template is used.
        if (! Application::getInstance()->isReady()) {
            return '';
        }

        $template = '';

        if (is_singular('stake-pool')) {
            $template = 'single-stake-pool.php';
        } elseif (is_post_type_archive('stake-pool')) {
            $template = 'archive-stake-pool.php';
        }

        return $template;
    }
}
