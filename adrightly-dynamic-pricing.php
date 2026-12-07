<?php
/**
 * Plugin Name:       AdRightly: Dynamic Pricing & Conditional Discounts for WooCommerce
 * Plugin URI:        https://wordpress.org/plugins/adrightly-dynamic-pricing/
 * Description:       Automated bulk quantity tiers, wholesale customer role pricing, and cart subtotal discount rules for WooCommerce. 100% HPOS native.
 * Version:           1.0.0
 * Author:            AdRightly
 * Author URI:        https://profiles.wordpress.org/adrightly/
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       adrightly-dynamic-pricing
 * Domain Path:       /languages
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 6.0
 * WC tested up to:   9.5
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ADadrightly_dp_VERSION', '1.0.0' );
define( 'ADadrightly_dp_FILE', __FILE__ );
define( 'ADadrightly_dp_PATH', plugin_dir_path( __FILE__ ) );
define( 'ADadrightly_dp_URL', plugin_dir_url( __FILE__ ) );

/**
 * Declare High-Performance Order Storage (HPOS) compatibility.
 */
add_action( 'before_woocommerce_init', 'ADadrightly_dp_declare_hpos_compatibility' );
function ADadrightly_dp_declare_hpos_compatibility() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
			'custom_order_tables',
			__FILE__,
			true
		);
	}
}

/**
 * Initialize plugin components after plugins loaded.
 */
add_action( 'plugins_loaded', 'ADadrightly_dp_init' );
function ADadrightly_dp_init() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'ADadrightly_dp_missing_woocommerce_notice' );
		return;
	}

	load_plugin_textdomain(
		'adrightly-dynamic-pricing',
		false,
		dirname( plugin_basename( __FILE__ ) ) . '/languages'
	);

	require_once ADadrightly_dp_PATH . 'includes/class-rule-storage.php';
	require_once ADadrightly_dp_PATH . 'includes/class-pricing-engine.php';
	require_once ADadrightly_dp_PATH . 'includes/class-product-display.php';
	require_once ADadrightly_dp_PATH . 'includes/class-admin-settings.php';

	ADadrightly_dp_Rule_Storage::get_instance();
	ADadrightly_dp_Pricing_Engine::get_instance();
	ADadrightly_dp_Product_Display::get_instance();
	ADadrightly_dp_Admin_Settings::get_instance();
}

/**
 * Admin notice if WooCommerce is inactive.
 */
function ADadrightly_dp_missing_woocommerce_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	?>
	<div class="notice notice-error">
		<p><?php esc_html_e( 'AdRightly requires WooCommerce to be installed and active.', 'adrightly-dynamic-pricing' ); ?></p>
	</div>
	<?php
}

/**
 * Plugin activation hook.
 */
register_activation_hook( __FILE__, 'ADadrightly_dp_activate' );
function ADadrightly_dp_activate() {
	if ( ! get_option( 'ADadrightly_dp_settings' ) ) {
		$default_settings = array(
			'calculation_mode'     => 'best_discount',
			'show_product_table'   => 'yes',
			'table_position'       => 'before_add_to_cart_form',
			'quantity_group_mode'  => 'per_item',
		);
		update_option( 'ADadrightly_dp_settings', $default_settings );
	}
}
