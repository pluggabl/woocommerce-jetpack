<?php
/**
 * Booster for WooCommerce - Module - Product Addons
 *
 * @version 7.1.6
 * @since  1.0.0
 * @author  Pluggabl LLC.
 * @todo    admin order view (names)
 * @package Booster_For_WooCommerce/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WCJ_Product_Addons' ) ) :
	/**
	 * WCJ_Product_Addons.
	 */
	class WCJ_Product_Addons extends WCJ_Module {

		/**
		 * The module co
		 *
		 * @var varchar $co Module.
		 */
		public $co;

		/**
		 * The module are_addons_displayed
		 *
		 * @var varchar $are_addons_displayed Module.
		 */
		public $are_addons_displayed;


		/**
		 * Request-scope Product Addons configuration cache.
		 *
		 * Keeps repeated cart/checkout calls from rebuilding the same addon map
		 * without persisting potentially stale per-product settings across requests.
		 *
		 * @var array
		 */
		protected $product_addons_cache = array();

		/**
		 * Re-entrancy guard preventing infinite recursion when Apply Price Filter = yes.
		 *
		 * @var bool
		 */
		protected $is_calculating_addon_price = false;

		/**
		 * Server-validated extra addon price map keyed by WC_Product instance (avoids PHP 8.2+ dynamic properties).
		 *
		 * @var WeakMap|array|null
		 */
		protected $server_extra_prices = null;

		/**
		 * Constructor.
		 *
		 * @version 6.0.0
		 * @since  1.0.0
		 * @todo    (maybe) add "in progress" ajax message
		 * @todo    (maybe) for variable products - show addons only if variation is selected (e.g. move to addons from `woocommerce_before_add_to_cart_button` to variation description)
		 * @todo    (maybe) add `product_addons` to `wcj_get_module_price_hooks_priority()`
		 */
		public function __construct() {

			$this->id         = 'product_addons';
			$this->short_desc = 'Product Addons';
			wcj_init_presentation(
				function () {
					$this->short_desc = __( 'Product Addons', 'woocommerce-jetpack' );
				}
			);
			$this->desc = 'Add (paid/free/discount) addons to products (1 addon allowed in free version).';
			wcj_init_presentation(
				function () {
					$this->desc = __( 'Add (paid/free/discount) addons to products (1 addon allowed in free version).', 'woocommerce-jetpack' );
				}
			);
			$this->desc_pro = 'Add (paid/free/discount) addons to products.<br>
							You can add <code>item_product_addons</code> into columns parameter of <code>[wcj_order_items_table]</code> to show selected product addon in pdf.';
			wcj_init_presentation(
				function () {
					$this->desc_pro = __(
						'Add (paid/free/discount) addons to products.<br>
							You can add <code>item_product_addons</code> into columns parameter of <code>[wcj_order_items_table]</code> to show selected product addon in pdf.',
						'woocommerce-jetpack'
					);
				}
			);
			$this->link_slug = 'woocommerce-product-addons';

			parent::__construct();

			if ( $this->is_enabled() ) {
				if ( 'yes' === wcj_get_option( 'wcj_product_addons_per_product_enabled', 'no' ) ) {
					add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
					add_action( 'save_post_product', array( $this, 'save_meta_box' ), PHP_INT_MAX, 2 );
					add_filter( 'wcj_save_meta_box_value', array( $this, 'save_meta_box_value' ), PHP_INT_MAX, 3 );
					add_action( 'admin_notices', array( $this, 'admin_notices' ) );
					$this->co = 'wcj_product_addons_per_product_settings_enabled';
				}
				if ( wcj_is_frontend() ) {
					if ( 'yes' === wcj_get_option( 'wcj_product_addons_ajax_enabled', 'no' ) ) {
						// Scripts.
						add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
						add_action( 'wp_ajax_product_addons_price_change', array( $this, 'price_change_ajax' ) );
						add_action( 'wp_ajax_nopriv_product_addons_price_change', array( $this, 'price_change_ajax' ) );
					}
					// Single Page.
					$position = wcj_get_option( 'wcj_product_addons_position', 'woocommerce_before_add_to_cart_button' );
					$priority = wcj_get_option( 'wcj_product_addons_position_priority', 0 );
					add_action( $position, array( $this, 'add_addons_to_frontend' ), ( 0 === $priority ? PHP_INT_MAX : $priority ) );
					// Add to cart.
					add_filter( 'woocommerce_add_cart_item_data', array( $this, 'add_addons_price_to_cart_item_data' ), PHP_INT_MAX, 3 );
					add_filter( 'woocommerce_add_cart_item', array( $this, 'add_addons_price_to_cart_item' ), PHP_INT_MAX, 2 );
					add_filter( 'woocommerce_get_cart_item_from_session', array( $this, 'get_cart_item_addons_price_from_session' ), PHP_INT_MAX, 3 );
					add_filter( 'woocommerce_add_to_cart_validation', array( $this, 'validate_on_add_to_cart' ), PHP_INT_MAX, 6 );
					add_filter( 'woocommerce_order_again_cart_item_data', array( $this, 'rebuild_order_again_addons' ), 20, 3 );
					add_action( 'woocommerce_check_cart_items', array( $this, 'validate_cart_items' ), PHP_INT_MAX );
					add_action( 'woocommerce_store_api_validate_cart_item', array( $this, 'validate_store_api_cart_item' ), PHP_INT_MAX, 2 );
					// Prices.
					add_filter( WCJ_PRODUCT_GET_PRICE_FILTER, array( $this, 'change_price' ), PHP_INT_MAX, 2 );
					add_filter( 'woocommerce_product_variation_get_price', array( $this, 'change_price' ), PHP_INT_MAX, 2 );
					// Show details at cart, order details, emails.
					add_filter( 'woocommerce_cart_item_name', array( $this, 'add_info_to_cart_item_name' ), PHP_INT_MAX, 3 );
					add_filter( 'woocommerce_order_item_name', array( $this, 'add_info_to_order_item_name' ), PHP_INT_MAX, 2 );
					if ( WCJ_IS_WC_VERSION_BELOW_3 ) {
						add_action( 'woocommerce_add_order_item_meta', array( $this, 'add_info_to_order_item_meta' ), PHP_INT_MAX, 3 );
					} else {
						add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'add_info_to_order_line_item' ), PHP_INT_MAX, 4 );
					}
				}
				if ( is_admin() ) {
					if ( 'yes' === wcj_get_option( 'wcj_product_addons_hide_on_admin_order_page', 'no' ) ) {
						add_filter( 'woocommerce_hidden_order_itemmeta', array( $this, 'hide_addons_in_admin_order' ), PHP_INT_MAX );
					}
					// Format meta on admin order.
					add_filter( 'woocommerce_order_item_get_formatted_meta_data', array( $this, 'format_meta_data' ), 20, 2 );
				}
				// Addons quantity.
				$qty_triggers = wcj_get_option( 'wcj_product_addons_qty_decrease_triggers', '' );
				if ( ! empty( $qty_triggers ) ) {
					if ( in_array( 'woocommerce_new_order', $qty_triggers, true ) ) {
						$qty_triggers = array_merge(
							$qty_triggers,
							array(
								'woocommerce_api_create_order',
								'woocommerce_cli_create_order',
								'kco_before_confirm_order',
								'woocommerce_checkout_order_processed',
							)
						);
					}
					foreach ( $qty_triggers as $qty_trigger ) {
						add_action( $qty_trigger, array( $this, 'maybe_reduce_addons_qty' ) );
					}
				}

				// Export and import '_wcj_product_addons_per_product_enable_by_variation_%' meta.
				add_filter( 'woocommerce_product_export_meta_value', array( $this, 'export_enable_by_variation_meta' ), 10, 4 );
				add_filter( 'woocommerce_product_importer_parsed_data', array( $this, 'import_enable_by_variation_meta' ), 10, 2 );
			}
		}

		/**
		 * Import_enable_by_variation_meta.
		 *
		 * @version 6.0.0
		 * @since  1.0.0
		 *
		 * @param array          $data defines the data.
		 * @param string | array $raw_data defines the raw_data.
		 *
		 * @return mixed
		 */
		public function import_enable_by_variation_meta( $data, $raw_data ) {
			if (
			'no' === wcj_get_option( 'wcj_product_addons_enable_by_variation_export_import', 'no' ) ||
			! isset( $data['meta_data'] ) ||
			empty( $data['meta_data'] )
			) {
				return $data;
			}
			foreach ( $data['meta_data'] as $key => $meta_data ) {
				if ( false !== strpos( $meta_data['key'], '_wcj_product_addons_per_product_enable_by_variation_' ) ) {
					$new_value = array_filter( preg_split( "/\n|\r\n?/", $data['meta_data'][ $key ]['value'] ) );
					if ( ! empty( $new_value ) ) {
						$data['meta_data'][ $key ]['value'] = $new_value;
					}
				}
			}
			return $data;
		}

		/**
		 * Export_enable_by_variation_meta.
		 *
		 * @version 6.0.0
		 * @since  1.0.0
		 *
		 * @param string | array $value defines the value.
		 * @param string | array $meta defines the meta.
		 * @param string | array $product defines the product.
		 * @param string | array $row defines the row.
		 *
		 * @return string
		 */
		public function export_enable_by_variation_meta( $value, $meta, $product, $row ) {
			if (
			'no' === wcj_get_option( 'wcj_product_addons_enable_by_variation_export_import', 'no' ) ||
			false === strpos( $meta->get_data()['key'], '_wcj_product_addons_per_product_enable_by_variation_' )
			) {
				return $value;
			}
			$value = implode( "\n", (array) $value );
			return $value;
		}

		/**
		 * Format_meta_data.
		 *
		 * @version 6.0.0
		 * @since  1.0.0
		 *
		 * @param  array $meta_data defines the meta_data.
		 * @param array $item defines the item.
		 *
		 * @return mixed
		 */
		public function format_meta_data( $meta_data, $item ) {
			if ( ! is_a( $item, 'WC_Order_Item_Product' ) ) {
				return $meta_data;
			}
			$addons  = $this->get_product_addons( $item->get_product_id() );
			$product = $item->get_product_id();
			foreach ( $addons as $addon ) {
				$label_key_search = wp_list_filter( $meta_data, array( 'key' => '_' . $addon['label_key'] ) );
				$price_key_search = wp_list_filter( $meta_data, array( 'key' => '_' . $addon['price_key'] ) );
				if ( count( $label_key_search ) > 0 ) {
					reset( $label_key_search );
					reset( $price_key_search );
					$label_key   = key( $label_key_search );
					$price_key   = key( $price_key_search );
					$addon_price = $this->maybe_convert_currency( $meta_data[ $price_key ]->value, $product );
					$final_price = wc_price( $addon_price );
					// Change metadata values.
					$meta_data[ $label_key ]->display_key   = $meta_data[ $label_key ]->value;
					$meta_data[ $label_key ]->display_value = $final_price;
					unset( $meta_data[ $price_key ] );
				}
			}
			return $meta_data;
		}

		/**
		 * Maybe_reduce_addons_qty.
		 *
		 * @version 8.3.0
		 * @since  1.0.0
		 * @todo    (maybe) $order->add_order_note
		 * @param int $order_id defines the order_id.
		 */
		public function maybe_reduce_addons_qty( $order_id ) {
			$order = wcj_get_order( $order_id );
			if ( $order && false !== $order ) {
				$_wcj_product_addons_qty_reduced = $order->get_meta( '_wcj_product_addons_qty_reduced' );
				if ( 'yes' !== $_wcj_product_addons_qty_reduced ) {
					if ( count( $order->get_items() ) > 0 ) {
						foreach ( $order->get_items() as $item ) {
							$product = $item->get_product();
							if ( $item->is_type( 'line_item' ) && ( $product ) ) {
								$product_id              = wcj_get_product_id_or_variation_parent_id( $product );
								$product_qty             = $item->get_quantity();
								$global_addon_key        = '_wcj_product_all_products_addons_label_';
								$global_addon_key_length = strlen( $global_addon_key );
								$local_addon_key         = '_wcj_product_per_product_addons_label_';
								$local_addon_key_length  = strlen( $local_addon_key );
								foreach ( $item->get_meta_data() as $meta_data ) {
									$meta = $meta_data->get_data();
									if ( substr( $meta['key'], 0, $global_addon_key_length ) === $global_addon_key ) {
										$i       = substr( $meta['key'], $global_addon_key_length );
										$qty_key = 'wcj_product_addons_all_products_qty_' . $i;
										$old_qty = wcj_get_option( $qty_key, '' );
										if ( '' !== $old_qty ) {
											$new_qty = $old_qty - $product_qty;
											update_option( $qty_key, $new_qty );
										}
									} elseif ( substr( $meta['key'], 0, $local_addon_key_length ) === $local_addon_key ) {
										$i       = substr( $meta['key'], $local_addon_key_length );
										$qty_key = '_wcj_product_addons_per_product_qty_' . $i;
										$old_qty = get_post_meta( $product_id, $qty_key, true );
										if ( '' !== $old_qty ) {
											$new_qty = $old_qty - $product_qty;
											update_post_meta( $product_id, $qty_key, $new_qty );
										}
									}
								}
							}
						}
						$order->update_meta_data( '_wcj_product_addons_qty_reduced', 'yes' );
						$order->save();
					}
				}
			}
		}

		/**
		 * Hide_addons_in_admin_order.
		 *
		 * @version 6.0.0
		 * @since  1.0.0
		 * @todo    get real number of addons (instead of max_addons = 100)
		 * @param array $hidden_metas defines the hidden_metas.
		 */
		public function hide_addons_in_admin_order( $hidden_metas ) {
			$max_addons = 100;
			for ( $i = 1; $i <= $max_addons; $i++ ) {
				$hidden_metas[] = '_wcj_product_all_products_addons_price_' . $i;
				$hidden_metas[] = '_wcj_product_all_products_addons_label_' . $i;
				$hidden_metas[] = '_wcj_product_per_product_addons_price_' . $i;
				$hidden_metas[] = '_wcj_product_per_product_addons_label_' . $i;
			}
			return $hidden_metas;
		}

		/**
		 * Normalize a product/variation ID pair (including 3-arg AJAX calls where variation ID is passed as product_id).
		 *
		 * @since 10.2.0
		 * @param int $product_id   Product or variation ID.
		 * @param int $variation_id Optional variation ID.
		 * @return array{0:int,1:int}
		 */
		protected function normalize_product_and_variation_ids( $product_id, $variation_id = 0 ) {
			$product_id   = absint( $product_id );
			$variation_id = absint( $variation_id );
			if ( $product_id > 0 && 0 === $variation_id ) {
				$maybe_product = wc_get_product( $product_id );
				if ( $maybe_product && $maybe_product->is_type( 'variation' ) ) {
					$variation_id = $product_id;
					$product_id   = absint( $maybe_product->get_parent_id() );
				}
			}
			return array( $product_id, $variation_id );
		}

		/**
		 * Check whether an addon applies to the given product variation.
		 *
		 * @since 10.2.0
		 * @param array $addon        Addon definition.
		 * @param int   $variation_id Variation ID (0 for simple products).
		 * @return bool
		 */
		protected function is_addon_applicable_to_variation( $addon, $variation_id = 0 ) {
			$variation_id = absint( $variation_id );
			if ( empty( $addon['enable_by_variation'] ) || ! is_array( $addon['enable_by_variation'] ) ) {
				return true;
			}
			if ( 0 === $variation_id ) {
				return false;
			}
			return in_array( (string) $variation_id, array_map( 'strval', $addon['enable_by_variation'] ), true );
		}

		/**
		 * Determine how the current add-to-cart request submitted addon inputs.
		 *
		 * Uses the explicit form marker (with cached-HTML fallback) rather than nonce
		 * verification so full-page cached product pages with expired nonces continue
		 * honoring shopper choices while server-side validation enforces all rules.
		 *
		 * @since 10.2.0
		 * @param int   $product_id Parent product ID.
		 * @param array $addons     Product addons.
		 * @return string One of 'product_form', 'grouped_parent_form', or 'non_form'.
		 */
		protected function get_form_submission_mode( $product_id, $addons ) {
			$product_id = absint( $product_id );
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- Form marker detects submission context only; all values and prices are resolved strictly server-side.
			if ( isset( $_POST['wcj_product_addons_form_product_id'] ) ) {
				$marker_id = absint( wp_unslash( $_POST['wcj_product_addons_form_product_id'] ) );
				if ( $marker_id === $product_id ) {
					return 'product_form';
				}
				if ( $marker_id > 0 ) {
					$parent = wc_get_product( $marker_id );
					if ( $parent && $parent->is_type( 'grouped' ) ) {
						$children = array_map( 'absint', (array) $parent->get_children() );
						if ( in_array( $product_id, $children, true ) ) {
							return 'grouped_parent_form';
						}
					}
				}
				return 'non_form';
			}

			// Backward compatibility for cached pre-10.2.0 product HTML lacking the form marker.
			$has_posted_addon_key = isset( $_POST['wcj_product_addons-nonce'] );
			if ( ! $has_posted_addon_key ) {
				foreach ( $addons as $addon ) {
					if ( isset( $_POST[ $addon['checkbox_key'] ] ) ) {
						$has_posted_addon_key = true;
						break;
					}
				}
			}
			if ( $has_posted_addon_key ) {
				if ( isset( $_POST['add-to-cart'] ) ) {
					$posted_product_id = absint( wp_unslash( $_POST['add-to-cart'] ) );
					if ( $posted_product_id > 0 && $posted_product_id !== $product_id ) {
						$parent = wc_get_product( $posted_product_id );
						if ( $parent && $parent->is_type( 'grouped' ) && in_array( $product_id, array_map( 'absint', (array) $parent->get_children() ), true ) ) {
							return 'grouped_parent_form';
						}
						return 'non_form';
					}
				}
				return 'product_form';
			}
			// phpcs:enable

			return 'non_form';
		}

		/**
		 * Resolve a single addon input strictly against server-side settings and prices.
		 *
		 * @since 10.2.0
		 * @param array  $addon        Addon definition.
		 * @param int    $product_id   Parent product ID.
		 * @param int    $variation_id Variation ID (0 if simple).
		 * @param mixed  $raw_input    Submitted or default value.
		 * @param bool   $has_input    Whether an input/default value was provided.
		 * @return array|null Resolved selection array ('price', 'label', 'value') or null if unselected/invalid.
		 */
		protected function resolve_addon_selection( $addon, $product_id, $variation_id, $raw_input, $has_input ) {
			if ( ! $has_input ) {
				return null;
			}
			$type             = ( '' === (string) $addon['type'] ) ? 'checkbox' : (string) $addon['type'];
			$price_product_id = $variation_id > 0 ? $variation_id : $product_id;
			$price_value      = $this->replace_price_template_vars( $addon['price_value'], $price_product_id );
			$value_str        = is_scalar( $raw_input ) ? sanitize_text_field( (string) $raw_input ) : '';

			if ( 'checkbox' === $type ) {
				$normalized = strtolower( trim( $value_str ) );
				if ( '' === $normalized || '0' === $normalized || 'false' === $normalized || 'no' === $normalized ) {
					return null;
				}
				return array(
					'price' => (string) (float) $price_value,
					'label' => $addon['label_value'],
					'value' => $value_str,
				);
			}

			if ( 'text' === $type ) {
				$trimmed = trim( $value_str );
				if ( '' === $trimmed ) {
					return null;
				}
				return array(
					'price' => (string) (float) $price_value,
					'label' => $addon['label_value'] . ' (' . $trimmed . ')',
					'value' => $trimmed,
				);
			}

			if ( 'radio' === $type || 'select' === $type ) {
				if ( '' === trim( $value_str ) ) {
					return null;
				}
				$prices = $this->clean_and_explode( PHP_EOL, $price_value );
				$labels = $this->clean_and_explode( PHP_EOL, $addon['label_value'] );
				if ( count( $labels ) !== count( $prices ) ) {
					return null;
				}
				foreach ( $labels as $i => $label ) {
					if ( $this->is_addon_choice_match( $value_str, $label, $i ) ) {
						return array(
							'price' => (string) (float) $prices[ $i ],
							'label' => $labels[ $i ],
							'value' => $this->get_addon_choice_value( $labels[ $i ], $i ),
						);
					}
				}
			}

			return null;
		}

		/**
		 * Check whether existing cart item data already carries addon selections (e.g., Cart Abandonment restore or Order Again).
		 *
		 * @since 10.2.0
		 * @param array $cart_item_data Cart item data.
		 * @param array $addons         Product addons.
		 * @return bool
		 */
		protected function has_existing_cart_addon_data( $cart_item_data, $addons ) {
			if ( ! is_array( $cart_item_data ) || empty( $cart_item_data ) ) {
				return false;
			}
			if ( ! empty( $cart_item_data['wcj_pa_selected_addons'] ) && is_array( $cart_item_data['wcj_pa_selected_addons'] ) ) {
				return true;
			}
			foreach ( $addons as $addon ) {
				if ( isset( $cart_item_data[ $addon['price_key'] ] ) || isset( $cart_item_data[ $addon['label_key'] ] ) ) {
					return true;
				}
			}
			return false;
		}

		/**
		 * Resolve an addon selection from existing cart item data strictly against current server-side settings.
		 *
		 * @since 10.2.0
		 * @param array $addon        Addon definition.
		 * @param array $cart_item    Cart item array.
		 * @param int   $product_id   Parent product ID.
		 * @param int   $variation_id Variation ID.
		 * @return array|null
		 */
		protected function resolve_existing_cart_addon_selection( $addon, $cart_item, $product_id, $variation_id ) {
			if ( ! is_array( $cart_item ) ) {
				return null;
			}
			$type       = ( '' === (string) $addon['type'] ) ? 'checkbox' : (string) $addon['type'];
			$structured = ( isset( $cart_item['wcj_pa_selected_addons'][ $addon['price_key'] ] ) && is_array( $cart_item['wcj_pa_selected_addons'][ $addon['price_key'] ] ) )
				? $cart_item['wcj_pa_selected_addons'][ $addon['price_key'] ]
				: null;

			if ( null !== $structured ) {
				if ( 'checkbox' === $type ) {
					$val = isset( $structured['value'] ) && '' !== (string) $structured['value'] ? $structured['value'] : 'on';
					return $this->resolve_addon_selection( $addon, $product_id, $variation_id, $val, true );
				}
				if ( isset( $structured['value'] ) && '' !== trim( (string) $structured['value'] ) ) {
					$resolved = $this->resolve_addon_selection( $addon, $product_id, $variation_id, $structured['value'], true );
					if ( null !== $resolved ) {
						return $resolved;
					}
				}
				if ( isset( $structured['label'] ) && '' !== trim( (string) $structured['label'] ) ) {
					if ( 'text' === $type ) {
						$extracted = $this->extract_text_value_from_label( $structured['label'], $addon['label_value'] );
						return $this->resolve_addon_selection( $addon, $product_id, $variation_id, $extracted, '' !== $extracted );
					}
					return $this->resolve_addon_selection( $addon, $product_id, $variation_id, $structured['label'], true );
				}
			}

			// Legacy cart item fallback (carts created before structured wcj_pa_selected_addons).
			if ( isset( $cart_item[ $addon['price_key'] ] ) || isset( $cart_item[ $addon['label_key'] ] ) ) {
				$legacy_label = isset( $cart_item[ $addon['label_key'] ] ) ? (string) $cart_item[ $addon['label_key'] ] : '';
				if ( 'checkbox' === $type ) {
					return $this->resolve_addon_selection( $addon, $product_id, $variation_id, 'on', true );
				}
				if ( 'text' === $type ) {
					$extracted = $this->extract_text_value_from_label( $legacy_label, $addon['label_value'] );
					return $this->resolve_addon_selection( $addon, $product_id, $variation_id, $extracted, '' !== $extracted );
				}
				if ( '' !== trim( $legacy_label ) ) {
					return $this->resolve_addon_selection( $addon, $product_id, $variation_id, $legacy_label, true );
				}
			}

			return null;
		}

		/**
		 * Extract the customer text entry from a stored "Label (Value)" text addon label.
		 *
		 * @since 10.2.0
		 * @param string $stored_label Stored label.
		 * @param string $base_label   Configured addon label.
		 * @return string
		 */
		protected function extract_text_value_from_label( $stored_label, $base_label ) {
			$stored_label = trim( (string) $stored_label );
			$prefix       = (string) $base_label . ' (';
			if ( '' !== $stored_label && 0 === strpos( $stored_label, $prefix ) && ')' === substr( $stored_label, -1 ) ) {
				return trim( substr( $stored_label, strlen( $prefix ), -1 ) );
			}
			return ( $stored_label !== trim( (string) $base_label ) ) ? $stored_label : '';
		}

		/**
		 * Resolve an addon selection for an add-to-cart attempt according to submission context.
		 *
		 * @since 10.2.0
		 * @param array  $addon          Addon definition.
		 * @param int    $product_id     Parent product ID.
		 * @param int    $variation_id   Variation ID.
		 * @param string $mode           'product_form', 'grouped_parent_form', or 'non_form'.
		 * @param array  $cart_item_data Existing cart item data (if restoring/reordering).
		 * @param bool   $has_existing   Whether cart_item_data already holds addon selections.
		 * @return array|null
		 */
		protected function resolve_addon_for_request( $addon, $product_id, $variation_id, $mode, $cart_item_data = array(), $has_existing = false ) {
			if ( $has_existing ) {
				return $this->resolve_existing_cart_addon_selection( $addon, $cart_item_data, $product_id, $variation_id );
			}

			$use_post = ( 'product_form' === $mode ) || ( 'grouped_parent_form' === $mode && 0 === strpos( (string) $addon['checkbox_key'], 'wcj_product_all_products_addons_' ) );

			if ( $use_post ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Submission presence verified by form marker; values/prices validated strictly server-side.
				if ( isset( $_POST[ $addon['checkbox_key'] ] ) ) {
					// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
					$raw = wp_unslash( $_POST[ $addon['checkbox_key'] ] );
					return $this->resolve_addon_selection( $addon, $product_id, $variation_id, $raw, true );
				}
				return null;
			}

			// Non-form path (direct /?add-to-cart=, shop AJAX, Store API, FBT, grouped child per-product addons): apply server default only if valid.
			$default = isset( $addon['default'] ) ? (string) $addon['default'] : '';
			if ( '' === trim( $default ) ) {
				return null;
			}
			$type = ( '' === (string) $addon['type'] ) ? 'checkbox' : (string) $addon['type'];
			if ( 'checkbox' === $type && 'checked' !== $default ) {
				return null;
			}
			return $this->resolve_addon_selection( $addon, $product_id, $variation_id, $default, true );
		}

		/**
		 * Format a readable display name for a required addon in notices.
		 *
		 * @since 10.2.0
		 * @param array $addon Addon definition.
		 * @return string
		 */
		protected function get_addon_display_name( $addon ) {
			$title = isset( $addon['title'] ) ? trim( wp_strip_all_tags( (string) $addon['title'] ) ) : '';
			if ( '' !== $title ) {
				return $title;
			}
			$type  = ( '' === (string) $addon['type'] ) ? 'checkbox' : (string) $addon['type'];
			$label = isset( $addon['label_value'] ) ? trim( wp_strip_all_tags( (string) $addon['label_value'] ) ) : '';
			if ( ( 'radio' === $type || 'select' === $type ) && '' !== $label ) {
				$parts = $this->clean_and_explode( PHP_EOL, $label );
				$label = ! empty( $parts[0] ) ? $parts[0] : $label;
			}
			return '' !== $label ? $label : __( 'required add-on', 'woocommerce-jetpack' );
		}

		/**
		 * Build a clear, actionable missing-required-addons notice.
		 *
		 * @since 10.2.0
		 * @param int    $product_id     Parent product ID.
		 * @param array  $missing_names  List of missing addon names.
		 * @param string $context        'product_form', 'non_form', or 'cart_checkout'.
		 * @param bool   $plain_text     Whether to omit HTML links (e.g., Store API).
		 * @return string
		 */
		protected function build_missing_addons_notice( $product_id, $missing_names, $context = 'product_form', $plain_text = false ) {
			$product       = wc_get_product( $product_id );
			$product_title = $product ? wp_strip_all_tags( $product->get_name() ) : __( 'this product', 'woocommerce-jetpack' );
			$quoted_names  = array();
			foreach ( $missing_names as $name ) {
				$quoted_names[] = '"' . $name . '"';
			}
			$addon_list = implode( ', ', $quoted_names );

			if ( 'cart_checkout' === $context ) {
				$message = sprintf(
					/* translators: 1: product title, 2: missing add-on name(s) */
					__( '"%1$s" is missing a required choice: %2$s. Remove it and add it again from its product page.', 'woocommerce-jetpack' ),
					$product_title,
					$addon_list
				);
			} elseif ( 'non_form' === $context ) {
				$message = sprintf(
					/* translators: 1: product title, 2: missing add-on name(s) */
					__( '"%1$s" wasn\'t added. Choose %2$s on its product page first.', 'woocommerce-jetpack' ),
					$product_title,
					$addon_list
				);
			} else {
				$message = sprintf(
					/* translators: 1: missing add-on name(s), 2: product title */
					__( 'Please choose %1$s before adding "%2$s" to your cart.', 'woocommerce-jetpack' ),
					$addon_list,
					$product_title
				);
			}

			if ( ! $plain_text && 'product_form' !== $context && $product ) {
				$permalink = $product->get_permalink();
				if ( $permalink ) {
					$message = esc_html( $message ) . ' <a href="' . esc_url( $permalink ) . '" class="button wc-forward">' . esc_html__( 'Choose options', 'woocommerce-jetpack' ) . '</a>';
				}
			}

			return $message;
		}

		/**
		 * Validate_on_add_to_cart.
		 *
		 * @version 10.2.0
		 * @since   1.0.0
		 * @param bool  $passed         Whether add-to-cart validation passed so far.
		 * @param int   $product_id     Product or variation ID.
		 * @param int   $quantity       Quantity.
		 * @param int   $variation_id   Variation ID.
		 * @param array $variations     Variation attributes.
		 * @param array $cart_item_data Optional existing cart item data.
		 * @return bool
		 */
		public function validate_on_add_to_cart( $passed, $product_id, $quantity, $variation_id = 0, $variations = array(), $cart_item_data = array() ) {
			unset( $quantity, $variations );
			if ( ! $passed ) {
				return false;
			}
			list( $parent_id, $resolved_variation_id ) = $this->normalize_product_and_variation_ids( $product_id, $variation_id );
			if ( 0 === $parent_id ) {
				return $passed;
			}

			$addons = $this->get_product_addons( $parent_id );
			if ( empty( $addons ) ) {
				return $passed;
			}

			$mode         = $this->get_form_submission_mode( $parent_id, $addons );
			$has_existing = $this->has_existing_cart_addon_data( $cart_item_data, $addons );
			$missing      = array();

			foreach ( $addons as $addon ) {
				if ( ! $this->is_addon_applicable_to_variation( $addon, $resolved_variation_id ) ) {
					continue;
				}
				if ( 'yes' !== $addon['is_required'] ) {
					continue;
				}
				$resolved = $this->resolve_addon_for_request( $addon, $parent_id, $resolved_variation_id, $mode, $cart_item_data, $has_existing );
				if ( null === $resolved ) {
					$missing[] = $this->get_addon_display_name( $addon );
				}
			}

			if ( ! empty( $missing ) ) {
				$is_store_api = function_exists( 'wcj_is_store_api_request' ) && wcj_is_store_api_request();
				$notice_ctx   = ( 'product_form' === $mode ) ? 'product_form' : 'non_form';
				$notice_msg   = $this->build_missing_addons_notice( $parent_id, $missing, $notice_ctx, $is_store_api );
				wc_add_notice( $notice_msg, 'error' );
				return false;
			}

			return $passed;
		}

		/**
		 * Collect missing required addon names for an item already in the cart.
		 *
		 * @since 10.2.0
		 * @param array $cart_item Cart item array.
		 * @return array<int, string>
		 */
		protected function get_missing_required_addons_for_cart_item( $cart_item ) {
			if ( ! is_array( $cart_item ) || empty( $cart_item['product_id'] ) ) {
				return array();
			}
			list( $parent_id, $variation_id ) = $this->normalize_product_and_variation_ids(
				$cart_item['product_id'],
				isset( $cart_item['variation_id'] ) ? $cart_item['variation_id'] : 0
			);
			$addons = $this->get_product_addons( $parent_id );
			if ( empty( $addons ) ) {
				return array();
			}
			$missing = array();
			foreach ( $addons as $addon ) {
				if ( ! $this->is_addon_applicable_to_variation( $addon, $variation_id ) ) {
					continue;
				}
				if ( 'yes' !== $addon['is_required'] ) {
					continue;
				}
				$resolved = $this->resolve_existing_cart_addon_selection( $addon, $cart_item, $parent_id, $variation_id );
				if ( null === $resolved ) {
					$missing[] = $this->get_addon_display_name( $addon );
				}
			}
			return $missing;
		}

		/**
		 * Revalidate all cart items on Classic Cart & Checkout (woocommerce_check_cart_items).
		 *
		 * @since 10.2.0
		 * @return void
		 */
		public function validate_cart_items() {
			if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
				return;
			}
			$is_store_api = function_exists( 'wcj_is_store_api_request' ) && wcj_is_store_api_request();
			foreach ( WC()->cart->get_cart() as $cart_item ) {
				$missing = $this->get_missing_required_addons_for_cart_item( $cart_item );
				if ( ! empty( $missing ) ) {
					$parent_id = absint( $cart_item['product_id'] );
					wc_add_notice(
						$this->build_missing_addons_notice( $parent_id, $missing, 'cart_checkout', $is_store_api ),
						'error'
					);
				}
			}
		}

		/**
		 * Revalidate a cart item during WooCommerce Blocks Store API cart/checkout requests.
		 *
		 * @since 10.2.0
		 * @param WC_Product $product   Product object.
		 * @param array      $cart_item Cart item array.
		 * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException When required addons are missing.
		 * @return void
		 */
		public function validate_store_api_cart_item( $product, $cart_item ) {
			unset( $product );
			$missing = $this->get_missing_required_addons_for_cart_item( $cart_item );
			if ( empty( $missing ) ) {
				return;
			}
			$parent_id = isset( $cart_item['product_id'] ) ? absint( $cart_item['product_id'] ) : 0;
			$message   = $this->build_missing_addons_notice( $parent_id, $missing, 'cart_checkout', true );
			if ( class_exists( '\Automattic\WooCommerce\StoreApi\Exceptions\RouteException' ) ) {
				throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException(
					'wcj_product_addons_missing_required',
					$message,
					409
				);
			}
		}

		/**
		 * Rebuild server-validated addon selections when a shopper uses WooCommerce "Order again".
		 *
		 * @since 10.2.0
		 * @param array                 $cart_item_data Cart item data being built.
		 * @param WC_Order_Item_Product $item           Original order line item.
		 * @param WC_Order              $order          Original order.
		 * @return array
		 */
		public function rebuild_order_again_addons( $cart_item_data, $item, $order ) {
			unset( $order );
			if ( ! $item instanceof WC_Order_Item_Product ) {
				return $cart_item_data;
			}
			$product_id   = absint( $item->get_product_id() );
			$variation_id = absint( $item->get_variation_id() );
			$addons       = $this->get_product_addons( $product_id );
			if ( empty( $addons ) ) {
				return $cart_item_data;
			}
			foreach ( $addons as $addon ) {
				if ( ! $this->is_addon_applicable_to_variation( $addon, $variation_id ) ) {
					continue;
				}
				$stored_label = (string) $item->get_meta( '_' . $addon['label_key'], true );
				if ( '' === $stored_label ) {
					continue;
				}
				$type     = ( '' === (string) $addon['type'] ) ? 'checkbox' : (string) $addon['type'];
				$raw      = 'checkbox' === $type ? 'on' : ( 'text' === $type ? $this->extract_text_value_from_label( $stored_label, $addon['label_value'] ) : $stored_label );
				$resolved = $this->resolve_addon_selection( $addon, $product_id, $variation_id, $raw, '' !== trim( (string) $raw ) );
				if ( null !== $resolved ) {
					$this->set_cart_item_addon_selection( $cart_item_data, $addon, $resolved['price'], $resolved['label'], $resolved['value'] );
				}
			}
			return $cart_item_data;
		}

		/**
		 * Get_the_notice.
		 *
		 * @version 6.0.0
		 * @since  1.0.0
		 */
		public function get_the_notice() {
			return __( 'Booster: Free plugin\'s version is limited to only three products with per product addons enabled at a time. You will need to get <a href="https://booster.io/buy-booster/" target="_blank">Booster Plus</a> to add unlimited number of products with per product addons.', 'woocommerce-jetpack' );
		}

		/**
		 * Maybe_convert_currency.
		 *
		 * @version 7.1.6
		 * @since   1.0.0
		 * @param int          $price defines the price.
		 * @param null | array $product defines the product.
		 */
		public function maybe_convert_currency( $price, $product = null ) {
			$apply_price_filters                      = wcj_get_option( 'wcj_product_addons_apply_price_filters', 'by_module' );
			$prev_addon_flag                          = ! empty( $GLOBALS['wcj_pa_converting_addon_price'] );
			$GLOBALS['wcj_pa_converting_addon_price'] = true;
			try {
				if ( 'by_module' === $apply_price_filters ) {
					$modules_to_apply = wcj_get_option( 'wcj_product_addons_apply_price_filters_by_module', array() );
					// Multicurrency Product Base Price module.
					if ( ( empty( $modules_to_apply ) || in_array( 'multicurrency_base_price', $modules_to_apply, true ) ) && w_c_j()->all_modules['multicurrency_base_price']->is_enabled() ) {
						$price = w_c_j()->all_modules['multicurrency_base_price']->change_price( $price, $product );
					}
					// Multicurrency (Currency Switcher) module: pass null so per-product fixed prices never overwrite addon amount.
					if ( ( empty( $modules_to_apply ) || in_array( 'multicurrency', $modules_to_apply, true ) ) && w_c_j()->all_modules['multicurrency']->is_enabled() ) {
						$price = w_c_j()->all_modules['multicurrency']->change_price( $price, null, array( 'do_save' => false ) );
					}
					// Global Discount module.
					if ( ( empty( $modules_to_apply ) || in_array( 'global_discount', $modules_to_apply, true ) ) && w_c_j()->all_modules['global_discount']->is_enabled() ) {
						$price = w_c_j()->all_modules['global_discount']->add_global_discount( $price, $product, 'price' );
					}
					// Price based on User Role module (multiplier-only via wcj_pa_converting_addon_price guard).
					if ( ( empty( $modules_to_apply ) || in_array( 'price_by_user_role', $modules_to_apply, true ) ) && w_c_j()->all_modules['price_by_user_role']->is_enabled() ) {
						$price = w_c_j()->all_modules['price_by_user_role']->change_price( $price, $product );
					}
				} elseif ( 'yes' === $apply_price_filters ) {
					$price = apply_filters( WCJ_PRODUCT_GET_PRICE_FILTER, $price, $product );
				}
			} finally {
				$GLOBALS['wcj_pa_converting_addon_price'] = $prev_addon_flag;
			}
			return $price;
		}

		/**
		 * Clean_and_explode.
		 *
		 * @version 6.0.0
		 * @since  1.0.0
		 * @todo    move this to global functions (`wcj_clean_and_explode()`)
		 * @param array  $delimiter defines the delimiter.
		 * @param string $string defines the string.
		 */
		public function clean_and_explode( $delimiter, $string ) { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.stringFound -- Retain the existing public/hook signature, including argument names and arity, for compatibility.
			return array_map( 'trim', explode( $delimiter, trim( $string ) ) );
		}

		/**
		 * Price_change_ajax.
		 *
		 * Read-only server-side price preview (works on cached pages even if nonce expired).
		 *
		 * @version 10.2.0
		 * @since   1.0.0
		 * @param array | string $param defines the param.
		 */
		public function price_change_ajax( $param ) {
			unset( $param );
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Read-only storefront price preview calculated strictly server-side from product ID and configured addon prices.
			if ( ! isset( $_POST['product_id'] ) || 0 === absint( $_POST['product_id'] ) ) {
				die();
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$raw_product_id = absint( wp_unslash( $_POST['product_id'] ) );
			$the_product    = wc_get_product( $raw_product_id );
			if ( ! $the_product || 'publish' !== $the_product->get_status() ) {
				die();
			}
			list( $parent_product_id, $variation_id ) = $this->normalize_product_and_variation_ids( $raw_product_id, 0 );
			$addons                                   = $this->get_product_addons( $parent_product_id );
			$the_addons_price                         = 0.0;
			foreach ( $addons as $addon ) {
				if ( ! $this->is_addon_applicable_to_variation( $addon, $variation_id ) ) {
					continue;
				}
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				if ( isset( $_POST[ $addon['checkbox_key'] ] ) ) {
					// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
					$raw_val  = wp_unslash( $_POST[ $addon['checkbox_key'] ] );
					$resolved = $this->resolve_addon_selection( $addon, $parent_product_id, $variation_id, $raw_val, true );
					if ( null !== $resolved ) {
						$the_addons_price += (float) $resolved['price'];
					}
				}
			}
			if ( (float) 0 !== $the_addons_price ) {
				$the_price         = (float) $the_product->get_price();
				$the_display_price = wcj_get_product_display_price( $the_product, ( $the_price + $this->maybe_convert_currency( $the_addons_price, $the_product ) ) );
				echo wp_kses_post( wc_price( $the_display_price ) );
			} else {
				echo wp_kses_post( wc_price( $the_product->get_price() ) );
			}
			die();
		}

		/**
		 * Enqueue_scripts.
		 *
		 * @version 6.0.0
		 * @since  1.0.0
		 */
		public function enqueue_scripts() {
			if ( is_product() ) {
				$the_product         = wc_get_product();
				$addons              = $this->get_product_addons( wcj_get_product_id_or_variation_parent_id( $the_product ) );
				$enable_by_variation = wp_list_pluck( $addons, 'enable_by_variation' );
				if ( ! empty( $addons ) ) {
					$is_variable_with_single_price = ( $the_product->is_type( 'variable' ) && ( $the_product->get_variation_price( 'min' ) === $the_product->get_variation_price( 'max' ) ) );
					wp_enqueue_script( 'wcj-product-addons', wcj_plugin_url() . '/includes/js/wcj-product-addons.js', array(), w_c_j()->version, true );
					wp_localize_script(
						'wcj-product-addons',
						'ajax_object',
						array(
							'enable_by_variation'        => $enable_by_variation,
							'ajax_url'                   => admin_url( 'admin-ajax.php' ),
							'product_id'                 => get_the_ID(),
							'ignore_strikethrough_price' => wcj_get_option( 'wcj_product_addons_ajax_ignore_st_price', 'no' ),
							'is_variable_with_single_price' => $is_variable_with_single_price,
						)
					);
				}
			}
		}

		/**
		 * Is_global_addon_visible.
		 *
		 * @version 6.0.0
		 * @since  1.0.0
		 * @todo    add "include only products"
		 * @todo    add "include/exclude categories/tags"
		 * @param int $i defines the i.
		 * @param int $product_id defines the product_id.
		 */
		public function is_global_addon_visible( $i, $product_id ) {
			$exclude_products = wcj_get_option( 'wcj_product_addons_all_products_exclude_products_' . $i, '' );
			if ( ! empty( $exclude_products ) && in_array( (string) $product_id, $exclude_products, true ) ) {
				return false;
			}
			return true;
		}


		/**
		 * Returns a safe, stable submitted value for radio/select addon choices.
		 *
		 * @version 8.0.2
		 * @since   8.0.2
		 * @param string $label defines the label.
		 * @param int    $index defines the index.
		 * @return string
		 */
		protected function get_addon_choice_value( $label, $index ) {
			$plain_label = html_entity_decode( wp_strip_all_tags( (string) $label ), ENT_QUOTES, get_bloginfo( 'charset' ) );
			$slug        = sanitize_title( $plain_label );

			if ( '' === $slug ) {
				$slug = 'choice';
			}

			return 'wcj-pa-' . absint( $index ) . '-' . $slug;
		}

		/**
		 * Returns the legacy submitted value used before 8.0.2.
		 *
		 * Kept so add-to-cart remains tolerant of older cached forms.
		 *
		 * @version 8.0.2
		 * @since   8.0.2
		 * @param string $label defines the label.
		 * @return string
		 */
		protected function get_legacy_addon_choice_value( $label ) {
			return wp_kses_post( str_replace( ' ', '-', (string) $label ) );
		}

		/**
		 * Checks a posted radio/select value against current and legacy choice formats.
		 *
		 * @version 8.0.2
		 * @since   8.0.2
		 * @param string $posted_value defines the posted value.
		 * @param string $label defines the label.
		 * @param int    $index defines the index.
		 * @return bool
		 */
		protected function is_addon_choice_match( $posted_value, $label, $index ) {
			$charset        = get_bloginfo( 'charset' );
			$posted_value   = (string) $posted_value;
			$decoded_posted = html_entity_decode( wp_strip_all_tags( $posted_value ), ENT_QUOTES, $charset );
			$plain_label    = html_entity_decode( wp_strip_all_tags( (string) $label ), ENT_QUOTES, $charset );
			$choices        = array(
				$this->get_addon_choice_value( $label, $index ),
				$this->get_legacy_addon_choice_value( $label ),
				sanitize_title( $plain_label ),
				$plain_label,
				(string) $label,
			);

			return in_array( $posted_value, $choices, true ) || in_array( $decoded_posted, $choices, true );
		}

		/**
		 * Stores selected addon data in both legacy and structured cart-item formats.
		 *
		 * @version 8.0.2
		 * @since   8.0.2
		 * @param array  $cart_item_data defines the cart item data.
		 * @param array  $addon defines the addon configuration.
		 * @param string $price_value defines the selected addon price.
		 * @param string $label_value defines the selected addon label.
		 * @param string $submitted_value defines the submitted value.
		 */
		protected function set_cart_item_addon_selection( &$cart_item_data, $addon, $price_value, $label_value, $submitted_value = '' ) {
			$cart_item_data[ $addon['price_key'] ] = $price_value;
			$cart_item_data[ $addon['label_key'] ] = $label_value;

			if ( ! isset( $cart_item_data['wcj_pa_selected_addons'] ) || ! is_array( $cart_item_data['wcj_pa_selected_addons'] ) ) {
				$cart_item_data['wcj_pa_selected_addons'] = array();
			}

			$cart_item_data['wcj_pa_selected_addons'][ $addon['price_key'] ] = array(
				'price_key' => $addon['price_key'],
				'label_key' => $addon['label_key'],
				'price'     => $price_value,
				'label'     => wp_kses_post( $label_value ),
				'title'     => isset( $addon['title'] ) ? wp_kses_post( $addon['title'] ) : '',
				'type'      => isset( $addon['type'] ) ? sanitize_key( $addon['type'] ) : '',
				'value'     => sanitize_text_field( $submitted_value ),
			);
		}

		/**
		 * Reads the selected addon label from structured cart data with legacy fallback.
		 *
		 * @version 8.0.2
		 * @since   8.0.2
		 * @param array $item defines the cart/order item data.
		 * @param array $addon defines the addon configuration.
		 * @return string
		 */
		protected function get_cart_addon_label( $item, $addon ) {
			if (
				is_array( $item ) &&
				isset( $item['wcj_pa_selected_addons'][ $addon['price_key'] ]['label'] )
			) {
				return $item['wcj_pa_selected_addons'][ $addon['price_key'] ]['label'];
			}

			return ( is_array( $item ) && isset( $item[ $addon['label_key'] ] ) ) ? $item[ $addon['label_key'] ] : '';
		}

		/**
		 * Get_product_addons.
		 *
		 * @version 6.0.0
		 * @since  1.0.0
		 * @todo    (maybe) `checkbox_key` is mislabelled, should be `key` (or maybe `value_key`)
		 * @param int $product_id defines the product_id.
		 */
		public function get_product_addons( $product_id ) {
			$product_id = absint( $product_id );
			$cache_key  = (string) $product_id;

			if ( isset( $this->product_addons_cache[ $cache_key ] ) ) {
				return $this->product_addons_cache[ $cache_key ];
			}

			$addons = array();
			// All Products.
			$var = get_post_meta( $product_id, 'wcj_product_addons_per_product_qty_', false );
			if ( 'yes' === wcj_get_option( 'wcj_product_addons_all_products_enabled', 'no' ) ) {
				$total_number = apply_filters( 'booster_option', 1, wcj_get_option( 'wcj_product_addons_all_products_total_number', 1 ) );
				for ( $i = 1; $i <= $total_number; $i++ ) {
					if ( 'yes' === wcj_get_option( 'wcj_product_addons_all_products_enabled_' . $i, 'yes' ) ) {
						if ( ! $this->is_global_addon_visible( $i, $product_id ) ) {
							continue;
						}
						$qty = wcj_get_option( 'wcj_product_addons_all_products_qty_' . $i, '' );
						if ( '0' === ( $qty ) || $qty > $var ) {
							continue;
						}
						$addons[] = array(
							'enable_by_variation' => '',
							'checkbox_key'        => 'wcj_product_all_products_addons_' . $i,
							'price_key'           => 'wcj_product_all_products_addons_price_' . $i,
							'label_key'           => 'wcj_product_all_products_addons_label_' . $i,
							'price_value'         => wcj_get_option( 'wcj_product_addons_all_products_price_' . $i ),
							'label_value'         => do_shortcode( wcj_get_option( 'wcj_product_addons_all_products_label_' . $i ) ),
							'title'               => do_shortcode( wcj_get_option( 'wcj_product_addons_all_products_title_' . $i, '' ) ),
							'placeholder'         => do_shortcode( wcj_get_option( 'wcj_product_addons_all_products_placeholder_' . $i, '' ) ),
							'class'               => wcj_get_option( 'wcj_product_addons_all_products_class_' . $i, '' ),
							'tooltip'             => do_shortcode( wcj_get_option( 'wcj_product_addons_all_products_tooltip_' . $i, '' ) ),
							'type'                => wcj_get_option( 'wcj_product_addons_all_products_type_' . $i, 'checkbox' ),
							'default'             => wcj_get_option( 'wcj_product_addons_all_products_default_' . $i, '' ),
							'is_required'         => wcj_get_option( 'wcj_product_addons_all_products_required_' . $i, 'no' ),
							'qty'                 => $qty,
						);
					}
				}
			}
			// Per product.
			if ( 'yes' === wcj_get_option( 'wcj_product_addons_per_product_enabled', 'no' ) ) {
				if ( 'yes' === get_post_meta( $product_id, '_wcj_product_addons_per_product_settings_enabled', true ) ) {
					$total_number = get_post_meta( $product_id, '_wcj_product_addons_per_product_total_number', true );
					for ( $i = 1; $i <= $total_number; $i++ ) {
						if ( 'yes' === get_post_meta( $product_id, '_wcj_product_addons_per_product_enabled_' . $i, true ) ) {
							$qty = get_post_meta( $product_id, '_wcj_product_addons_per_product_qty_' . $i, true );
							if ( '0' === ( $qty ) || $qty > $var ) {
								continue;
							}
							$addons[] = array(
								'enable_by_variation' => get_post_meta( $product_id, '_wcj_product_addons_per_product_enable_by_variation_' . $i, true ),
								'checkbox_key'        => 'wcj_product_per_product_addons_' . $i,
								'price_key'           => 'wcj_product_per_product_addons_price_' . $i,
								'label_key'           => 'wcj_product_per_product_addons_label_' . $i,
								'price_value'         => get_post_meta( $product_id, '_wcj_product_addons_per_product_price_' . $i, true ),
								'label_value'         => do_shortcode( get_post_meta( $product_id, '_wcj_product_addons_per_product_label_' . $i, true ) ),
								'title'               => do_shortcode( get_post_meta( $product_id, '_wcj_product_addons_per_product_title_' . $i, true ) ),
								'placeholder'         => do_shortcode( get_post_meta( $product_id, '_wcj_product_addons_per_product_placeholder_' . $i, true ) ),
								'class'               => get_post_meta( $product_id, '_wcj_product_addons_per_product_class_' . $i, true ),
								'tooltip'             => do_shortcode( get_post_meta( $product_id, '_wcj_product_addons_per_product_tooltip_' . $i, true ) ),
								'type'                => get_post_meta( $product_id, '_wcj_product_addons_per_product_type_' . $i, true ),
								'default'             => get_post_meta( $product_id, '_wcj_product_addons_per_product_default_' . $i, true ),
								'is_required'         => get_post_meta( $product_id, '_wcj_product_addons_per_product_required_' . $i, true ),
								'qty'                 => $qty,
							);
						}
					}
				}
			}
			$this->product_addons_cache[ $cache_key ] = $addons;

			return $addons;
		}

		/**
		 * Replaces template vars on price, like % or any other possibility.
		 *
		 * Single-pass callback handles decimals, negative discounts, and multiple lines cleanly.
		 *
		 * @version 10.2.0
		 * @since  1.0.0
		 *
		 * @param string|int|float $price_value defines the price_value.
		 * @param int              $product_id  defines the product_id.
		 *
		 * @return string
		 */
		public function replace_price_template_vars( $price_value, $product_id ) {
			$price_value = (string) $price_value;
			if ( false === strpos( $price_value, '%' ) ) {
				return $price_value;
			}
			$raw_price     = get_post_meta( absint( $product_id ), '_price', true );
			$product_price = is_numeric( $raw_price ) ? (float) $raw_price : 0.0;

			return (string) preg_replace_callback(
				'/(-?\d+(?:\.\d+)?)%/',
				static function ( $matches ) use ( $product_price ) {
					return (string) ( $product_price * ( (float) $matches[1] / 100 ) );
				},
				$price_value
			);
		}

		/**
		 * Add product addon data to a modern WooCommerce order line item.
		 *
		 * Runs before WooCommerce saves the item, so it works for both Classic and
		 * Store API checkout without using the removed legacy_values property or
		 * triggering additional database writes.
		 *
		 * @version 8.1.0
		 * @since   8.1.0
		 * @param WC_Order_Item_Product $item          Order line item.
		 * @param string                $cart_item_key Cart item key.
		 * @param array                 $values        Cart item values.
		 * @param WC_Order              $order         Order object.
		 */
		public function add_info_to_order_line_item( $item, $cart_item_key, $values, $order ) {
			if ( ! $item instanceof WC_Order_Item_Product || empty( $values['product_id'] ) ) {
				return;
			}

			$product = isset( $values['data'] ) && $values['data'] instanceof WC_Product
				? $values['data']
				: wc_get_product( ! empty( $values['variation_id'] ) ? $values['variation_id'] : $values['product_id'] );
			if ( ! $product ) {
				return;
			}

			foreach ( $this->get_product_addons( $values['product_id'] ) as $addon ) {
				if ( ! isset( $values[ $addon['price_key'] ] ) ) {
					continue;
				}
				$item->update_meta_data( '_' . $addon['price_key'], $this->maybe_convert_currency( $values[ $addon['price_key'] ], $product ) );
				$item->update_meta_data( '_' . $addon['label_key'], $this->get_cart_addon_label( $values, $addon ) );
			}
		}

		/**
		 * Add_info_to_order_item_meta.
		 *
		 * @version 6.0.0
		 * @since   1.0.0
		 * @param int    $item_id defines the item_id.
		 * @param array  $values defines the values.
		 * @param string $cart_item_key defines the cart_item_key.
		 */
		public function add_info_to_order_item_meta( $item_id, $values, $cart_item_key ) {
			$addons  = $this->get_product_addons( $values['product_id'] );
			$product = wc_get_product( $values['product_id'] );
			foreach ( $addons as $addon ) {
				if ( isset( $values[ $addon['price_key'] ] ) ) {
					wc_add_order_item_meta( $item_id, '_' . $addon['price_key'], $this->maybe_convert_currency( $values[ $addon['price_key'] ], $product ) );
					wc_add_order_item_meta( $item_id, '_' . $addon['label_key'], $this->get_cart_addon_label( $values, $addon ) );
				}
			}
		}

		/**
		 * Adds info to order details (and emails).
		 *
		 * @version 6.0.0
		 * @since   1.0.0
		 * @param string $name defines the name.
		 * @param array  $item defines the item.
		 * @param bool   $is_cart defines the is_cart.
		 */
		public function add_info_to_order_item_name( $name, $item, $is_cart = false ) {
			if ( $is_cart ) {
				$start_format = wcj_get_option( 'wcj_product_addons_cart_format_start', '<dl class="variation">' );
				$item_format  = wcj_get_option( 'wcj_product_addons_cart_format_each_addon', '<dt>%addon_label%:</dt><dd>%addon_price%</dd>' );
				$end_format   = wcj_get_option( 'wcj_product_addons_cart_format_end', '</dl>' );
			} else {
				$start_format = wcj_get_option( 'wcj_product_addons_order_details_format_start', '' );
				$item_format  = wcj_get_option( 'wcj_product_addons_order_details_format_each_addon', '&nbsp;| %addon_label%: %addon_price%' );
				$end_format   = wcj_get_option( 'wcj_product_addons_order_details_format_end', '' );
			}
			$addons_info = '';
			$addons      = $this->get_product_addons( $item['product_id'] );
			$_product    = wc_get_product( $item['product_id'] );
			foreach ( $addons as $addon ) {
				if ( isset( $item[ $addon['price_key'] ] ) ) {
					$addon_price  = ( $is_cart ) ? $this->maybe_convert_currency( $item[ $addon['price_key'] ], $_product ) : $item[ $addon['price_key'] ];
					$addons_info .= str_replace(
						array( '%addon_label%', '%addon_price%', '%addon_title%' ),
						array( $this->get_cart_addon_label( $item, $addon ), wc_price( wcj_get_product_display_price( $_product, $addon_price ) ), $addon['title'] ),
						$item_format
					);
				}
			}
			if ( '' !== $addons_info ) {
				$name .= $start_format . $addons_info . $end_format;
			}
			return $name;
		}

		/**
		 * Adds info to cart item details.
		 *
		 * @version 6.0.0
		 * @since   1.0.0
		 * @param bool   $name defines the name.
		 * @param array  $cart_item defines the cart_item.
		 * @param string $cart_item_key defines the cart_item_key.
		 */
		public function add_info_to_cart_item_name( $name, $cart_item, $cart_item_key ) {
			return $this->add_info_to_order_item_name( $name, $cart_item, true );
		}

		/**
		 * Store a server-validated addon extra price for a WC_Product instance without dynamic properties.
		 *
		 * @since 10.2.0
		 * @param object $product     Product object.
		 * @param float  $extra_price Validated extra price in store base currency.
		 * @return void
		 */
		protected function set_product_server_extra_price( $product, $extra_price ) {
			if ( ! is_object( $product ) ) {
				return;
			}
			if ( null === $this->server_extra_prices ) {
				$this->server_extra_prices = class_exists( 'WeakMap' ) ? new WeakMap() : array();
			}
			if ( $this->server_extra_prices instanceof WeakMap ) {
				$this->server_extra_prices[ $product ] = (float) $extra_price;
			} else {
				// Keep a reference on PHP 7.4 so spl_object_id() cannot be recycled onto an unrelated product.
				$this->server_extra_prices[ spl_object_id( $product ) ] = array( $product, (float) $extra_price );
			}
		}

		/**
		 * Read a stored server-validated addon extra price for a WC_Product instance.
		 *
		 * @since 10.2.0
		 * @param object $product Product object.
		 * @return float|null
		 */
		protected function get_product_server_extra_price( $product ) {
			if ( ! is_object( $product ) || null === $this->server_extra_prices ) {
				return null;
			}
			if ( $this->server_extra_prices instanceof WeakMap ) {
				return isset( $this->server_extra_prices[ $product ] ) ? $this->server_extra_prices[ $product ] : null;
			}
			$oid = spl_object_id( $product );
			return array_key_exists( $oid, $this->server_extra_prices ) ? $this->server_extra_prices[ $oid ][1] : null;
		}

		/**
		 * Change_price.
		 *
		 * Applies server-validated addon delta after base/multicurrency/role pricing so
		 * per-product currency prices and role prices never overwrite addon charges or double-convert.
		 *
		 * @version 10.2.0
		 * @since   1.0.0
		 * @param float|string $price    defines the price.
		 * @param WC_Product   $_product defines the _product.
		 * @return float|string
		 */
		public function change_price( $price, $_product ) {
			if ( $this->is_calculating_addon_price || '' === $price || null === $price || ! is_object( $_product ) ) {
				return $price;
			}
			$this->is_calculating_addon_price = true;
			try {
				$server_extra = $this->get_product_server_extra_price( $_product );
				if ( null !== $server_extra ) {
					$extra = (float) $server_extra;
					if ( 0.0 !== $extra ) {
						$price = (float) $price + (float) $this->maybe_convert_currency( $extra, $_product );
					}
					return $price;
				}
				$addons = $this->get_product_addons( wcj_get_product_id_or_variation_parent_id( $_product ) );
				foreach ( $addons as $addon ) {
					if ( isset( $_product->{$addon['price_key']} ) ) {
						$price = (float) $price + (float) $this->maybe_convert_currency( $_product->{$addon['price_key']}, $_product );
					}
				}
			} finally {
				$this->is_calculating_addon_price = false;
			}
			return $price;
		}

		/**
		 * Recompute selected addon prices strictly server-side from settings/meta.
		 *
		 * Resets extra price on every call (zero doubling) and stores the server-derived
		 * base-currency delta on the product instance for change_price() to apply cleanly.
		 *
		 * @since 10.2.0
		 * @param array $cart_item Cart item array.
		 * @return array
		 */
		protected function recalculate_server_side_addon_prices( $cart_item ) {
			if ( ! is_array( $cart_item ) || ! isset( $cart_item['data'] ) || ! $cart_item['data'] instanceof WC_Product ) {
				return $cart_item;
			}
			$raw_product_id = isset( $cart_item['product_id'] ) ? $cart_item['product_id'] : wcj_get_product_id_or_variation_parent_id( $cart_item['data'] );
			$raw_var_id     = isset( $cart_item['variation_id'] ) ? $cart_item['variation_id'] : ( $cart_item['data']->is_type( 'variation' ) ? $cart_item['data']->get_id() : 0 );
			list( $parent_id, $variation_id ) = $this->normalize_product_and_variation_ids( $raw_product_id, $raw_var_id );

			$addons            = $this->get_product_addons( $parent_id );
			$extra_price       = 0.0;
			$has_valid_addons  = false;
			$rebuilt_selected  = array();

			foreach ( $addons as $addon ) {
				if ( ! $this->is_addon_applicable_to_variation( $addon, $variation_id ) ) {
					unset( $cart_item[ $addon['price_key'] ], $cart_item[ $addon['label_key'] ] );
					continue;
				}
				$resolved = $this->resolve_existing_cart_addon_selection( $addon, $cart_item, $parent_id, $variation_id );
				if ( null !== $resolved ) {
					$cart_item[ $addon['price_key'] ]         = $resolved['price'];
					$cart_item[ $addon['label_key'] ]         = $resolved['label'];
					$rebuilt_selected[ $addon['price_key'] ]  = array(
						'price_key' => $addon['price_key'],
						'label_key' => $addon['label_key'],
						'price'     => $resolved['price'],
						'label'     => wp_kses_post( $resolved['label'] ),
						'title'     => isset( $addon['title'] ) ? wp_kses_post( $addon['title'] ) : '',
						'type'      => isset( $addon['type'] ) ? sanitize_key( $addon['type'] ) : '',
						'value'     => sanitize_text_field( $resolved['value'] ),
					);
					$extra_price     += (float) $resolved['price'];
					$has_valid_addons = true;
				} else {
					unset( $cart_item[ $addon['price_key'] ], $cart_item[ $addon['label_key'] ] );
				}
			}

			if ( $has_valid_addons ) {
				$cart_item['wcj_pa_selected_addons'] = $rebuilt_selected;
				$cart_item['wcj_pa_extra_price']     = $extra_price;
				$raw_base                            = $cart_item['data']->get_data();
				$base_price                          = isset( $raw_base['price'] ) && is_numeric( $raw_base['price'] ) ? (float) $raw_base['price'] : 0.0;
				$cart_item['wcj_pa_total_extra_price'] = $base_price + $extra_price;
				$this->set_product_server_extra_price( $cart_item['data'], $extra_price );
			} else {
				unset( $cart_item['wcj_pa_selected_addons'], $cart_item['wcj_pa_extra_price'], $cart_item['wcj_pa_total_extra_price'] );
				$this->set_product_server_extra_price( $cart_item['data'], 0.0 );
			}

			return $cart_item;
		}

		/**
		 * Add_addons_price_to_cart_item.
		 *
		 * @version 10.2.0
		 * @since   1.0.0
		 * @param array  $cart_item_data defines the cart_item_data.
		 * @param string $cart_item_key defines the cart_item_key.
		 * @return array
		 */
		public function add_addons_price_to_cart_item( $cart_item_data, $cart_item_key ) {
			unset( $cart_item_key );
			return $this->recalculate_server_side_addon_prices( $cart_item_data );
		}

		/**
		 * Get_cart_item_addons_price_from_session.
		 *
		 * @version 10.2.0
		 * @since   1.0.0
		 * @param array          $item defines the item.
		 * @param string         $values defines the values.
		 * @param string | array $addon defines the addon.
		 * @return array
		 */
		public function get_cart_item_addons_price_from_session( $item, $values, $addon ) {
			unset( $values, $addon );
			return $this->recalculate_server_side_addon_prices( $item );
		}

		/**
		 * Add_addons_price_to_cart_item_data.
		 *
		 * @version 10.2.0
		 * @since   1.0.0
		 * @param array $cart_item_data defines the cart_item_data.
		 * @param int   $product_id defines the product_id.
		 * @param int   $variation_id defines the variation_id.
		 * @return array
		 */
		public function add_addons_price_to_cart_item_data( $cart_item_data, $product_id, $variation_id ) {
			list( $parent_id, $resolved_variation_id ) = $this->normalize_product_and_variation_ids( $product_id, $variation_id );
			if ( 0 === $parent_id ) {
				return $cart_item_data;
			}
			$addons = $this->get_product_addons( $parent_id );
			if ( empty( $addons ) ) {
				return $cart_item_data;
			}

			$mode         = $this->get_form_submission_mode( $parent_id, $addons );
			$has_existing = $this->has_existing_cart_addon_data( $cart_item_data, $addons );

			foreach ( $addons as $addon ) {
				if ( ! $this->is_addon_applicable_to_variation( $addon, $resolved_variation_id ) ) {
					continue;
				}
				$resolved = $this->resolve_addon_for_request( $addon, $parent_id, $resolved_variation_id, $mode, $cart_item_data, $has_existing );
				if ( null !== $resolved ) {
					$this->set_cart_item_addon_selection( $cart_item_data, $addon, $resolved['price'], $resolved['label'], $resolved['value'] );
				}
			}

			return $cart_item_data;
		}

		/**
		 * Add_addons_to_frontend.
		 *
		 * @version 6.0.5
		 * @since  1.0.0
		 */
		public function add_addons_to_frontend() {
			if ( isset( $this->are_addons_displayed ) && 'yes' === wcj_get_option( 'wcj_product_addons_check_for_outputted_data', 'yes' ) ) {
				return;
			}
			$wpnonce  = isset( $_POST['wcj_product_addons-nonce'] ) ? wp_verify_nonce( sanitize_key( $_POST['wcj_product_addons-nonce'] ), 'wcj_product_addons' ) : false;
			$html     = '';
			$addons   = $this->get_product_addons( get_the_ID() );
			$_product = wc_get_product( get_the_ID() );
			foreach ( $addons as $addon ) {
				if ( '' !== $addon['title'] ) {
					$html .= wcj_handle_replacements(
						array(
							'%addon_id%'    => $addon['checkbox_key'],
							'%addon_title%' => $addon['title'],
						),
						wcj_get_option( 'wcj_product_addons_template_title', '<p><label for="%addon_id%">%addon_title%</label></p>' )
					);
				}
				$is_required = ( 'yes' === $addon['is_required'] ) ? ' required' : '';
				if ( 'checkbox' === $addon['type'] || '' === $addon['type'] ) {
					$is_checked = '';
					if ( $wpnonce && isset( $_POST[ $addon['checkbox_key'] ] ) ) {
						$is_checked = ' checked';
					} elseif ( 'checked' === $addon['default'] ) {
						$is_checked = ' checked';
					}
					$maybe_tooltip = ( '' !== $addon['tooltip'] ) ?
					' <img style="display:inline;" class="wcj-question-icon" src="' . wcj_plugin_url() . '/assets/images/question-icon.png" title="' . $addon['tooltip'] . '">' :
					'';
					$html         .= wcj_handle_replacements(
						array(
							'%addon_input%'   => '<input type="checkbox" id="' . $addon['checkbox_key'] . '" class="' . $addon['class'] . '" name="' . $addon['checkbox_key'] . '"' . $is_checked . $is_required . '>',
							'%addon_id%'      => $addon['checkbox_key'],
							'%addon_label%'   => $addon['label_value'],
							'%addon_price%'   => $this->format_addon_price( $addon['price_value'], $_product ),
							'%addon_tooltip%' => $maybe_tooltip,
						),
						wcj_get_option(
							'wcj_product_addons_template_type_checkbox',
							'<p>%addon_input% <label for="%addon_id%">%addon_label% (%addon_price%)</label>%addon_tooltip%</p>'
						)
					);
				} elseif ( 'text' === $addon['type'] ) {
					$default_value = ( $wpnonce && isset( $_POST[ $addon['checkbox_key'] ] ) ? sanitize_text_field( wp_unslash( $_POST[ $addon['checkbox_key'] ] ) ) : $addon['default'] );
					$maybe_tooltip = ( '' !== $addon['tooltip'] ) ?
					' <img style="display:inline;" class="wcj-question-icon" src="' . wcj_plugin_url() . '/assets/images/question-icon.png" title="' . $addon['tooltip'] . '">' :
					'';
					$html         .= wcj_handle_replacements(
						array(
							'%addon_input%'   => '<input type="text" id="' . $addon['checkbox_key'] . '" class="' . $addon['class'] . '" name="' . $addon['checkbox_key'] . '" placeholder="' . $addon['placeholder'] . '" value="' . $default_value . '"' . $is_required . '>',
							'%addon_id%'      => $addon['checkbox_key'],
							'%addon_label%'   => $addon['label_value'],
							'%addon_price%'   => $this->format_addon_price( $addon['price_value'], $_product ),
							'%addon_tooltip%' => $maybe_tooltip,
						),
						wcj_get_option(
							'wcj_product_addons_template_type_text',
							'<p><label for="%addon_id%">%addon_label% (%addon_price%)</label> %addon_input%%addon_tooltip%</p>'
						)
					);
				} elseif ( 'radio' === $addon['type'] || 'select' === $addon['type'] ) {
					$prices = $this->clean_and_explode( PHP_EOL, $addon['price_value'] );
					$labels = $this->clean_and_explode( PHP_EOL, $addon['label_value'] );

					if ( 'radio' === $addon['type'] ) {

						$tooltips = $this->clean_and_explode( PHP_EOL, $addon['tooltip'] );
					}
					if ( count( $labels ) === count( $prices ) ) {
						if ( 'select' === $addon['type'] ) {
							$select_options = '';
						}
						foreach ( $labels as $i => $label ) {
							$choice_value        = $this->get_addon_choice_value( $label, $i );
							$choice_id           = sanitize_html_class( $choice_value );
							$is_checked          = '';
							$checked_or_selected = ( 'radio' === $addon['type'] ? ' checked' : ' selected' );
							if ( $wpnonce && isset( $_POST[ $addon['checkbox_key'] ] ) ) {
								$posted_choice = sanitize_text_field( wp_unslash( $_POST[ $addon['checkbox_key'] ] ) );
								$is_checked    = $this->is_addon_choice_match( $posted_choice, $label, $i ) ? $checked_or_selected : '';
							} elseif ( '' !== $addon['default'] ) {
								$is_checked = $this->is_addon_choice_match( $addon['default'], $label, $i ) ? $checked_or_selected : '';
							}
							if ( 'radio' === $addon['type'] ) {
								$maybe_tooltip = ( isset( $tooltips[ $i ] ) && '' !== $tooltips[ $i ] ) ?
								' <img style="display:inline;" class="wcj-question-icon" src="' . wcj_plugin_url() . '/assets/images/question-icon.png " title="' . $tooltips[ $i ] . '">' :
								'';
								$html         .= wcj_handle_replacements(
									array(
										'%addon_input%'   => '<input type="radio" id="' . esc_attr( $addon['checkbox_key'] . '-' . $choice_id ) . '" class="' . esc_attr( $addon['class'] ) . '" name="' . esc_attr( $addon['checkbox_key'] ) . '" value="' . esc_attr( $choice_value ) . '"' . $is_checked . $is_required . '>',
										'%addon_id%'      => $addon['checkbox_key'] . '-' . $choice_id,
										'%addon_label%'   => $labels[ $i ],
										'%addon_price%'   => $this->format_addon_price( $prices[ $i ], $_product ),
										'%addon_tooltip%' => $maybe_tooltip,
									),
									wcj_get_option(
										'wcj_product_addons_template_type_radio',
										'<p>%addon_input% <label for="%addon_id%">%addon_label% (%addon_price%)</label>%addon_tooltip%</p>'
									)
								);
							} else {
								$select_option   = wcj_handle_replacements(
									array(
										'%addon_label%' => $labels[ $i ],
										'%addon_price%' => $this->format_addon_price( $prices[ $i ], $_product ),
									),
									wcj_get_option( 'wcj_product_addons_template_type_select_option', '%addon_label% (%addon_price%)' )
								);
								$select_options .= '<option value="' . esc_attr( $choice_value ) . '"' . $is_checked . '>' . $select_option . '</option>';
							}
						}
						if ( 'select' === $addon['type'] ) {
							$maybe_tooltip = ( '' !== $addon['tooltip'] ) ?
							' <img style="display:inline;" class="wcj-question-icon" src="' . wcj_plugin_url() . '/assets/images/question-icon.png" title="' . $addon['tooltip'] . '">' :
							'';
							if ( '' !== $addon['placeholder'] ) {
								$select_options = '<option value="">' . $addon['placeholder'] . '</option>' . $select_options;
							}
							$html .= wcj_handle_replacements(
								array(
									'%addon_input%'   => '<select' . $is_required . ' id="' . $addon['checkbox_key'] . '" class="' . $addon['class'] . '" name="' . $addon['checkbox_key'] . '">' . $select_options . '</select>',
									'%addon_tooltip%' => $maybe_tooltip,
								),
								wcj_get_option( 'wcj_product_addons_template_type_select', '<p>%addon_input%%addon_tooltip%</p>' )
							);
						}
					}
				}
			}
			$html .= '<input type="hidden" name="wcj_product_addons_form_product_id" value="' . esc_attr( (string) get_the_ID() ) . '" />';
			$html .= '<input type="hidden" name="wcj_product_addons-nonce" value="' . esc_attr( wp_create_nonce( 'wcj_product_addons' ) ) . '" />';
			// Output.
			if ( ! empty( $html ) ) {
				$html = wcj_handle_replacements(
					array(
						'%addons_html%' => $html,
					),
					wcj_get_option( 'wcj_product_addons_template_final', '<div id="wcj_product_addons">%addons_html%</div>' )
				);
				echo wp_kses_post( $this->remove_empty_parenthesis( $html ) );
				$this->are_addons_displayed = true;
			}
		}

		/**
		 * Remove_empty_parenthesis.
		 *
		 * @version 6.0.0
		 * @since  1.0.0
		 *
		 * @param string $html defines the html.
		 *
		 * @return string
		 */
		public function remove_empty_parenthesis( $html ) {
			return preg_replace( '/\(\)/', '', $html );
		}

		/**
		 * Formats the addon price.
		 *
		 * @version 6.0.0
		 * @since  1.0.0
		 *
		 * @param int   $price defines the price.
		 * @param array $_product defines the _product.
		 *
		 * @return string
		 */
		public function format_addon_price( $price, $_product ) {
			$show_raw_price = false;
			if ( 1 === preg_match( '/-?\d+(?:\.\d+)?%/', (string) $price ) ) {
				if ( is_a( $_product, 'WC_Product_Simple' ) ) {
					$price = $this->replace_price_template_vars( $price, $_product->get_id() );
				} else {
					$show_raw_price = true;
				}
			}
			if ( $show_raw_price ) {
				if ( 'yes' === wcj_get_option( 'wcj_product_addons_template_hide_percentage_price', 'yes' ) ) {
					return '';
				} else {
					return $price;
				}
			} else {
				return wc_price( wcj_get_product_display_price( $_product, $this->maybe_convert_currency( $price, $_product ) ) );
			}
		}
	}

endif;

return new WCJ_Product_Addons();
