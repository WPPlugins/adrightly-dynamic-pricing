<?php
/**
 * Pricing Engine.
 *
 * Evaluates cart items against compiled discount rules, computes accurate
 * line-item pricing, resolves rule conflicts, and records metadata cleanly in HPOS.
 *
 * @package DynamicPricingAndConditionalDiscounts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ADadrightly_dp_Pricing_Engine {

	private static $instance = null;
	private $calculating = false;

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'calculate_discounts' ), 20, 1 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'record_order_line_item_meta' ), 10, 4 );
		add_filter( 'woocommerce_cart_item_price', array( $this, 'render_cart_item_strikethrough' ), 10, 3 );
		add_action( 'woocommerce_after_cart_item_name', array( $this, 'render_cart_discount_badge' ), 10, 2 );
	}

	/**
	 * Main discount calculation hook.
	 *
	 * @param WC_Cart $cart Cart object.
	 */
	public function calculate_discounts( $cart ) {
		if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
			return;
		}

		if ( $this->calculating ) {
			return;
		}

		if ( ! $cart || $cart->is_empty() ) {
			return;
		}

		$this->calculating = true;

		$rules = ADadrightly_dp_Rule_Storage::get_compiled_rules();
		if ( empty( $rules ) ) {
			$this->calculating = false;
			return;
		}

		$settings = get_option( 'ADadrightly_dp_settings', array() );
		$calc_mode = isset( $settings['calculation_mode'] ) ? $settings['calculation_mode'] : 'best_discount';
		$group_mode = isset( $settings['quantity_group_mode'] ) ? $settings['quantity_group_mode'] : 'per_item';

		// Phase 1: Pre-calculate quantities and raw subtotal for condition evaluation.
		$cart_contents = $cart->get_cart();
		$raw_subtotal = 0.0;
		$product_quantities = array();
		$category_quantities = array();

		foreach ( $cart_contents as $cart_item_key => $cart_item ) {
			$product = $cart_item['data'];
			if ( ! $product instanceof WC_Product ) {
				continue;
			}

			// Preserve the genuine base price across recalculations to prevent double-discount compounding.
			if ( ! isset( $cart_item['adrightly_original_price'] ) ) {
				$base_price = (float) $product->get_price();
				$cart->cart_contents[ $cart_item_key ]['adrightly_original_price'] = $base_price;
			} else {
				$base_price = (float) $cart_item['adrightly_original_price'];
			}

			$qty = absint( $cart_item['quantity'] );
			$raw_subtotal += ( $base_price * $qty );

			$parent_id = $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id();
			$product_quantities[ $parent_id ] = isset( $product_quantities[ $parent_id ] ) ? $product_quantities[ $parent_id ] + $qty : $qty;

			$categories = wc_get_product_term_ids( $parent_id, 'product_cat' );
			foreach ( $categories as $cat_id ) {
				$category_quantities[ $cat_id ] = isset( $category_quantities[ $cat_id ] ) ? $category_quantities[ $cat_id ] + $qty : $qty;
			}
		}

		$current_user_roles = $this->get_current_user_roles();

		// Phase 2: Evaluate and apply rules to each cart item.
		foreach ( $cart_contents as $cart_item_key => $cart_item ) {
			$product = $cart_item['data'];
			if ( ! $product instanceof WC_Product ) {
				continue;
			}

			$original_price = (float) $cart->cart_contents[ $cart_item_key ]['adrightly_original_price'];
			$item_qty = absint( $cart_item['quantity'] );
			$product_id = $product->get_id();
			$parent_id = $product->is_type( 'variation' ) ? $product->get_parent_id() : $product_id;
			$product_cats = wc_get_product_term_ids( $parent_id, 'product_cat' );

			$eligible_matches = array();

			foreach ( $rules as $rule ) {
				if ( ! $this->is_user_eligible( $rule, $current_user_roles ) ) {
					continue;
				}

				if ( ! $this->is_product_eligible( $rule, $product_id, $parent_id, $product_cats ) ) {
					continue;
				}

				if ( ! empty( $rule['min_subtotal'] ) && $raw_subtotal < (float) $rule['min_subtotal'] ) {
					continue;
				}

				$evaluated_qty = $item_qty;
				if ( 'per_product' === $group_mode && isset( $product_quantities[ $parent_id ] ) ) {
					$evaluated_qty = $product_quantities[ $parent_id ];
				} elseif ( 'per_category' === $group_mode && ! empty( $rule['category_ids'] ) ) {
					$cat_sum = 0;
					foreach ( $rule['category_ids'] as $cid ) {
						if ( isset( $category_quantities[ $cid ] ) ) {
							$cat_sum += $category_quantities[ $cid ];
						}
					}
					if ( $cat_sum > 0 ) {
						$evaluated_qty = $cat_sum;
					}
				}

				$discount_calculation = $this->calculate_rule_discount( $rule, $original_price, $evaluated_qty );
				if ( $discount_calculation['savings_per_unit'] > 0 ) {
					$eligible_matches[] = array(
						'rule_id'          => $rule['id'],
						'rule_title'       => $rule['title'],
						'priority'         => (int) $rule['priority'],
						'savings_per_unit' => $discount_calculation['savings_per_unit'],
						'new_unit_price'   => $discount_calculation['new_unit_price'],
						'discount_label'   => $discount_calculation['discount_label'],
					);
				}
			}

			if ( empty( $eligible_matches ) ) {
				// Reset to original price if no rules matched.
				$product->set_price( $original_price );
				unset( $cart->cart_contents[ $cart_item_key ]['adrightly_applied_discount'] );
				continue;
			}

			// Phase 3: Resolve conflicts (Best Discount vs First Priority).
			$winning_rule = null;
			if ( 'first_priority' === $calc_mode ) {
				usort( $eligible_matches, function( $a, $b ) {
					if ( $a['priority'] === $b['priority'] ) {
						return ( $b['savings_per_unit'] <=> $a['savings_per_unit'] );
					}
					return ( $a['priority'] <=> $b['priority'] );
				} );
				$winning_rule = $eligible_matches[0];
			} else {
				// Default: best discount (highest savings for buyer).
				usort( $eligible_matches, function( $a, $b ) {
					return ( $b['savings_per_unit'] <=> $a['savings_per_unit'] );
				} );
				$winning_rule = $eligible_matches[0];
			}

			// Apply new price directly to cart item product instance.
			$product->set_price( $winning_rule['new_unit_price'] );

			$cart->cart_contents[ $cart_item_key ]['adrightly_applied_discount'] = array(
				'rule_id'          => $winning_rule['rule_id'],
				'rule_title'       => $winning_rule['rule_title'],
				'savings_per_unit' => $winning_rule['savings_per_unit'],
				'savings_total'    => $winning_rule['savings_per_unit'] * $item_qty,
				'original_price'   => $original_price,
				'new_unit_price'   => $winning_rule['new_unit_price'],
				'discount_label'   => $winning_rule['discount_label'],
			);
		}

		$this->calculating = false;
	}

	/**
	 * Compute unit savings based on rule type and tiers.
	 *
	 * // note: guarantees unit price never drops below 0.00.
	 */
	private function calculate_rule_discount( $rule, $original_price, $quantity ) {
		$savings_per_unit = 0.0;
		$discount_label = '';

		if ( 'bulk_quantity' === $rule['rule_type'] ) {
			$tiers = ! empty( $rule['tiers'] ) ? $rule['tiers'] : array();
			$matched_tier = null;

			foreach ( $tiers as $tier ) {
				$min = (int) $tier['min'];
				$max = ( null !== $tier['max'] && '' !== $tier['max'] ) ? (int) $tier['max'] : PHP_INT_MAX;

				if ( $quantity >= $min && $quantity <= $max ) {
					$matched_tier = $tier;
					break;
				}
			}

			if ( ! $matched_tier ) {
				return array(
					'savings_per_unit' => 0.0,
					'new_unit_price'   => $original_price,
					'discount_label'   => '',
				);
			}

			$mode = $rule['discount_mode'];
			$rate = (float) $matched_tier['value'];

			if ( 'percentage' === $mode ) {
				$savings_per_unit = $original_price * ( $rate / 100.0 );
				/* translators: %s: percentage discount */
				$discount_label = sprintf( __( '%s%% Bulk Discount', 'adrightly-dynamic-pricing' ), (string) $rate );
			} elseif ( 'fixed_amount' === $mode ) {
				$savings_per_unit = min( $original_price, $rate );
				/* translators: %s: formatted fixed discount amount */
				$discount_label = sprintf( __( '%s Bulk Discount', 'adrightly-dynamic-pricing' ), wp_strip_all_tags( wc_price( $rate ) ) );
			} elseif ( 'fixed_price' === $mode ) {
				$new_price = max( 0.0, $rate );
				$savings_per_unit = max( 0.0, $original_price - $new_price );
				$discount_label = __( 'Special Bulk Price', 'adrightly-dynamic-pricing' );
			}
		} else {
			// Subtotal or Role based discount.
			$mode = $rule['discount_mode'];
			$rate = (float) $rule['discount_value'];

			if ( 'percentage' === $mode ) {
				$savings_per_unit = $original_price * ( $rate / 100.0 );
				/* translators: %s: percentage discount */
				$discount_label = sprintf( __( '%s%% Discount', 'adrightly-dynamic-pricing' ), (string) $rate );
			} elseif ( 'fixed_amount' === $mode ) {
				$savings_per_unit = min( $original_price, $rate );
				/* translators: %s: formatted fixed discount amount */
				$discount_label = sprintf( __( '%s Discount', 'adrightly-dynamic-pricing' ), wp_strip_all_tags( wc_price( $rate ) ) );
			} elseif ( 'fixed_price' === $mode ) {
				$new_price = max( 0.0, $rate );
				$savings_per_unit = max( 0.0, $original_price - $new_price );
				$discount_label = __( 'Special Member Price', 'adrightly-dynamic-pricing' );
			}
		}

		$new_unit_price = max( 0.0, $original_price - $savings_per_unit );

		return array(
			'savings_per_unit' => round( $savings_per_unit, 4 ),
			'new_unit_price'   => round( $new_unit_price, 4 ),
			'discount_label'   => $discount_label,
		);
	}

	/**
	 * Check user role eligibility.
	 */
	private function is_user_eligible( $rule, $current_roles ) {
		$target_roles = ! empty( $rule['user_roles'] ) ? $rule['user_roles'] : array( 'all' );
		if ( in_array( 'all', $target_roles, true ) ) {
			return true;
		}
		foreach ( $current_roles as $role ) {
			if ( in_array( $role, $target_roles, true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Check product/category scoping.
	 */
	private function is_product_eligible( $rule, $product_id, $parent_id, $product_cats ) {
		$scope = $rule['apply_to'];
		if ( 'all_products' === $scope ) {
			return true;
		}

		if ( 'specific_products' === $scope ) {
			$allowed_ids = ! empty( $rule['product_ids'] ) ? $rule['product_ids'] : array();
			return in_array( $product_id, $allowed_ids, true ) || in_array( $parent_id, $allowed_ids, true );
		}

		if ( 'specific_categories' === $scope ) {
			$allowed_cats = ! empty( $rule['category_ids'] ) ? array_map( 'intval', $rule['category_ids'] ) : array();
			$matched = array_intersect( $product_cats, $allowed_cats );
			return ! empty( $matched );
		}

		return false;
	}

	/**
	 * Retrieve current roles including guest tag.
	 */
	private function get_current_user_roles() {
		if ( is_user_logged_in() ) {
			$user = wp_get_current_user();
			return (array) $user->roles;
		}
		return array( 'guest' );
	}

	/**
	 * Render strikethrough price in cart table.
	 */
	public function render_cart_item_strikethrough( $price_html, $cart_item, $cart_item_key ) {
		if ( isset( $cart_item['adrightly_applied_discount'] ) ) {
			$original = (float) $cart_item['adrightly_applied_discount']['original_price'];
			$new      = (float) $cart_item['adrightly_applied_discount']['new_unit_price'];
			return sprintf( '<del>%s</del> <ins>%s</ins>', wc_price( $original ), wc_price( $new ) );
		}
		return $price_html;
	}

	/**
	 * Render discount badge under item title.
	 */
	public function render_cart_discount_badge( $cart_item, $cart_item_key ) {
		if ( isset( $cart_item['adrightly_applied_discount'] ) ) {
			$label = $cart_item['adrightly_applied_discount']['discount_label'];
			$title = $cart_item['adrightly_applied_discount']['rule_title'];
			echo '<div class="adrightly-cart-badge"><small><span class="dashicons dashicons-tag" style="font-size:14px;vertical-align:text-bottom;"></span> ' . esc_html( $title ) . ' (' . esc_html( $label ) . ')</small></div>';
		}
	}

	/**
	 * Record discount details on HPOS order line items during checkout.
	 */
	public function record_order_line_item_meta( $item, $cart_item_key, $values, $order ) {
		if ( isset( $values['adrightly_applied_discount'] ) ) {
			$discount = $values['adrightly_applied_discount'];
			$item->add_meta_data( '_adrightly_rule_name', $discount['rule_title'], true );
			$item->add_meta_data( '_adrightly_rule_id', $discount['rule_id'], true );
			$item->add_meta_data( '_adrightly_savings_total', round( (float) $discount['savings_total'], 2 ), true );
		}
	}
}
