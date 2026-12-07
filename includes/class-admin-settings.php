<?php
/**
 * Global Admin Settings.
 *
 * Provides control over calculation modes, rule precedence, tier display, and cache rebuilding.
 *
 * @package DynamicPricingAndConditionalDiscounts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ADadrightly_dp_Admin_Settings {

	private static $instance = null;

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_menu', array( $this, 'register_settings_submenu' ), 60 );
		add_action( 'admin_init', array( $this, 'save_settings' ) );
	}

	/**
	 * Register settings submenu under WooCommerce.
	 */
	public function register_settings_submenu() {
		add_submenu_page(
			'woocommerce',
			__( 'Dynamic Pricing Settings', 'adrightly-dynamic-pricing' ),
			__( 'Pricing Settings', 'adrightly-dynamic-pricing' ),
			'manage_woocommerce',
			'adrightly-dp-settings',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Render the settings page.
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$settings = get_option( 'ADadrightly_dp_settings', array() );
		$calc_mode   = isset( $settings['calculation_mode'] ) ? $settings['calculation_mode'] : 'best_discount';
		$group_mode  = isset( $settings['quantity_group_mode'] ) ? $settings['quantity_group_mode'] : 'per_item';
		$show_table  = isset( $settings['show_product_table'] ) ? $settings['show_product_table'] : 'yes';
		$position    = isset( $settings['table_position'] ) ? $settings['table_position'] : 'before_add_to_cart_form';

		$compiled = ADadrightly_dp_Rule_Storage::get_compiled_rules();
		$compiled_count = is_array( $compiled ) ? count( $compiled ) : 0;
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Dynamic Pricing & Conditional Discounts Settings', 'adrightly-dynamic-pricing' ); ?></h1>

			<?php if ( isset( $_GET['ADadrightly_dp_updated'] ) ) : ?>
				<div class="notice notice-success is-dismissible">
					<p><?php esc_html_e( 'Settings saved successfully and rules cache rebuilt.', 'adrightly-dynamic-pricing' ); ?></p>
				</div>
			<?php endif; ?>

			<form method="post" action="">
				<?php wp_nonce_field( 'ADadrightly_dp_save_settings_action', 'ADadrightly_dp_settings_nonce' ); ?>

				<table class="form-table">
					<tbody>
						<tr>
							<th scope="row"><label for="ADadrightly_dp_calculation_mode"><?php esc_html_e( 'Rule Conflict Resolution', 'adrightly-dynamic-pricing' ); ?></label></th>
							<td>
								<select name="ADadrightly_dp_calculation_mode" id="ADadrightly_dp_calculation_mode">
									<option value="best_discount" <?php selected( $calc_mode, 'best_discount' ); ?>><?php esc_html_e( 'Apply Best Discount (Maximum savings for shopper)', 'adrightly-dynamic-pricing' ); ?></option>
									<option value="first_priority" <?php selected( $calc_mode, 'first_priority' ); ?>><?php esc_html_e( 'Apply First Matching Rule by Priority (Menu Order)', 'adrightly-dynamic-pricing' ); ?></option>
								</select>
								<p class="description"><?php esc_html_e( 'Determines which rule takes precedence when multiple rules match the same cart item.', 'adrightly-dynamic-pricing' ); ?></p>
							</td>
						</tr>

						<tr>
							<th scope="row"><label for="ADadrightly_dp_quantity_group_mode"><?php esc_html_e( 'Quantity Aggregation Mode', 'adrightly-dynamic-pricing' ); ?></label></th>
							<td>
								<select name="ADadrightly_dp_quantity_group_mode" id="ADadrightly_dp_quantity_group_mode">
									<option value="per_item" <?php selected( $group_mode, 'per_item' ); ?>><?php esc_html_e( 'Per Line Item (Individual variation / product line)', 'adrightly-dynamic-pricing' ); ?></option>
									<option value="per_product" <?php selected( $group_mode, 'per_product' ); ?>><?php esc_html_e( 'Across Variations (Sum all variations of the same product)', 'adrightly-dynamic-pricing' ); ?></option>
									<option value="per_category" <?php selected( $group_mode, 'per_category' ); ?>><?php esc_html_e( 'Across Category (Sum all products in the matching category)', 'adrightly-dynamic-pricing' ); ?></option>
								</select>
								<p class="description"><?php esc_html_e( 'Choose how quantities are counted toward volume discount brackets.', 'adrightly-dynamic-pricing' ); ?></p>
							</td>
						</tr>

						<tr>
							<th scope="row"><?php esc_html_e( 'Product Page Pricing Table', 'adrightly-dynamic-pricing' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="ADadrightly_dp_show_product_table" value="yes" <?php checked( $show_table, 'yes' ); ?> />
									<?php esc_html_e( 'Display volume pricing discount table on single product pages', 'adrightly-dynamic-pricing' ); ?>
								</label>
							</td>
						</tr>

						<tr>
							<th scope="row"><label for="ADadrightly_dp_table_position"><?php esc_html_e( 'Table Position', 'adrightly-dynamic-pricing' ); ?></label></th>
							<td>
								<select name="ADadrightly_dp_table_position" id="ADadrightly_dp_table_position">
									<option value="before_add_to_cart_form" <?php selected( $position, 'before_add_to_cart_form' ); ?>><?php esc_html_e( 'Before Add to Cart Button', 'adrightly-dynamic-pricing' ); ?></option>
									<option value="after_add_to_cart_form" <?php selected( $position, 'after_add_to_cart_form' ); ?>><?php esc_html_e( 'After Add to Cart Button', 'adrightly-dynamic-pricing' ); ?></option>
									<option value="after_single_product_summary" <?php selected( $position, 'after_single_product_summary' ); ?>><?php esc_html_e( 'After Product Summary', 'adrightly-dynamic-pricing' ); ?></option>
								</select>
							</td>
						</tr>

						<tr>
							<th scope="row"><?php esc_html_e( 'Active Rules Cache Status', 'adrightly-dynamic-pricing' ); ?></th>
							<td>
								<p>
									<strong>
										<?php
										/* translators: %d: count of compiled rules currently active in cache */
										printf( esc_html__( '%d Active Rules Compiled in High-Speed Cache.', 'adrightly-dynamic-pricing' ), absint( $compiled_count ) );
										?>
									</strong>
								</p>
								<p class="description"><?php esc_html_e( 'Rules are compiled automatically when saved. Rebuilding manually guarantees zero stale state.', 'adrightly-dynamic-pricing' ); ?></p>
							</td>
						</tr>
					</tbody>
				</table>

				<p class="submit">
					<input type="submit" name="ADadrightly_dp_submit_settings" class="button button-primary" value="<?php esc_attr_e( 'Save Settings & Rebuild Cache', 'adrightly-dynamic-pricing' ); ?>" />
				</p>
			</form>
		</div>
		<?php
	}

	/**
	 * Process settings form submission.
	 */
	public function save_settings() {
		if ( ! isset( $_POST['ADadrightly_dp_submit_settings'] ) ) {
			return;
		}

		if ( ! isset( $_POST['ADadrightly_dp_settings_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['ADadrightly_dp_settings_nonce'] ), 'ADadrightly_dp_save_settings_action' ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$calc_mode  = isset( $_POST['ADadrightly_dp_calculation_mode'] ) ? sanitize_text_field( wp_unslash( $_POST['ADadrightly_dp_calculation_mode'] ) ) : 'best_discount';
		$group_mode = isset( $_POST['ADadrightly_dp_quantity_group_mode'] ) ? sanitize_text_field( wp_unslash( $_POST['ADadrightly_dp_quantity_group_mode'] ) ) : 'per_item';
		$show_table = isset( $_POST['ADadrightly_dp_show_product_table'] ) ? 'yes' : 'no';
		$position   = isset( $_POST['ADadrightly_dp_table_position'] ) ? sanitize_text_field( wp_unslash( $_POST['ADadrightly_dp_table_position'] ) ) : 'before_add_to_cart_form';

		$new_settings = array(
			'calculation_mode'    => $calc_mode,
			'quantity_group_mode' => $group_mode,
			'show_product_table'  => $show_table,
			'table_position'      => $position,
		);

		update_option( 'ADadrightly_dp_settings', $new_settings );

		// Rebuild rules compiler.
		ADadrightly_dp_Rule_Storage::get_instance()->compile_active_rules();

		wp_safe_redirect( add_query_arg( array(
			'page'               => 'adrightly-dp-settings',
			'ADadrightly_dp_updated' => '1',
		), admin_url( 'admin.php' ) ) );
		exit;
	}
}
