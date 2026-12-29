<?php
/**
 * Booster for WooCommerce - Module - Max Products per User
 *
 * @version 7.1.6
 * @since   3.5.0
 * @author  Pluggabl LLC.
 * @package Booster_For_WooCommerce/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

if ( ! class_exists( 'WCJ_Max_Products_Per_User' ) ) :
	/**
	 * WCJ_Max_products_Per_User.
	 */
	class WCJ_Max_Products_Per_User extends WCJ_Module {

		/**
		 * The module order_status
		 *
		 * @var varchar $order_status Module.
		 */
		public $order_status;

		/**
		 * Constructor.
		 *
		 * @version 5.2.0
		 * @since   3.5.0
		 * @todo    (maybe) JS
		 * @todo    (maybe) zero quantity for "Guest"
		 * @todo    (maybe) editable sales data (i.e. change "Qty Bought" for product for user)
		 * @todo    (maybe) `wcj_max_products_per_user_order_status` - add "Any" option
		 * @todo    (maybe) `wcj_max_products_per_user_order_status` - add "Manually" option
		 */
		public function __construct() {

			$this->id         = 'max_products_per_user';
			$this->short_desc = 'Maximum Products per User';
			wcj_init_presentation(
				function () {
					$this->short_desc = __( 'Maximum Products per User', 'woocommerce-jetpack' );
				}
			);
			$this->desc = 'Limit number of items your (logged) customers can buy (Free version allows to limit globally).';
			wcj_init_presentation(
				function () {
					$this->desc = __( 'Limit number of items your (logged) customers can buy (Free version allows to limit globally).', 'woocommerce-jetpack' );
				}
			);
			$this->desc_pro = 'Limit number of items your (logged) customers can buy.';
			wcj_init_presentation(
				function () {
					$this->desc_pro = __( 'Limit number of items your (logged) customers can buy.', 'woocommerce-jetpack' );
				}
			);
			$this->extra_desc = 'Please note, that there is no maximum quantity set for not-logged (i.e. guest) users. Product quantities are updated, when order status is changed to status listed in module\'s "Order Status" option.';
			wcj_init_presentation(
				function () {
					$this->extra_desc = __( 'Please note, that there is no maximum quantity set for not-logged (i.e. guest) users. Product quantities are updated, when order status is changed to status listed in module\'s "Order Status" option.', 'woocommerce-jetpack' );
				}
			);
			$this->link_slug = 'woocommerce-maximum-products-per-user';
			parent::__construct();

			if ( $this->is_enabled() ) {
				if ( 'yes' === wcj_get_option( 'wcj_max_products_per_user_global_enabled', 'no' ) || 'yes' === apply_filters( 'booster_option', 'no', wcj_get_option( 'wcj_max_products_per_user_local_enabled', 'no' ) ) ) {
					add_action( 'woocommerce_checkout_process', array( $this, 'check_cart_quantities' ), PHP_INT_MAX );
					add_action( 'woocommerce_before_cart', array( $this, 'check_cart_quantities' ), PHP_INT_MAX );
					add_action( 'woocommerce_store_api_cart_errors', array( $this, 'check_store_api_cart_errors' ), PHP_INT_MAX, 2 );
					if ( 'yes' === wcj_get_option( 'wcj_max_products_per_user_stop_from_adding_to_cart', 'no' ) ) {
						add_filter( 'woocommerce_add_to_cart_validation', array( $this, 'validate_on_add_to_cart' ), PHP_INT_MAX, 3 );
					}
					if ( 'yes' === wcj_get_option( 'wcj_max_products_per_user_stop_from_seeing_checkout', 'no' ) ) {
						add_action( 'wp', array( $this, 'stop_from_seeing_checkout' ), PHP_INT_MAX );
					}
					if ( 'yes' === apply_filters( 'booster_option', 'no', wcj_get_option( 'wcj_max_products_per_user_local_enabled', 'no' ) ) ) {
						add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
						add_action( 'save_post_product', array( $this, 'save_meta_box' ), PHP_INT_MAX, 2 );
						add_action( 'updated_post_meta', array( $this, 'maybe_queue_product_backfill_on_limit_change' ), 10, 4 );
						add_action( 'added_post_meta', array( $this, 'maybe_queue_product_backfill_on_limit_change' ), 10, 4 );
					}
				}
				$this->order_status = wcj_get_option( 'wcj_max_products_per_user_order_status', array( 'wc-completed' ) );
				if ( empty( $this->order_status ) ) {
					$this->order_status = array( 'wc-completed' );
				}
				foreach ( $this->order_status as $status ) {
					$status = substr( $status, 3 );
					add_action( 'woocommerce_order_status_' . $status, array( $this, 'save_quantities' ), PHP_INT_MAX );
				}
				add_action( 'wcj_max_products_per_user_backfill_product', array( $this, 'process_product_backfill_batch' ), 10, 2 );
				add_filter( 'woocommerce_duplicate_product_exclude_meta', array( $this, 'wcj_filter_woocommerce_duplicate_product_exclude_meta' ), 10, 1 );
				add_action( 'add_meta_boxes', array( $this, 'add_report_meta_box' ) );
				add_action( 'admin_init', array( $this, 'calculate_data' ) );
				add_action( 'admin_notices', array( $this, 'calculate_data_notice' ) );
				add_action( 'admin_notices', array( $this, 'render_backfill_status_notice' ) );
			}
		}

		/**
		 *
		 * Wcj_filter_woocommerce_duplicate_product_exclude_meta.
		 *
		 * @version 5.6.2
		 * @since  5.6.2
		 * @param int $meta_data defines the meta data of the product.
		 */
		public function wcj_filter_woocommerce_duplicate_product_exclude_meta( $meta_data ) {
			return array_merge( $meta_data, array( '_wcj_max_products_per_user_report' ) );
		}

		/**
		 * Validate_on_add_to_cart.
		 *
		 * @version 6.0.1
		 * @since   4.2.0
		 * @todo    [dev] code refactoring (this function is very similar to `$this->check_quantities()`)
		 * @todo    [dev] (maybe) recheck `wc_add_notice()` or `wc_print_notice()`
		 * @todo    [feature] add two additional (i.e. not `wcj_max_products_per_user_message`) separate messages: 1) `( 0 == $currently_in_cart )` and 2) '( 0 != $currently_in_cart )`
		 * @todo    [feature] add replaced value `%qty_already_in_cart%` (same in `$this->check_quantities()`)
		 * @todo    [feature] add replaced value `%current_add_to_cart_qty%`
		 * @todo    [feature] (maybe) add replaced value `%remaining_qty_incl_qty_already_in_cart%`
		 * @todo    [feature] (maybe) option to choose `wc_add_notice( $message, 'error' );` or `wc_add_notice( $message, 'notice' );`
		 * @param string $passed defines the passed.
		 * @param int    $product_id defines the product_id.
		 * @param int    $quantity defines the quantity.
		 */
		/**
		 * Aggregate cart item quantities by parent product ID so variations cannot bypass per-product limits.
		 *
		 * @since 10.2.0
		 * @param WC_Cart|null $cart WooCommerce cart object.
		 * @return array<int, int> Map of parent product ID => total cart quantity.
		 */
		protected function get_parent_cart_quantities( $cart = null ) {
			$totals = array();
			$cart   = ( $cart instanceof WC_Cart ) ? $cart : ( isset( WC()->cart ) ? WC()->cart : null );
			if ( ! $cart || ! method_exists( $cart, 'get_cart' ) ) {
				return $totals;
			}
			foreach ( $cart->get_cart() as $cart_item ) {
				$pid = isset( $cart_item['product_id'] ) ? absint( $cart_item['product_id'] ) : 0;
				$qty = isset( $cart_item['quantity'] ) ? (int) $cart_item['quantity'] : 0;
				if ( $pid > 0 && $qty > 0 ) {
					if ( ! isset( $totals[ $pid ] ) ) {
						$totals[ $pid ] = 0;
					}
					$totals[ $pid ] += $qty;
				}
			}
			return $totals;
		}

		/**
		 * Enforce purchase limits during WooCommerce Cart & Checkout Blocks Store API validation.
		 *
		 * @since 10.2.0
		 * @param WP_Error $cart_errors Store API cart errors object.
		 * @param WC_Cart  $cart        Current WooCommerce cart.
		 * @return void
		 */
		public function check_store_api_cart_errors( $cart_errors, $cart ) {
			if ( ! ( $cart_errors instanceof WP_Error ) ) {
				return;
			}
			$current_user_id = wcj_get_current_user_id();
			if ( 0 === $current_user_id ) {
				return;
			}
			$parent_quantities = $this->get_parent_cart_quantities( $cart );
			foreach ( $parent_quantities as $_product_id => $cart_item_quantity ) {
				$max_qty = (int) $this->get_max_qty( $_product_id );
				if ( $max_qty <= 0 ) {
					continue;
				}
				$user_already_bought = 0;
				$users_quantities    = get_post_meta( $_product_id, '_wcj_max_products_per_user_report', true );
				if ( is_array( $users_quantities ) && isset( $users_quantities[ $current_user_id ] ) ) {
					$user_already_bought = (int) $users_quantities[ $current_user_id ];
				}
				if ( ( $user_already_bought + $cart_item_quantity ) > $max_qty ) {
					$product         = wc_get_product( $_product_id );
					$product_title   = $product ? $product->get_title() : '';
					$replaced_values = array(
						'%max_qty%'            => $max_qty,
						'%product_title%'      => $product_title,
						'%qty_already_bought%' => $user_already_bought,
						'%remaining_qty%'      => max( ( $max_qty - $user_already_bought ), 0 ),
					);
					$message         = wcj_get_option(
						'wcj_max_products_per_user_message',
						__( 'You can only buy maximum %max_qty% pcs. of %product_title% (you already bought %qty_already_bought% pcs.).', 'woocommerce-jetpack' )
					);
					$message         = trim( wp_strip_all_tags( str_replace( array_keys( $replaced_values ), $replaced_values, $message ) ) );
					$cart_errors->add( 'wcj_max_products_per_user_exceeded_' . $_product_id, $message );
				}
			}
		}

		public function validate_on_add_to_cart( $passed, $product_id, $quantity ) {
			// Normalize variation ID to parent product ID so limits and purchase history match.
			$product_obj = wc_get_product( $product_id );
			if ( $product_obj && $product_obj->is_type( 'variation' ) && $product_obj->get_parent_id() > 0 ) {
				$product_id = (int) $product_obj->get_parent_id();
			}
			// Get max quantity (for current product).
			$max_qty = (int) $this->get_max_qty( $product_id );
			if ( $max_qty <= 0 ) {
				return $passed; // no max qty set for current product.
			}
			// Get quantity already bought (for current user / current product).
			$current_user_id = wcj_get_current_user_id();
			if ( 0 === ( $current_user_id ) ) {
				return $passed; // unlogged (i.e. guest) user.
			}
			$user_already_bought = 0;
			$users_quantities    = get_post_meta( $product_id, '_wcj_max_products_per_user_report', true );
			if ( ( $users_quantities ) && isset( $users_quantities[ $current_user_id ] ) ) {
				$user_already_bought = $users_quantities[ $current_user_id ];
			}
			// Get quantity in cart aggregated by parent product ID (covers all variations).
			$parent_quantities = $this->get_parent_cart_quantities();
			$currently_in_cart = isset( $parent_quantities[ $product_id ] ) ? (int) $parent_quantities[ $product_id ] : 0;
			// Validate.
			if ( ( $currently_in_cart + $user_already_bought + $quantity ) > $max_qty ) {
				$product         = wc_get_product( $product_id );
				$replaced_values = array(
					'%max_qty%'            => $max_qty,
					'%product_title%'      => $product->get_title(),
					'%qty_already_bought%' => $user_already_bought,
					'%remaining_qty%'      => max( ( (int) $max_qty - $user_already_bought ), 0 ),
				);
				$message         = wcj_get_option(
					'wcj_max_products_per_user_message',
					__( 'You can only buy maximum %max_qty% pcs. of %product_title% (you already bought %qty_already_bought% pcs.).', 'woocommerce-jetpack' )
				);
				$message         = str_replace( array_keys( $replaced_values ), $replaced_values, $message );
				wc_add_notice( $message, 'error' );
				return false;
			}
			// Passed.
			return $passed;
		}

		/**
		 * Calculate_data_notice.
		 *
		 * @version 5.6.8
		 * @since   3.5.0
		 */
		public function calculate_data_notice() {
			$wpnonce = isset( $_REQUEST['wcj-cat-nonce'] ) ? wp_verify_nonce( sanitize_key( $_REQUEST['wcj-cat-nonce'] ), 'wcj-cat-nonce' ) : false;
			if ( $wpnonce && isset( $_GET['wcj_max_products_per_user_calculate_data_finished'] ) ) {
				$class   = 'notice notice-info';
				$message = __( 'Data re-calculated.', 'woocommerce-jetpack' ) . ' ' .
				/* translators: %s: translation added */
				sprintf( __( '%s order(s) processed.', 'woocommerce-jetpack' ), sanitize_text_field( wp_unslash( $_GET['wcj_max_products_per_user_calculate_data_finished'] ) ) );
				printf( '<div class="%1$s"><p>%2$s</p></div>', esc_attr( $class ), esc_html( $message ) );
			}
		}

		/**
		 * Calculate_data.
		 *
		 * @version 10.2.0
		 * @since   3.5.0
		 * @todo    reset `wcj_max_products_per_user_report` and `wcj_max_products_per_user_saved` meta
		 */
		public function calculate_data() {
			$wpnonce = isset( $_REQUEST['wcj-cat-nonce'] ) ? wp_verify_nonce( sanitize_key( $_REQUEST['wcj-cat-nonce'] ), 'wcj-cat-nonce' ) : false;
			// phpcs:ignore WordPress.WP.Capabilities.Unknown
			if ( $wpnonce && isset( $_GET['wcj_max_products_per_user_calculate_data'] ) && current_user_can( 'manage_woocommerce' ) ) {
				$offset       = 0;
				$block_size   = 512;
				$total_orders = 0;
				while ( true ) {
					if ( true === wcj_is_hpos_enabled() ) {
						$args      = array(
							'type'    => 'shop_order',
							'status'  => $this->order_status,
							'limit'   => $block_size,
							'orderby' => 'ID',
							'order'   => 'DESC',
							'offset'  => $offset,
							'return'  => 'ids',
						);
						$order_ids = wc_get_orders( $args );
						if ( empty( $order_ids ) || ! is_array( $order_ids ) ) {
							break;
						}
						foreach ( $order_ids as $order_id ) {
							$this->save_quantities( absint( $order_id ) );
							++$total_orders;
						}
						if ( count( $order_ids ) < $block_size ) {
							break;
						}
					} else {
						$args = array(
							'post_type'      => 'shop_order',
							'post_status'    => $this->order_status,
							'posts_per_page' => $block_size,
							'orderby'        => 'ID',
							'order'          => 'DESC',
							'offset'         => $offset,
							'fields'         => 'ids',
						);
						$loop = new WP_Query( $args );
						if ( ! $loop->have_posts() ) {
							break;
						}
						foreach ( $loop->posts as $_order_id ) {
							$this->save_quantities( absint( $_order_id ) );
							++$total_orders;
						}
						if ( count( $loop->posts ) < $block_size ) {
							break;
						}
					}
					$offset += $block_size;
				}
				wp_safe_redirect(
					add_query_arg(
						'wcj_max_products_per_user_calculate_data_finished',
						$total_orders,
						remove_query_arg( 'wcj_max_products_per_user_calculate_data' )
					)
				);
				exit;
			}
		}

		/**
		 * Queue a batched background backfill whenever a positive per-product limit is added/updated
		 * while scoped tracking ("Track Only Products with Limits") is enabled.
		 *
		 * @since 10.2.0
		 * @param int    $meta_id    Meta ID.
		 * @param int    $object_id  Product ID.
		 * @param string $meta_key   Meta key.
		 * @param mixed  $meta_value New meta value.
		 * @return void
		 */
		public function maybe_queue_product_backfill_on_limit_change( $meta_id, $object_id, $meta_key, $meta_value ) {
			unset( $meta_id );
			if ( '_wcj_max_products_per_user_qty' !== $meta_key ) {
				return;
			}
			if ( 'yes' !== wcj_get_option( 'wcj_max_products_per_user_track_only_limited', 'yes' ) ) {
				return;
			}
			$product_id = absint( $object_id );
			if ( $product_id <= 0 || (int) $meta_value <= 0 || 'product' !== get_post_type( $product_id ) ) {
				return;
			}
			$status = array(
				'product_id' => $product_id,
				'title'      => get_the_title( $product_id ),
				'state'      => 'running',
				'processed'  => 0,
				'updated_at' => time(),
			);
			update_option( 'wcj_max_products_per_user_backfill_status', $status, false );
			if ( ! wp_next_scheduled( 'wcj_max_products_per_user_backfill_product', array( $product_id, 0 ) ) ) {
				wp_schedule_single_event( time() + 2, 'wcj_max_products_per_user_backfill_product', array( $product_id, 0 ) );
			}
		}

		/**
		 * Process one batched chunk of historical orders for a newly limited product.
		 *
		 * @since 10.2.0
		 * @param int $product_id Target product ID.
		 * @param int $offset     Pagination offset.
		 * @return void
		 */
		public function process_product_backfill_batch( $product_id, $offset = 0 ) {
			$product_id = absint( $product_id );
			$offset     = max( 0, absint( $offset ) );
			$batch_size = (int) apply_filters( 'wcj_max_products_per_user_backfill_batch_size', 200 );
			if ( $batch_size < 1 ) {
				$batch_size = 200;
			}
			$order_ids = array();
			if ( true === wcj_is_hpos_enabled() ) {
				$order_ids = wc_get_orders(
					array(
						'type'    => 'shop_order',
						'status'  => $this->order_status,
						'limit'   => $batch_size,
						'orderby' => 'ID',
						'order'   => 'DESC',
						'offset'  => $offset,
						'return'  => 'ids',
					)
				);
			} else {
				$loop      = new WP_Query(
					array(
						'post_type'      => 'shop_order',
						'post_status'    => $this->order_status,
						'posts_per_page' => $batch_size,
						'orderby'        => 'ID',
						'order'          => 'DESC',
						'offset'         => $offset,
						'fields'         => 'ids',
					)
				);
				$order_ids = is_array( $loop->posts ) ? $loop->posts : array();
			}

			$count = 0;
			if ( is_array( $order_ids ) ) {
				foreach ( $order_ids as $order_id ) {
					$this->save_quantities( absint( $order_id ) );
					++$count;
				}
			}

			$status = get_option( 'wcj_max_products_per_user_backfill_status', array() );
			if ( ! is_array( $status ) ) {
				$status = array();
			}
			$processed = ( isset( $status['processed'] ) ? (int) $status['processed'] : 0 ) + $count;

			if ( $count >= $batch_size ) {
				$status['product_id'] = $product_id;
				$status['title']      = get_the_title( $product_id );
				$status['state']      = 'running';
				$status['processed']  = $processed;
				$status['updated_at'] = time();
				update_option( 'wcj_max_products_per_user_backfill_status', $status, false );
				wp_schedule_single_event( time() + 5, 'wcj_max_products_per_user_backfill_product', array( $product_id, $offset + $batch_size ) );
			} else {
				$status['product_id'] = $product_id;
				$status['title']      = get_the_title( $product_id );
				$status['state']      = 'done';
				$status['processed']  = $processed;
				$status['updated_at'] = time();
				update_option( 'wcj_max_products_per_user_backfill_status', $status, false );
			}
		}

		/**
		 * Render calm admin status notice for background product limit backfill.
		 *
		 * @since 10.2.0
		 * @return void
		 */
		public function render_backfill_status_notice() {
			// phpcs:ignore WordPress.WP.Capabilities.Unknown
			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				return;
			}
			$status = get_option( 'wcj_max_products_per_user_backfill_status', array() );
			if ( ! is_array( $status ) || empty( $status['state'] ) || empty( $status['title'] ) ) {
				return;
			}
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			if ( $screen && ! in_array( $screen->id, array( 'product', 'edit-product' ), true ) && false === strpos( (string) $screen->id, 'wcj' ) ) {
				return;
			}
			if ( 'running' === $status['state'] ) {
				printf(
					'<div class="notice notice-info inline"><p>%s</p></div>',
					esc_html(
						sprintf(
							/* translators: %s: product title */
							__( 'Limit saved. Booster is counting past orders for "%s". Until this finishes, earlier purchases may not count toward the limit.', 'woocommerce-jetpack' ),
							$status['title']
						)
					)
				);
			} elseif ( 'done' === $status['state'] ) {
				printf(
					'<div class="notice notice-success inline is-dismissible"><p>%s</p></div>',
					esc_html(
						sprintf(
							/* translators: 1: product title, 2: processed order count */
							__( 'Past order counts updated for "%1$s" (%2$d order(s) checked).', 'woocommerce-jetpack' ),
							$status['title'],
							isset( $status['processed'] ) ? (int) $status['processed'] : 0
						)
					)
				);
				delete_option( 'wcj_max_products_per_user_backfill_status' );
			}
		}

		/**
		 * Add_report_meta_box.
		 *
		 * @version 3.5.0
		 * @since   3.5.0
		 */
		public function add_report_meta_box() {
			add_meta_box(
				'wc-jetpack-' . $this->id . '-report',
				__( 'Booster', 'woocommerce-jetpack' ) . ': ' . __( 'Maximum Products per User: Sales Data', 'woocommerce-jetpack' ),
				array( $this, 'create_report_meta_box' ),
				'product',
				'normal',
				'high'
			);
		}

		/**
		 * Create_report_meta_box.
		 *
		 * @version 3.5.0
		 * @since   3.5.0
		 */
		public function create_report_meta_box() {
			$users_quantities = get_post_meta( get_the_ID(), '_wcj_max_products_per_user_report', true );
			if ( $users_quantities ) {
				$table_data   = array();
				$table_data[] = array( __( 'User ID', 'woocommerce-jetpack' ), __( 'User Name', 'woocommerce-jetpack' ), __( 'Qty Bought', 'woocommerce-jetpack' ) );
				foreach ( $users_quantities as $user_id => $qty_bought ) {
					if ( 0 === $user_id ) {
						$user = __( 'Guest', 'woocommerce-jetpack' );
					} else {
						$user = get_user_by( 'id', $user_id );
						$user = ( isset( $user->data->user_nicename ) ? $user->data->user_nicename : '-' );
					}
					$table_data[] = array( $user_id, $user, $qty_bought );
				}
				echo wp_kses_post(
					wcj_get_table_html(
						$table_data,
						array(
							'table_class'        => 'widefat striped',
							'table_heading_type' => 'horizontal',
						)
					)
				);
			} else {
				echo '<em>' . wp_kses_post( 'No data yet.', 'woocommerce-jetpack' ) . '</em>';
			}
		}

		/**
		 * Save_quantities.
		 *
		 * Track 1 conservative optimization (zero DB schema migration):
		 * - Skips unlimited products and guest orders when track_only_limited is enabled (filterable).
		 * - Aggregates duplicate line items per parent product ID before writing postmeta once.
		 * - Performs zero DB writes on untracked/guest orders.
		 * - Persists both _wcj_max_products_per_user_saved='yes' and _wcj_max_products_per_user_saved_products
		 *   on tracked orders so downgrading to 10.1.0/9.0.0 produces 0 double-counts while allowing
		 *   newly limited products in mixed orders to be backfilled safely.
		 * - Suppresses redundant HPOS full order save around save_meta_data().
		 *
		 * @version 10.2.0
		 * @since   3.5.0
		 * @param int $order_id defines the order_id.
		 */
		public function save_quantities( $order_id ) {
			$order = wcj_get_order( $order_id );
			if ( ! $order || false === $order ) {
				return;
			}

			$track_only_limited = ( 'yes' === wcj_get_option( 'wcj_max_products_per_user_track_only_limited', 'yes' ) );
			$user_id            = (int) ( WCJ_IS_WC_VERSION_BELOW_3 ? $order->customer_user : $order->get_customer_id() );
			$track_guests       = (bool) apply_filters( 'wcj_max_products_per_user_track_guests', ! $track_only_limited, $order );
			if ( 0 === $user_id && ! $track_guests ) {
				return;
			}

			$is_hpos        = ( true === wcj_is_hpos_enabled() );
			$saved_flag     = $is_hpos
				? $order->get_meta( '_wcj_max_products_per_user_saved' )
				: get_post_meta( $order_id, '_wcj_max_products_per_user_saved', true );
			$saved_products = $is_hpos
				? $order->get_meta( '_wcj_max_products_per_user_saved_products' )
				: get_post_meta( $order_id, '_wcj_max_products_per_user_saved_products', true );

			if ( 'yes' === $saved_flag && ! is_array( $saved_products ) ) {
				return;
			}
			$saved_products = is_array( $saved_products ) ? $saved_products : array();

			$items = $order->get_items();
			if ( empty( $items ) ) {
				return;
			}

			$qty_by_product = array();
			foreach ( $items as $item ) {
				if ( ! $item->is_type( 'line_item' ) ) {
					continue;
				}
				$product = $item->get_product();
				if ( ! $product ) {
					continue;
				}
				$product_id = absint( wcj_get_product_id_or_variation_parent_id( $product ) );
				if ( $product_id <= 0 || isset( $saved_products[ $product_id ] ) ) {
					continue;
				}
				$has_limit    = ( (int) $this->get_max_qty( $product_id ) > 0 );
				$should_track = (bool) apply_filters(
					'wcj_max_products_per_user_should_track_product',
					( ! $track_only_limited || $has_limit ),
					$product_id,
					$order,
					$user_id
				);
				if ( ! $should_track ) {
					continue;
				}
				$qty_by_product[ $product_id ] = ( isset( $qty_by_product[ $product_id ] ) ? $qty_by_product[ $product_id ] : 0 ) + (int) $item->get_quantity();
			}

			if ( empty( $qty_by_product ) ) {
				return;
			}

			foreach ( $qty_by_product as $product_id => $qty_delta ) {
				$users_quantities = get_post_meta( $product_id, '_wcj_max_products_per_user_report', true );
				if ( ! is_array( $users_quantities ) ) {
					$users_quantities = array();
				}
				$existing                     = isset( $users_quantities[ $user_id ] ) ? (int) $users_quantities[ $user_id ] : 0;
				$users_quantities[ $user_id ] = $existing + $qty_delta;
				update_post_meta( $product_id, '_wcj_max_products_per_user_report', $users_quantities );
				$saved_products[ $product_id ] = 1;
			}

			if ( $is_hpos ) {
				$order->update_meta_data( '_wcj_max_products_per_user_saved', 'yes' );
				if ( $track_only_limited ) {
					$order->update_meta_data( '_wcj_max_products_per_user_saved_products', $saved_products );
				} else {
					$order->delete_meta_data( '_wcj_max_products_per_user_saved_products' );
				}
				add_filter( 'woocommerce_orders_table_datastore_should_save_after_meta_change', '__return_false', 9999 );
				try {
					$order->save_meta_data();
				} finally {
					remove_filter( 'woocommerce_orders_table_datastore_should_save_after_meta_change', '__return_false', 9999 );
				}
			} else {
				update_post_meta( $order_id, '_wcj_max_products_per_user_saved', 'yes' );
				if ( $track_only_limited ) {
					update_post_meta( $order_id, '_wcj_max_products_per_user_saved_products', $saved_products );
				} else {
					delete_post_meta( $order_id, '_wcj_max_products_per_user_saved_products' );
				}
			}
		}

		/**
		 * Get_max_qty.
		 *
		 * @version 7.0.0
		 * @since   3.5.0
		 * @todo    (maybe) local - add "enabled/disabled" option
		 * @todo    (maybe) global - apply only to selected products (i.e. include/exclude products, cats, tags)
		 * @todo    (maybe) per user and/or per user role (both global and local)
		 * @param int $product_id defines the product_id.
		 */
		public function get_max_qty( $product_id ) {
			$qty = get_post_meta( $product_id, '_wcj_max_products_per_user_qty', true );
			if ( 'yes' === apply_filters( 'booster_option', 'no', wcj_get_option( 'wcj_max_products_per_user_local_enabled', 'no' ) ) && 0 !== ( $qty ) && '0' !== ( $qty ) && '' !== ( $qty ) ) {
				return $qty;
			} elseif ( 'yes' === wcj_get_option( 'wcj_max_products_per_user_global_enabled', 'no' ) ) {
				return wcj_get_option( 'wcj_max_products_per_user_global_max_qty', 1 );
			} else {
				return 0;
			}
		}

		/**
		 * Stop_from_seeing_checkout.
		 *
		 * @version 3.5.0
		 * @since   3.5.0
		 */
		public function stop_from_seeing_checkout() {
			if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
				return;
			}
			if ( ! $this->check_quantities( false ) ) {
				wp_safe_redirect( wc_get_cart_url() );
				exit;
			}
		}

		/**
		 * Check_cart_quantities.
		 *
		 * @version 3.5.0
		 * @since   3.5.0
		 */
		public function check_cart_quantities() {
			$this->check_quantities();
		}

		/**
		 * Check_quantities.
		 *
		 * @version 6.0.1
		 * @since   3.5.0
		 * @todo    [dev] recheck `$cart_item_quantity` (maybe should be calculated same as `$currently_in_cart` in `$this->validate_on_add_to_cart()`)
		 * @param bool $add_notices defines the add_notices.
		 */
		public function check_quantities( $add_notices = true ) {
			$result = true;
			if ( ! isset( WC()->cart ) ) {
				return $result;
			}
			$current_user_id = wcj_get_current_user_id();
			if ( 0 === ( $current_user_id ) ) {
				return $result;
			}
			$cart_item_quantities = $this->get_parent_cart_quantities();
			if ( empty( $cart_item_quantities ) || ! is_array( $cart_item_quantities ) ) {
				return $result;
			}
			$is_cart = ( function_exists( 'is_cart' ) && is_cart() );
			foreach ( $cart_item_quantities as $_product_id => $cart_item_quantity ) {
				$max_qty = (int) $this->get_max_qty( $_product_id );
				if ( $max_qty <= 0 ) {
					continue;
				}
				$user_already_bought = 0;
				$users_quantities    = get_post_meta( $_product_id, '_wcj_max_products_per_user_report', true );
				if ( ( $users_quantities ) && isset( $users_quantities[ $current_user_id ] ) ) {
					$user_already_bought = $users_quantities[ $current_user_id ];
				}
				if ( ( $user_already_bought + $cart_item_quantity ) > $max_qty ) {
					if ( $add_notices ) {
						$result          = false;
						$product         = wc_get_product( $_product_id );
						$replaced_values = array(
							'%max_qty%'            => $max_qty,
							'%product_title%'      => $product->get_title(),
							'%qty_already_bought%' => $user_already_bought,
							'%remaining_qty%'      => max( ( (int) $max_qty - $user_already_bought ), 0 ),
						);
						$message         = wcj_get_option(
							'wcj_max_products_per_user_message',
							__( 'You can only buy maximum %max_qty% pcs. of %product_title% (you already bought %qty_already_bought% pcs.).', 'woocommerce-jetpack' )
						);
						$message         = str_replace( array_keys( $replaced_values ), $replaced_values, $message );
						if ( $is_cart ) {
							wc_print_notice( $message, 'notice' );
						} else {
							wc_add_notice( $message, 'error' );
						}
					} else {
						return false;
					}
				}
			}
			return $result;
		}
	}

endif;

return new WCJ_Max_Products_Per_User();
