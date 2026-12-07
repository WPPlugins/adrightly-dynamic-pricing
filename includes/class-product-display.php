<?php
/**
 * Product Page Display Engine.
 *
 * Renders quantity pricing tables on single product pages without mutating catalog prices.
 *
 * @package DynamicPricingAndConditionalDiscounts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ADadrightly_dp_Product_Display {

	private static $instance = null;

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$settings = get_option( 'ADadrightly_dp_settings', array() );
		$show_table = isset( $settings['show_product_table'] ) ? $settings['show_product_table'] : 'yes';

		if ( 'yes' === $show_table ) {
			$position = isset( $settings['table_position'] ) ? $settings['table_position'] : 'before_add_to_cart_form';
			if ( 'after_add_to_cart_form' === $position ) {
				add_action( 'woocommerce_after_add_to_cart_form', array( $this, 'render_quantity_pricing_table' ), 15 );
			} elseif ( 'after_single_product_summary' === $position ) {
				add_action( 'woocommerce_after_single_product_summary', array( $this, 'render_quantity_pricing_table' ), 15 );
			} else {
				add_action( 'woocommerce_before_add_to_cart_form', array( $this, 'render_quantity_pricing_table' ), 15 );
			}
		}

		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_styles' ) );
	}

	/**
	 * Enqueue frontend styling.
	 */
	public function enqueue_frontend_styles() {
		if ( is_product() || is_cart() || is_checkout() ) {
			wp_enqueue_style(
				'adrightly-frontend',
				ADadrightly_dp_URL . 'assets/css/frontend-table.css',
				array(),
				ADadrightly_dp_VERSION
			);
		}
	}

	/**
	 * Render quantity pricing table on single product page.
	 */
	public function render_quantity_pricing_table() {
		global $product;

		if ( ! $product instanceof WC_Product ) {
			return;
		}

		$rules = ADadrightly_dp_Rule_Storage::get_compiled_rules();
		if ( empty( $rules ) ) {
			return;
		}

		$product_id   = $product->get_id();
		$product_cats = wc_get_product_term_ids( $product_id, 'product_cat' );
		$current_roles = $this->get_current_user_roles();

		// Find highest-priority matching bulk quantity rule.
		$matched_rule = null;
		foreach ( $rules as $rule ) {
			if ( 'bulk_quantity' !== $rule['rule_type'] || empty( $rule['tiers'] ) ) {
				continue;
			}

			// Role check.
			$target_roles = ! empty( $rule['user_roles'] ) ? $rule['user_roles'] : array( 'all' );
			if ( ! in_array( 'all', $target_roles, true ) ) {
				$role_intersect = array_intersect( $current_roles, $target_roles );
				if ( empty( $role_intersect ) ) {
					continue;
				}
			}

			// Product/Category check.
			$scope = $rule['apply_to'];
			if ( 'specific_products' === $scope ) {
				if ( ! in_array( $product_id, $rule['product_ids'], true ) ) {
					continue;
				}
			} elseif ( 'specific_categories' === $scope ) {
				$allowed_cats = ! empty( $rule['category_ids'] ) ? array_map( 'intval', $rule['category_ids'] ) : array();
				$cat_intersect = array_intersect( $product_cats, $allowed_cats );
				if ( empty( $cat_intersect ) ) {
					continue;
				}
			}

			$matched_rule = $rule;
			break;
		}

		if ( ! $matched_rule ) {
			return;
		}

		$base_price = (float) $product->get_price();
		$mode       = $matched_rule['discount_mode'];
		$tiers      = $matched_rule['tiers'];
		?>
		<div class="adrightly-pricing-table-container">
			<h4 class="adrightly-pricing-table-title"><?php esc_html_e( 'Volume Pricing & Bulk Discounts', 'adrightly-dynamic-pricing' ); ?></h4>
			<table class="adrightly-table" aria-label="<?php esc_attr_e( 'Bulk discount pricing brackets', 'adrightly-dynamic-pricing' ); ?>">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Quantity', 'adrightly-dynamic-pricing' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Discount', 'adrightly-dynamic-pricing' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Price Per Unit', 'adrightly-dynamic-pricing' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $tiers as $tier ) :
						$min = (int) $tier['min'];
						$max = ( null !== $tier['max'] && '' !== $tier['max'] ) ? (int) $tier['max'] : null;
						$val = (float) $tier['value'];

						if ( null !== $max ) {
							/* translators: 1: minimum quantity, 2: maximum quantity */
							$qty_label = sprintf( esc_html__( '%1$d - %2$d items', 'adrightly-dynamic-pricing' ), $min, $max );
						} else {
							/* translators: %d: minimum quantity for unbounded tier */
							$qty_label = sprintf( esc_html__( '%d+ items', 'adrightly-dynamic-pricing' ), $min );
						}

						if ( 'percentage' === $mode ) {
							/* translators: %s: percentage number */
							$discount_label = sprintf( esc_html__( '%s%% Off', 'adrightly-dynamic-pricing' ), (string) $val );
							$unit_price     = max( 0.0, $base_price * ( 1 - ( $val / 100.0 ) ) );
						} elseif ( 'fixed_amount' === $mode ) {
							/* translators: %s: formatted fixed discount amount */
							$discount_label = sprintf( esc_html__( '%s Off', 'adrightly-dynamic-pricing' ), wp_strip_all_tags( wc_price( $val ) ) );
							$unit_price     = max( 0.0, $base_price - $val );
						} else {
							$discount_label = esc_html__( 'Fixed Price', 'adrightly-dynamic-pricing' );
							$unit_price     = max( 0.0, $val );
						}
						?>
						<tr>
							<td><strong><?php echo esc_html( $qty_label ); ?></strong></td>
							<td><span class="adrightly-discount-tag"><?php echo esc_html( $discount_label ); ?></span></td>
							<td><span class="adrightly-unit-price"><?php echo wp_kses_post( wc_price( $unit_price ) ); ?></span></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	private function get_current_user_roles() {
		if ( is_user_logged_in() ) {
			$user = wp_get_current_user();
			return (array) $user->roles;
		}
		return array( 'guest' );
	}
}
