<?php

/**
 * The template for displaying the button to process the delegation.
 *
 * This can be overridden by copying it to yourtheme/cardanopress/stake-pools/delegation.php.
 *
 * @package ThemePlate
 * @since   0.1.0
 */

if (empty($poolHex)) {
    return;
}

if (empty($text)) {
    $text = 'Delegate';
}

$poolHexJson = wp_json_encode((string) $poolHex, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);

?>

<button
    class="btn btn-primary"
    x-on:click="<?php echo esc_attr('handleDelegation(' . $poolHexJson . ')'); ?>"
    x-bind:disabled="isProcessing"
>
    <?php echo esc_html($text); ?>
</button>
