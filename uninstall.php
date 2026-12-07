<?php
/**
 * Clean uninstaller.
 *
 * Runs when the plugin is deleted via the WordPress admin panel.
 * Purges compiled rules cache and plugin settings.
 *
 * @package DynamicPricingAndConditionalDiscounts
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'ADadrightly_dp_settings' );
delete_option( 'adrightly_compiled_rules' );
