<?php
/**
 * Rule Storage and Compiler Engine.
 *
 * Handles custom post type registration, rule editing meta boxes,
 * input sanitization, and compiles published rules into an optimized single option.
 *
 * @package DynamicPricingAndConditionalDiscounts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ADadrightly_dp_Rule_Storage {

	private static $instance = null;
	private static $compiled_rules_cache = null;

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'init', array( $this, 'register_post_type' ) );
		add_action( 'add_meta_boxes', array( $this, 'add_meta_boxes' ) );
		add_action( 'save_post_adrightly_rule', array( $this, 'save_rule_meta' ), 10, 2 );
		add_action( 'deleted_post', array( $this, 'on_rule_status_change' ) );
		add_action( 'trashed_post', array( $this, 'on_rule_status_change' ) );
		add_action( 'untrashed_post', array( $this, 'on_rule_status_change' ) );

		add_filter( 'manage_adrightly_rule_posts_columns', array( $this, 'register_admin_columns' ) );
		add_action( 'manage_adrightly_rule_posts_custom_column', array( $this, 'render_admin_columns' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
	}

	/**
	 * Register CPT for discount rules.
	 */
	public function register_post_type() {
		$labels = array(
			'name'               => _x( 'Discount Rules', 'post type general name', 'adrightly-dynamic-pricing' ),
			'singular_name'      => _x( 'Discount Rule', 'post type singular name', 'adrightly-dynamic-pricing' ),
			'menu_name'          => _x( 'Dynamic Pricing', 'admin menu', 'adrightly-dynamic-pricing' ),
			'name_admin_bar'     => _x( 'Discount Rule', 'add new on admin bar', 'adrightly-dynamic-pricing' ),
			'add_new'            => _x( 'Add New Rule', 'discount rule', 'adrightly-dynamic-pricing' ),
			'add_new_item'       => __( 'Add New Discount Rule', 'adrightly-dynamic-pricing' ),
			'new_item'           => __( 'New Discount Rule', 'adrightly-dynamic-pricing' ),
			'edit_item'          => __( 'Edit Discount Rule', 'adrightly-dynamic-pricing' ),
			'view_item'          => __( 'View Discount Rule', 'adrightly-dynamic-pricing' ),
			'all_items'          => __( 'All Discount Rules', 'adrightly-dynamic-pricing' ),
			'search_items'       => __( 'Search Discount Rules', 'adrightly-dynamic-pricing' ),
			'not_found'          => __( 'No discount rules found.', 'adrightly-dynamic-pricing' ),
			'not_found_in_trash' => __( 'No discount rules found in Trash.', 'adrightly-dynamic-pricing' ),
		);

		$args = array(
			'labels'             => $labels,
			'public'             => false,
			'publicly_queryable' => false,
			'show_ui'            => true,
			'show_in_menu'       => 'woocommerce',
			'query_var'          => false,
			'rewrite'            => false,
			'capability_type'    => 'post',
			'capabilities'       => array(
				'edit_post'          => 'manage_woocommerce',
				'read_post'          => 'manage_woocommerce',
				'delete_post'        => 'manage_woocommerce',
				'edit_posts'         => 'manage_woocommerce',
				'edit_others_posts'  => 'manage_woocommerce',
				'publish_posts'      => 'manage_woocommerce',
				'read_private_posts' => 'manage_woocommerce',
			),
			'has_archive'        => false,
			'hierarchical'       => false,
			'menu_position'      => 56,
			'supports'           => array( 'title', 'page-attributes' ),
		);

		register_post_type( 'adrightly_rule', $args );
	}

	/**
	 * Register custom columns in rule list.
	 */
	public function register_admin_columns( $columns ) {
		$new_columns = array();
		$new_columns['cb']            = $columns['cb'];
		$new_columns['title']         = __( 'Rule Title', 'adrightly-dynamic-pricing' );
		$new_columns['rule_type']     = __( 'Rule Type', 'adrightly-dynamic-pricing' );
		$new_columns['target_scope']  = __( 'Applies To', 'adrightly-dynamic-pricing' );
		$new_columns['discount_val']  = __( 'Discount', 'adrightly-dynamic-pricing' );
		$new_columns['priority']      = __( 'Priority', 'adrightly-dynamic-pricing' );
		$new_columns['date']          = $columns['date'];
		return $new_columns;
	}

	/**
	 * Render custom column content.
	 */
	public function render_admin_columns( $column, $post_id ) {
		switch ( $column ) {
			case 'rule_type':
				$type = get_post_meta( $post_id, '_adrightly_rule_type', true );
				$types = array(
					'bulk_quantity' => __( 'Bulk Quantity', 'adrightly-dynamic-pricing' ),
					'cart_subtotal' => __( 'Cart Subtotal', 'adrightly-dynamic-pricing' ),
					'role_discount' => __( 'Customer Role', 'adrightly-dynamic-pricing' ),
				);
				echo esc_html( isset( $types[ $type ] ) ? $types[ $type ] : __( 'Standard', 'adrightly-dynamic-pricing' ) );
				break;

			case 'target_scope':
				$scope = get_post_meta( $post_id, '_adrightly_apply_to', true );
				if ( 'specific_products' === $scope ) {
					$product_ids = get_post_meta( $post_id, '_adrightly_product_ids', true );
					$count = ! empty( $product_ids ) ? count( explode( ',', (string) $product_ids ) ) : 0;
					/* translators: %d: count of targeted products */
					printf( esc_html__( '%d Products', 'adrightly-dynamic-pricing' ), absint( $count ) );
				} elseif ( 'specific_categories' === $scope ) {
					$cat_ids = get_post_meta( $post_id, '_adrightly_category_ids', true );
					$count = is_array( $cat_ids ) ? count( $cat_ids ) : 0;
					/* translators: %d: count of targeted categories */
					printf( esc_html__( '%d Categories', 'adrightly-dynamic-pricing' ), absint( $count ) );
				} else {
					esc_html_e( 'All Products', 'adrightly-dynamic-pricing' );
				}
				break;

			case 'discount_val':
				$mode = get_post_meta( $post_id, '_adrightly_discount_mode', true );
				$val  = get_post_meta( $post_id, '_adrightly_discount_value', true );
				$type = get_post_meta( $post_id, '_adrightly_rule_type', true );

				if ( 'bulk_quantity' === $type ) {
					$tiers = get_post_meta( $post_id, '_adrightly_quantity_tiers', true );
					$count = is_array( $tiers ) ? count( $tiers ) : 0;
					/* translators: %d: count of quantity tiers */
					printf( esc_html__( '%d Tiers', 'adrightly-dynamic-pricing' ), absint( $count ) );
				} elseif ( 'percentage' === $mode ) {
					/* translators: %s: percentage value */
					printf( esc_html__( '%s%% Off', 'adrightly-dynamic-pricing' ), esc_html( (string) floatval( $val ) ) );
				} elseif ( 'fixed_amount' === $mode ) {
					/* translators: %s: formatted fixed currency amount */
					printf( esc_html__( '%s Off', 'adrightly-dynamic-pricing' ), wp_kses_post( wc_price( floatval( $val ) ) ) );
				} else {
					/* translators: %s: formatted fixed price */
					printf( esc_html__( 'Price: %s', 'adrightly-dynamic-pricing' ), wp_kses_post( wc_price( floatval( $val ) ) ) );
				}
				break;

			case 'priority':
				$post = get_post( $post_id );
				echo esc_html( (string) $post->menu_order );
				break;
		}
	}

	/**
	 * Register meta box for editing rule conditions and actions.
	 */
	public function add_meta_boxes() {
		add_meta_box(
			'ADadrightly_dp_rule_configuration',
			__( 'Discount Rule Configuration', 'adrightly-dynamic-pricing' ),
			array( $this, 'render_meta_box' ),
			'adrightly_rule',
			'normal',
			'high'
		);
	}

	/**
	 * Render meta box HTML.
	 */
	public function render_meta_box( $post ) {
		wp_nonce_field( 'ADadrightly_dp_save_rule_action', 'ADadrightly_dp_rule_nonce' );

		$rule_type      = get_post_meta( $post->ID, '_adrightly_rule_type', true );
		$discount_mode  = get_post_meta( $post->ID, '_adrightly_discount_mode', true );
		$discount_value = get_post_meta( $post->ID, '_adrightly_discount_value', true );
		$apply_to       = get_post_meta( $post->ID, '_adrightly_apply_to', true );
		$product_ids    = get_post_meta( $post->ID, '_adrightly_product_ids', true );
		$category_ids   = get_post_meta( $post->ID, '_adrightly_category_ids', true );
		$roles          = get_post_meta( $post->ID, '_adrightly_user_roles', true );
		$min_subtotal   = get_post_meta( $post->ID, '_adrightly_min_subtotal', true );
		$tiers          = get_post_meta( $post->ID, '_adrightly_quantity_tiers', true );

		if ( ! is_array( $category_ids ) ) {
			$category_ids = array();
		}
		if ( ! is_array( $roles ) ) {
			$roles = array();
		}
		if ( ! is_array( $tiers ) || empty( $tiers ) ) {
			$tiers = array(
				array( 'min' => 2, 'max' => 5, 'value' => 10 ),
				array( 'min' => 6, 'max' => '', 'value' => 20 ),
			);
		}

		$all_roles = wp_roles()->get_names();
		$categories = get_terms( array(
			'taxonomy'   => 'product_cat',
			'hide_empty' => false,
		) );
		?>
		<div class="adrightly-meta-wrapper">
			<table class="form-table adrightly-form-table">
				<tbody>
					<tr>
						<th scope="row"><label for="adrightly_rule_type"><?php esc_html_e( 'Rule Type', 'adrightly-dynamic-pricing' ); ?></label></th>
						<td>
							<select name="adrightly_rule_type" id="adrightly_rule_type" class="adrightly-select">
								<option value="bulk_quantity" <?php selected( $rule_type, 'bulk_quantity' ); ?>><?php esc_html_e( 'Bulk Quantity Tiers (e.g. Buy 5 get 10% off)', 'adrightly-dynamic-pricing' ); ?></option>
								<option value="cart_subtotal" <?php selected( $rule_type, 'cart_subtotal' ); ?>><?php esc_html_e( 'Cart Subtotal Threshold (e.g. Spend $100 get discount)', 'adrightly-dynamic-pricing' ); ?></option>
								<option value="role_discount" <?php selected( $rule_type, 'role_discount' ); ?>><?php esc_html_e( 'Customer Role Pricing (e.g. Wholesale or VIP)', 'adrightly-dynamic-pricing' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'Select the primary trigger condition for this discount rule.', 'adrightly-dynamic-pricing' ); ?></p>
						</td>
					</tr>

					<tr class="adrightly-row-mode">
						<th scope="row"><label for="adrightly_discount_mode"><?php esc_html_e( 'Discount Mode', 'adrightly-dynamic-pricing' ); ?></label></th>
						<td>
							<select name="adrightly_discount_mode" id="adrightly_discount_mode" class="adrightly-select">
								<option value="percentage" <?php selected( $discount_mode, 'percentage' ); ?>><?php esc_html_e( 'Percentage Off (%)', 'adrightly-dynamic-pricing' ); ?></option>
								<option value="fixed_amount" <?php selected( $discount_mode, 'fixed_amount' ); ?>><?php esc_html_e( 'Fixed Amount Off ($)', 'adrightly-dynamic-pricing' ); ?></option>
								<option value="fixed_price" <?php selected( $discount_mode, 'fixed_price' ); ?>><?php esc_html_e( 'Fixed Price Per Item ($)', 'adrightly-dynamic-pricing' ); ?></option>
							</select>
						</td>
					</tr>

					<tr class="adrightly-row-value">
						<th scope="row"><label for="adrightly_discount_value"><?php esc_html_e( 'Discount Value', 'adrightly-dynamic-pricing' ); ?></label></th>
						<td>
							<input type="number" step="0.01" min="0" name="adrightly_discount_value" id="adrightly_discount_value" value="<?php echo esc_attr( (string) $discount_value ); ?>" class="regular-text" />
							<p class="description"><?php esc_html_e( 'Enter the discount rate or fixed reduction. For bulk quantity, configure individual bracket values below.', 'adrightly-dynamic-pricing' ); ?></p>
						</td>
					</tr>

					<tr class="adrightly-row-tiers">
						<th scope="row"><?php esc_html_e( 'Quantity Brackets', 'adrightly-dynamic-pricing' ); ?></th>
						<td>
							<div id="adrightly-tiers-container">
								<table class="widefat adrightly-tier-table">
									<thead>
										<tr>
											<th><?php esc_html_e( 'Min Quantity', 'adrightly-dynamic-pricing' ); ?></th>
											<th><?php esc_html_e( 'Max Quantity (Leave empty for unbounded)', 'adrightly-dynamic-pricing' ); ?></th>
											<th><?php esc_html_e( 'Discount Rate / Amount', 'adrightly-dynamic-pricing' ); ?></th>
											<th><?php esc_html_e( 'Action', 'adrightly-dynamic-pricing' ); ?></th>
										</tr>
									</thead>
									<tbody id="adrightly-tier-rows">
										<?php foreach ( $tiers as $i => $tier ) : ?>
											<tr>
												<td><input type="number" min="1" name="adrightly_tiers[<?php echo absint( $i ); ?>][min]" value="<?php echo esc_attr( isset( $tier['min'] ) ? (string) $tier['min'] : '' ); ?>" class="small-text" required /></td>
												<td><input type="number" min="1" name="adrightly_tiers[<?php echo absint( $i ); ?>][max]" value="<?php echo esc_attr( isset( $tier['max'] ) ? (string) $tier['max'] : '' ); ?>" class="small-text" /></td>
												<td><input type="number" step="0.01" min="0" name="adrightly_tiers[<?php echo absint( $i ); ?>][value]" value="<?php echo esc_attr( isset( $tier['value'] ) ? (string) $tier['value'] : '' ); ?>" class="regular-text" required /></td>
												<td><button type="button" class="button adrightly-remove-tier"><?php esc_html_e( 'Remove', 'adrightly-dynamic-pricing' ); ?></button></td>
											</tr>
										<?php endforeach; ?>
									</tbody>
								</table>
								<p><button type="button" id="adrightly-add-tier" class="button button-secondary"><?php esc_html_e( '+ Add Quantity Tier', 'adrightly-dynamic-pricing' ); ?></button></p>
							</div>
						</td>
					</tr>

					<tr class="adrightly-row-subtotal">
						<th scope="row"><label for="adrightly_min_subtotal"><?php esc_html_e( 'Minimum Cart Subtotal', 'adrightly-dynamic-pricing' ); ?></label></th>
						<td>
							<input type="number" step="0.01" min="0" name="adrightly_min_subtotal" id="adrightly_min_subtotal" value="<?php echo esc_attr( (string) $min_subtotal ); ?>" class="regular-text" />
							<p class="description"><?php esc_html_e( 'Threshold subtotal required before this discount takes effect.', 'adrightly-dynamic-pricing' ); ?></p>
						</td>
					</tr>

					<tr>
						<th scope="row"><label for="adrightly_apply_to"><?php esc_html_e( 'Product Scope', 'adrightly-dynamic-pricing' ); ?></label></th>
						<td>
							<select name="adrightly_apply_to" id="adrightly_apply_to" class="adrightly-select">
								<option value="all_products" <?php selected( $apply_to, 'all_products' ); ?>><?php esc_html_e( 'All Products in Store', 'adrightly-dynamic-pricing' ); ?></option>
								<option value="specific_products" <?php selected( $apply_to, 'specific_products' ); ?>><?php esc_html_e( 'Specific Products (IDs)', 'adrightly-dynamic-pricing' ); ?></option>
								<option value="specific_categories" <?php selected( $apply_to, 'specific_categories' ); ?>><?php esc_html_e( 'Specific Product Categories', 'adrightly-dynamic-pricing' ); ?></option>
							</select>
						</td>
					</tr>

					<tr class="adrightly-row-products">
						<th scope="row"><label for="adrightly_product_ids"><?php esc_html_e( 'Target Product IDs', 'adrightly-dynamic-pricing' ); ?></label></th>
						<td>
							<input type="text" name="adrightly_product_ids" id="adrightly_product_ids" value="<?php echo esc_attr( (string) $product_ids ); ?>" class="regular-text" placeholder="101, 102, 105" />
							<p class="description"><?php esc_html_e( 'Enter comma-separated product or variation IDs.', 'adrightly-dynamic-pricing' ); ?></p>
						</td>
					</tr>

					<tr class="adrightly-row-categories">
						<th scope="row"><?php esc_html_e( 'Target Categories', 'adrightly-dynamic-pricing' ); ?></th>
						<td>
							<div class="adrightly-checkbox-group">
								<?php if ( ! empty( $categories ) && ! is_wp_error( $categories ) ) : ?>
									<?php foreach ( $categories as $cat ) : ?>
										<label class="adrightly-checkbox-label">
											<input type="checkbox" name="adrightly_category_ids[]" value="<?php echo absint( $cat->term_id ); ?>" <?php checked( in_array( (int) $cat->term_id, array_map( 'intval', $category_ids ), true ) ); ?> />
											<?php echo esc_html( $cat->name ); ?>
										</label><br/>
									<?php endforeach; ?>
								<?php else : ?>
									<p class="description"><?php esc_html_e( 'No product categories found.', 'adrightly-dynamic-pricing' ); ?></p>
								<?php endif; ?>
							</div>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'User Roles', 'adrightly-dynamic-pricing' ); ?></th>
						<td>
							<div class="adrightly-checkbox-group">
								<label class="adrightly-checkbox-label">
									<input type="checkbox" name="adrightly_user_roles[]" value="all" <?php checked( empty( $roles ) || in_array( 'all', $roles, true ) ); ?> />
									<strong><?php esc_html_e( 'All Users (Including Guests)', 'adrightly-dynamic-pricing' ); ?></strong>
								</label><br/>
								<?php foreach ( $all_roles as $role_key => $role_name ) : ?>
									<label class="adrightly-checkbox-label">
										<input type="checkbox" name="adrightly_user_roles[]" value="<?php echo esc_attr( $role_key ); ?>" <?php checked( in_array( $role_key, $roles, true ) ); ?> />
										<?php echo esc_html( $role_name ); ?>
									</label><br/>
								<?php endforeach; ?>
							</div>
							<p class="description"><?php esc_html_e( 'Select which customer roles qualify for this discount.', 'adrightly-dynamic-pricing' ); ?></p>
						</td>
					</tr>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Save rule meta and trigger compiled rules rebuild.
	 */
	public function save_rule_meta( $post_id, $post ) {
		if ( ! isset( $_POST['ADadrightly_dp_rule_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['ADadrightly_dp_rule_nonce'] ), 'ADadrightly_dp_save_rule_action' ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$rule_type     = isset( $_POST['adrightly_rule_type'] ) ? sanitize_text_field( wp_unslash( $_POST['adrightly_rule_type'] ) ) : 'bulk_quantity';
		$discount_mode = isset( $_POST['adrightly_discount_mode'] ) ? sanitize_text_field( wp_unslash( $_POST['adrightly_discount_mode'] ) ) : 'percentage';
		$discount_val  = isset( $_POST['adrightly_discount_value'] ) ? floatval( $_POST['adrightly_discount_value'] ) : 0.0;
		$apply_to      = isset( $_POST['adrightly_apply_to'] ) ? sanitize_text_field( wp_unslash( $_POST['adrightly_apply_to'] ) ) : 'all_products';
		$product_ids   = isset( $_POST['adrightly_product_ids'] ) ? sanitize_text_field( wp_unslash( $_POST['adrightly_product_ids'] ) ) : '';
		$min_subtotal  = isset( $_POST['adrightly_min_subtotal'] ) ? floatval( $_POST['adrightly_min_subtotal'] ) : 0.0;

		$category_ids = array();
		if ( isset( $_POST['adrightly_category_ids'] ) && is_array( $_POST['adrightly_category_ids'] ) ) {
			$category_ids = array_map( 'absint', $_POST['adrightly_category_ids'] );
		}

		$user_roles = array();
		if ( isset( $_POST['adrightly_user_roles'] ) && is_array( $_POST['adrightly_user_roles'] ) ) {
			$user_roles = array_map( 'sanitize_text_field', wp_unslash( $_POST['adrightly_user_roles'] ) );
		}

		$sanitized_tiers = array();
		if ( isset( $_POST['adrightly_tiers'] ) && is_array( $_POST['adrightly_tiers'] ) ) {
			foreach ( $_POST['adrightly_tiers'] as $tier ) {
				if ( ! is_array( $tier ) ) {
					continue;
				}
				$min   = isset( $tier['min'] ) ? absint( $tier['min'] ) : 1;
				$max   = ( isset( $tier['max'] ) && '' !== trim( (string) $tier['max'] ) ) ? absint( $tier['max'] ) : null;
				$value = isset( $tier['value'] ) ? floatval( $tier['value'] ) : 0.0;
				if ( $min > 0 && $value > 0 ) {
					$sanitized_tiers[] = array(
						'min'   => $min,
						'max'   => $max,
						'value' => $value,
					);
				}
			}
		}

		update_post_meta( $post_id, '_adrightly_rule_type', $rule_type );
		update_post_meta( $post_id, '_adrightly_discount_mode', $discount_mode );
		update_post_meta( $post_id, '_adrightly_discount_value', $discount_val );
		update_post_meta( $post_id, '_adrightly_apply_to', $apply_to );
		update_post_meta( $post_id, '_adrightly_product_ids', $product_ids );
		update_post_meta( $post_id, '_adrightly_category_ids', $category_ids );
		update_post_meta( $post_id, '_adrightly_user_roles', $user_roles );
		update_post_meta( $post_id, '_adrightly_min_subtotal', $min_subtotal );
		update_post_meta( $post_id, '_adrightly_quantity_tiers', $sanitized_tiers );

		$this->compile_active_rules();
	}

	/**
	 * Status change listener.
	 */
	public function on_rule_status_change( $post_id ) {
		if ( 'adrightly_rule' === get_post_type( $post_id ) ) {
			$this->compile_active_rules();
		}
	}

	/**
	 * Compile all published rules into a flat, high-speed array stored in wp_options.
	 *
	 * // ceiling: stores up to 200 compiled rules; upgrade to Redis/Object Cache if store exceeds 500 rules.
	 */
	public function compile_active_rules() {
		$query = new WP_Query( array(
			'post_type'      => 'adrightly_rule',
			'post_status'    => 'publish',
			'posts_per_page' => 200,
			'orderby'        => 'menu_order title',
			'order'          => 'ASC',
			'no_found_rows'  => true,
		) );

		$compiled = array();

		if ( $query->have_posts() ) {
			while ( $query->have_posts() ) {
				$query->the_post();
				$rule_id = get_the_ID();

				$raw_product_ids = get_post_meta( $rule_id, '_adrightly_product_ids', true );
				$product_ids = array();
				if ( ! empty( $raw_product_ids ) ) {
					$product_ids = array_map( 'absint', array_filter( array_map( 'trim', explode( ',', (string) $raw_product_ids ) ) ) );
				}

				$compiled[] = array(
					'id'             => $rule_id,
					'title'          => get_the_title( $rule_id ),
					'priority'       => (int) get_post_field( 'menu_order', $rule_id ),
					'rule_type'      => (string) get_post_meta( $rule_id, '_adrightly_rule_type', true ),
					'discount_mode'  => (string) get_post_meta( $rule_id, '_adrightly_discount_mode', true ),
					'discount_value' => (float) get_post_meta( $rule_id, '_adrightly_discount_value', true ),
					'apply_to'       => (string) get_post_meta( $rule_id, '_adrightly_apply_to', true ),
					'product_ids'    => $product_ids,
					'category_ids'   => (array) get_post_meta( $rule_id, '_adrightly_category_ids', true ),
					'user_roles'     => (array) get_post_meta( $rule_id, '_adrightly_user_roles', true ),
					'min_subtotal'   => (float) get_post_meta( $rule_id, '_adrightly_min_subtotal', true ),
					'tiers'          => (array) get_post_meta( $rule_id, '_adrightly_quantity_tiers', true ),
				);
			}
			wp_reset_postdata();
		}

		update_option( 'adrightly_compiled_rules', $compiled );
		self::$compiled_rules_cache = $compiled;
		return $compiled;
	}

	/**
	 * Retrieve compiled rules with zero SQL overhead during cart execution.
	 *
	 * // note: returns in-memory cache if already loaded in current request cycle.
	 */
	public static function get_compiled_rules() {
		if ( null !== self::$compiled_rules_cache ) {
			return self::$compiled_rules_cache;
		}

		$rules = get_option( 'adrightly_compiled_rules', null );
		if ( null === $rules ) {
			$instance = self::get_instance();
			$rules = $instance->compile_active_rules();
		}

		self::$compiled_rules_cache = is_array( $rules ) ? $rules : array();
		return self::$compiled_rules_cache;
	}

	/**
	 * Enqueue admin scripts and stylesheets.
	 */
	public function enqueue_admin_assets( $hook ) {
		global $post_type;
		if ( 'adrightly_rule' !== $post_type ) {
			return;
		}

		wp_enqueue_style(
			'adrightly-admin-rules',
			ADadrightly_dp_URL . 'assets/css/admin-rules.css',
			array(),
			ADadrightly_dp_VERSION
		);

		wp_enqueue_script(
			'adrightly-admin-rules',
			ADadrightly_dp_URL . 'assets/js/admin-rules.js',
			array( 'jquery' ),
			ADadrightly_dp_VERSION,
			true
		);

		wp_localize_script(
			'adrightly-admin-rules',
			'adrightlyAdminData',
			array(
				'removeText' => __( 'Remove', 'adrightly-dynamic-pricing' ),
			)
		);
	}
}
