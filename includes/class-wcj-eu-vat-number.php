<?php
/**
 * Booster for WooCommerce - Module - EU VAT Number
 *
 * @version 7.3.0
 * @since   2.3.9
 * @author  Pluggabl LLC.
 * @package Booster_For_WooCommerce/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WCJ_EU_VAT_Number' ) ) :
	/**
	 * WCJ_EU_VAT_Number.
	 */
	class WCJ_EU_VAT_Number extends WCJ_Module {

		/**
		 * The module eu_countries_vat_rates_tool
		 *
		 * @var varchar $eu_countries_vat_rates_tool Module.
		 */
		public $eu_countries_vat_rates_tool;
		/**
		 * Constructor.
		 *
		 * @version 7.3.0
		 * @todo    [feature] add option to add "Verify" button to frontend
		 */
		public function __construct() {

			$this->id         = 'eu_vat_number';
			$this->short_desc = 'EU VAT Number';
			wcj_init_presentation(
				function () {
					$this->short_desc = __( 'EU VAT Number', 'woocommerce-jetpack' );
				}
			);
			$this->desc = 'Collect and validate EU VAT numbers on the checkout. Automatically disable VAT for valid numbers. Add all EU countries VAT standard rates to WooCommerce. Show VAT field for EU countries only (Elite). Check for IP Location Country  (Elite)';
			wcj_init_presentation(
				function () {
					$this->desc = __( 'Collect and validate EU VAT numbers on the checkout. Automatically disable VAT for valid numbers. Add all EU countries VAT standard rates to WooCommerce. Show VAT field for EU countries only (Elite). Check for IP Location Country  (Elite)', 'woocommerce-jetpack' );
				}
			);
			$this->desc_pro = 'Collect and validate EU VAT numbers on the checkout. Automatically disable VAT for valid numbers. Add all EU countries VAT standard rates to WooCommerce.';
			wcj_init_presentation(
				function () {
					$this->desc_pro = __( 'Collect and validate EU VAT numbers on the checkout. Automatically disable VAT for valid numbers. Add all EU countries VAT standard rates to WooCommerce.', 'woocommerce-jetpack' );
				}
			);
			$this->link_slug = 'woocommerce-eu-vat-number';
			parent::__construct();

			$this->add_tools(
				array(
					'eu_countries_vat_rates' => array(
						'title' => 'EU Countries VAT Rates',
						'desc'  => 'Add all EU countries VAT standard rates to WooCommerce.',
					),
				)
			);
			wcj_init_presentation(
				function () {
					$this->tools_array = array(
						'eu_countries_vat_rates' => array(
							'title' => __( 'EU Countries VAT Rates', 'woocommerce-jetpack' ),
							'desc'  => __( 'Add all EU countries VAT standard rates to WooCommerce.', 'woocommerce-jetpack' ),
						),
					);
				}
			);

			if ( $this->is_enabled() ) {
				add_action( 'init', array( $this, 'start_session' ) );
				add_filter( 'woocommerce_checkout_fields', array( $this, 'add_eu_vat_number_checkout_field_to_frontend' ), PHP_INT_MAX );
				add_filter( 'woocommerce_admin_billing_fields', array( $this, 'add_billing_eu_vat_number_field_to_admin_order_display' ), PHP_INT_MAX );
				add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
				add_action( 'wp_ajax_wcj_validate_eu_vat_number', array( $this, 'wcj_validate_eu_vat_number' ) );
				add_action( 'wp_ajax_nopriv_wcj_validate_eu_vat_number', array( $this, 'wcj_validate_eu_vat_number' ) );
				add_filter( 'wp', array( $this, 'maybe_exclude_vat' ), PHP_INT_MAX );
				add_action( 'woocommerce_before_calculate_totals', array( $this, 'maybe_exclude_vat' ), 1 );
				add_filter( 'woocommerce_cart_tax_totals', array( $this, 'maybe_remove_tax_totals' ), 1 );
				add_filter( 'woocommerce_calculated_total', array( $this, 'maybe_recalculate_tax_totals' ), 1, 2 );
				add_action( 'woocommerce_after_checkout_validation', array( $this, 'checkout_validate_vat' ), PHP_INT_MAX );
				add_action( 'woocommerce_checkout_order_created', array( $this, 'maybe_note_unverified_vat_on_order' ), 10, 1 );
				add_filter( 'woocommerce_customer_meta_fields', array( $this, 'add_eu_vat_number_customer_meta_field' ) );
				add_filter( 'default_checkout_billing_eu_vat_number', array( $this, 'add_default_checkout_billing_eu_vat_number' ), PHP_INT_MAX, 2 );

				// Checkout Block integration.
				require_once __DIR__ . '/blocks/class-wcj-eu-vat-number-blocks.php';
				new WCJ_EU_VAT_Number_Blocks( $this );

				if ( 'after_order_table' === wcj_get_option( 'wcj_eu_vat_number_display_position', 'after_order_table' ) ) {
					add_action( 'woocommerce_order_details_after_order_table', array( $this, 'add_eu_vat_number_to_order_display' ), PHP_INT_MAX );
					add_action( 'woocommerce_email_after_order_table', array( $this, 'add_eu_vat_number_to_order_display' ), PHP_INT_MAX );
				} else {
					add_filter( 'woocommerce_order_formatted_billing_address', array( $this, 'add_eu_vat_number_to_order_billing_address' ), PHP_INT_MAX, 2 );
					add_filter( 'woocommerce_my_account_my_address_formatted_address', array( $this, 'add_eu_vat_number_to_my_account_billing_address' ), PHP_INT_MAX, 3 );
					add_filter( 'woocommerce_localisation_address_formats', array( $this, 'add_eu_vat_number_to_address_formats' ) );
					add_filter( 'woocommerce_formatted_address_replacements', array( $this, 'replace_eu_vat_number_in_address_formats' ), PHP_INT_MAX, 2 );
				}

				$this->eu_countries_vat_rates_tool = include_once 'tools/class-wcj-eu-countries-vat-rates-tool.php';

				// EU VAT number summary on order edit page.
				if ( 'yes' === wcj_get_option( 'wcj_eu_vat_number_add_order_edit_metabox', 'no' ) ) {
					add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
					// "Validate VAT and remove taxes" button.
					add_action( 'admin_init', array( $this, 'admin_validate_vat_and_maybe_remove_taxes' ), PHP_INT_MAX );
				}

				// Admin order edit - "Load billing address" button.
				add_filter( 'woocommerce_ajax_get_customer_details', array( $this, 'add_billing_eu_vat_number_to_ajax_get_customer_details' ), PHP_INT_MAX, 3 );
			}
		}

		/**
		 * Maybe_recalculate_tax_totals.
		 *
		 * @version 4.6.0
		 * @since   4.6.0
		 *
		 * @see https://gist.github.com/TimBHowe/fe9418b9224d8b8cb339
		 * @param int   $total defines the total.
		 * @param array $cart defines the cart.
		 *
		 * @return mixed
		 */
		public function maybe_recalculate_tax_totals( $total, $cart ) {
			if ( 'yes' === wcj_get_option( 'wcj_eu_vat_number_disable_for_valid_on_cart', 'no' ) && $this->need_to_exclude_vat() ) {
				return $total - $cart->get_taxes_total();
			}
			return $total;
		}

		/**
		 * Maybe_remove_tax_totals.
		 *
		 * @version 4.6.0
		 * @since   4.6.0
		 *
		 * @see https://gist.github.com/TimBHowe/fe9418b9224d8b8cb339
		 * @param int | array $tax_totals defines the tax_totals.
		 * @return array
		 */
		public function maybe_remove_tax_totals( $tax_totals ) {
			if ( 'yes' === wcj_get_option( 'wcj_eu_vat_number_disable_for_valid_on_cart', 'no' ) && $this->need_to_exclude_vat() ) {
				$tax_totals = array();
			}
			return $tax_totals;
		}

		/**
		 * Admin_validate_vat_and_maybe_remove_taxes.
		 *
		 * @version 7.1.4
		 * @since   3.3.0
		 */
		public function admin_validate_vat_and_maybe_remove_taxes() {
			$wpnonce = isset( $_REQUEST['validate_vat_and_maybe_remove_taxes-nonce'] ) ? wp_verify_nonce( sanitize_key( $_REQUEST['validate_vat_and_maybe_remove_taxes-nonce'] ), 'validate_vat_and_maybe_remove_taxes' ) : false;
			if ( $wpnonce && isset( $_GET['validate_vat_and_maybe_remove_taxes'] ) ) {
				$order_id = sanitize_text_field( wp_unslash( $_GET['validate_vat_and_maybe_remove_taxes'] ) );
				$order    = wcj_get_order( $order_id );
				if ( $order ) {
					if ( true === wcj_is_hpos_enabled() && $order && false !== $order ) {
						$vat_id = $order->get_meta( '_billing_eu_vat_number' );
					} else {
						$vat_id = get_post_meta( $order_id, '_billing_eu_vat_number', true );
					}
					if ( '' !== $vat_id && strlen( $vat_id ) > 2 ) {
						if ( wcj_validate_vat( substr( $vat_id, 0, 2 ), substr( $vat_id, 2 ) ) ) {
							foreach ( $order->get_items( array( 'line_item', 'fee' ) ) as $item_id => $item ) {
								$item->set_taxes( false );
							}
							foreach ( $order->get_shipping_methods() as $item_id => $item ) {
								$item->set_taxes( false );
							}
							$order->update_taxes();
							$order->calculate_totals( false );
						}
					}
				}
				wp_safe_redirect( esc_url_raw( remove_query_arg( array( 'validate_vat_and_maybe_remove_taxes', 'validate_vat_and_maybe_remove_taxes-nonce' ) ) ) );
				exit;
			}
		}

		/**
		 * Add_billing_eu_vat_number_to_ajax_get_customer_details.
		 *
		 * @version 3.3.0
		 * @since   3.3.0
		 * @param array          $data defines the data.
		 * @param string | array $customer defines the customer.
		 * @param int            $user_id defines the user_id.
		 */
		public function add_billing_eu_vat_number_to_ajax_get_customer_details( $data, $customer, $user_id ) {
			$data['billing']['eu_vat_number'] = get_user_meta( $user_id, 'billing_eu_vat_number', true );
			return $data;
		}

		/**
		 * Add_meta_box.
		 *
		 * @version 7.1.4
		 * @since   2.6.0
		 */
		public function add_meta_box() {
			if ( true === wcj_is_hpos_enabled() ) {
				$screen   = ( isset( $this->meta_box_screen ) ) ? $this->meta_box_screen : 'woocommerce_page_wc-orders';
				$context  = ( isset( $this->meta_box_context ) ) ? $this->meta_box_context : 'side';
				$priority = ( isset( $this->meta_box_priority ) ) ? $this->meta_box_priority : 'low';
				add_meta_box(
					'wc-jetpack-' . $this->id,
					__( 'Booster', 'woocommerce-jetpack' ) . ': ' . $this->short_desc,
					array( $this, 'create_meta_box' ),
					$screen,
					$context,
					$priority
				);
			} else {
				$screen   = ( isset( $this->meta_box_screen ) ) ? $this->meta_box_screen : 'shop_order';
				$context  = ( isset( $this->meta_box_context ) ) ? $this->meta_box_context : 'side';
				$priority = ( isset( $this->meta_box_priority ) ) ? $this->meta_box_priority : 'low';
				add_meta_box(
					'wc-jetpack-' . $this->id,
					__( 'Booster', 'woocommerce-jetpack' ) . ': ' . $this->short_desc,
					array( $this, 'create_meta_box' ),
					$screen,
					$context,
					$priority
				);
			}
		}

		/**
		 * Create_meta_box.
		 *
		 * @version 7.2.4
		 * @since   2.6.0
		 */
		public function create_meta_box() {
			if ( true === wcj_is_hpos_enabled() ) {
				$order_id = isset( $_REQUEST['id'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['id'] ) ) : ''; //phpcs:ignore WordPress.Security.NonceVerification
			} else {
				$order_id = get_the_ID();
			}
			$_order = wcj_get_order( $order_id );
			if ( isset( $_order ) && false !== $_order ) {
				$_customer_ip_address = ( WCJ_IS_WC_VERSION_BELOW_3 ? $_order->customer_ip_address : $_order->get_customer_ip_address() );
			} else {
				$_customer_ip_address = '';
			}

			// Country by IP.
			if ( class_exists( 'WC_Geolocation' ) ) {
				// Get the country by IP.
				$location = WC_Geolocation::geolocate_ip( $_customer_ip_address );
				// Base fallback.
				if ( empty( $location['country'] ) ) {
					$location = wc_format_country_state_string( apply_filters( 'woocommerce_customer_default_location', wcj_get_option( 'woocommerce_default_country' ) ) );
				}
				$customer_country = ( isset( $location['country'] ) ) ? $location['country'] : '';
			} else {
				$customer_country = '';
			}

			// Customer EU VAT number.
			if ( isset( $_order ) && false !== $_order ) {
				if ( true === wcj_is_hpos_enabled() ) {
					$customer_eu_vat_number = $_order->get_meta( '_billing_eu_vat_number' );
				} else {
					$customer_eu_vat_number = get_post_meta( $order_id, '_billing_eu_vat_number', true );
				}
			}
			if ( ! isset( $customer_eu_vat_number ) || ( isset( $customer_eu_vat_number ) && '' === $customer_eu_vat_number ) ) {
				$customer_eu_vat_number = '-';
			}

			// Taxes.
			$taxes = '';
			if ( isset( $_order ) && false !== $_order ) {
				$taxes_array = $_order->get_tax_totals();
			} else {
				$taxes_array = array();
			}
			if ( empty( $taxes_array ) ) {
				$taxes = '-';
			} else {
				foreach ( $taxes_array as $tax ) {
					$taxes .= $tax->label . ': ' . $tax->formatted_amount . '<br>';
				}
			}

			// Results table.
			$table_data = array(
				array(
					__( 'Customer IP', 'woocommerce-jetpack' ),
					$_customer_ip_address,
				),
				array(
					__( 'Country by IP', 'woocommerce-jetpack' ),
					wcj_get_country_flag_by_code( $customer_country ) . ' ' . wcj_get_country_name_by_code( $customer_country ) . ' [' . $customer_country . ']',
				),
				array(
					__( 'Customer EU VAT Number', 'woocommerce-jetpack' ),
					$customer_eu_vat_number,
				),
				array(
					__( 'Taxes', 'woocommerce-jetpack' ),
					$taxes,
				),
			);
			echo wp_kses_post(
				wcj_get_table_html(
					$table_data,
					array(
						'table_class'        => 'widefat striped',
						'table_heading_type' => 'vertical',
					)
				)
			);
			echo '<p><a href="' . esc_url(
				add_query_arg(
					array(
						'validate_vat_and_maybe_remove_taxes' => $order_id,
						'validate_vat_and_maybe_remove_taxes-nonce' => wp_create_nonce( 'validate_vat_and_maybe_remove_taxes' ),
					)
				)
			) . '">' .
			wp_kses_post( 'Validate VAT and remove taxes', 'woocommerce-jetpack' ) . '</a></p>';
		}

		/**
		 * Replace_eu_vat_number_in_address_formats.
		 *
		 * @version 2.5.2
		 * @since   2.5.2
		 * @param string         $replacements defines the replacements.
		 * @param string | array $args defines the args.
		 */
		public function replace_eu_vat_number_in_address_formats( $replacements, $args ) {
			$field_name                              = 'billing_' . $this->id;
			$replacements[ '{' . $field_name . '}' ] = ( isset( $args[ $field_name ] ) ) ? $args[ $field_name ] : '';
			return $replacements;
		}

		/**
		 * Add_eu_vat_number_to_address_formats.
		 *
		 * @version 2.5.2
		 * @since   2.5.2
		 * @param array $address_formats defines the address_formats.
		 */
		public function add_eu_vat_number_to_address_formats( $address_formats ) {
			$field_name               = 'billing_' . $this->id;
			$modified_address_formats = array();
			foreach ( $address_formats as $country => $address_format ) {
				$modified_address_formats[ $country ] = $address_format . "\n{" . $field_name . '}';
			}
			return $modified_address_formats;
		}

		/**
		 * Add_eu_vat_number_to_my_account_billing_address.
		 *
		 * @version 2.5.2
		 * @since   2.5.2
		 * @param array  $fields defines the fields.
		 * @param int    $customer_id defines the customer_id.
		 * @param string $name defines the name.
		 */
		public function add_eu_vat_number_to_my_account_billing_address( $fields, $customer_id, $name ) {
			if ( 'billing' === $name ) {
				$field_name            = 'billing_' . $this->id;
				$fields[ $field_name ] = get_user_meta( $customer_id, $field_name, true );
			}
			return $fields;
		}

		/**
		 * Add_eu_vat_number_to_order_billing_address.
		 *
		 * @version 7.1.4
		 * @since   2.5.2
		 * @param array          $fields defines the fields.
		 * @param string | array $_order defines the _order.
		 */
		public function add_eu_vat_number_to_order_billing_address( $fields, $_order ) {
			$field_name = 'billing_' . $this->id;
			if ( true === wcj_is_hpos_enabled() ) {
				$fields[ $field_name ] = $_order->get_meta( '_' . $field_name );
			} else {
				$fields[ $field_name ] = get_post_meta( wcj_get_order_id( $_order ), '_' . $field_name, true );
			}
			return $fields;
		}

		/**
		 * Add_eu_vat_number_to_order_display.
		 *
		 * @version 7.1.4
		 * @since   2.4.7
		 * @param array | string | int $order defines the order.
		 */
		public function add_eu_vat_number_to_order_display( $order ) {
			$order_id    = wcj_get_order_id( $order );
			$html        = '';
			$option_name = '_billing_' . $this->id;
			if ( true === wcj_is_hpos_enabled() ) {
				$the_eu_vat_number = $order->get_meta( $option_name );
			} else {
				$the_eu_vat_number = get_post_meta( $order_id, $option_name, true );
			}
			if ( '' !== $the_eu_vat_number ) {
				$the_label = wcj_get_option( 'wcj_eu_vat_number_field_label', __( 'EU VAT Number', 'woocommerce-jetpack' ) );
				$html     .= '<p><strong>' . $the_label . '</strong>: ' . $the_eu_vat_number . '</p>';
			}
			echo wp_kses_post( $html );
		}

		/**
		 * Create_eu_countries_vat_rates_tool.
		 *
		 * @version 2.3.10
		 * @since   2.3.10
		 */
		public function create_eu_countries_vat_rates_tool() {
			return $this->eu_countries_vat_rates_tool->create_eu_countries_vat_rates_tool( $this->get_tool_header_html( 'eu_countries_vat_rates' ) );
		}

		/**
		 * Add_default_checkout_billing_eu_vat_number.
		 *
		 * @version 4.3.0
		 * @param string | int $default_value defines the default_value.
		 * @param string | int $field_key defines the field_key.
		 */
		public function add_default_checkout_billing_eu_vat_number( $default_value, $field_key ) {
			$current_user           = wp_get_current_user();
			$meta                   = get_user_meta( $current_user->ID, 'billing_eu_vat_number', true );
			$eu_vat_number_to_check = wcj_session_get( 'wcj_eu_vat_number_to_check' );
			if ( '' !== ( $eu_vat_number_to_check ) ) {
				return $eu_vat_number_to_check;
			} elseif ( is_user_logged_in() ) {
				if ( $meta ) {
					return $meta;
				}
			}
			return $default_value;
		}

		/**
		 * Add_eu_vat_number_customer_meta_field.
		 *
		 * @param array $fields defines the fields.
		 */
		public function add_eu_vat_number_customer_meta_field( $fields ) {
			$fields['billing']['fields']['billing_eu_vat_number'] = array(
				'label'       => wcj_get_option( 'wcj_eu_vat_number_field_label' ),
				'description' => '',
			);
			return $fields;
		}

		/**
		 * Start_session.
		 *
		 * Lazy checkout session sync: never starts a session on anonymous browse pages.
		 *
		 * @version 10.2.0
		 */
		public function start_session() {
			if ( is_admin() ) {
				return;
			}
			$args = array();
			if ( isset( $_REQUEST['post_data'] ) && is_string( $_REQUEST['post_data'] ) ) {
				wcj_session_maybe_start();
				parse_str( sanitize_text_field( wp_unslash( $_REQUEST['post_data'] ) ), $args );
				$wpnonce = isset( $args['woocommerce-process-checkout-nonce'] ) ? wp_verify_nonce( sanitize_key( $args['woocommerce-process-checkout-nonce'] ), 'woocommerce-process_checkout' ) : false;
				if ( 'yes' !== wcj_get_option( 'wcj_eu_vat_number_apply_country_code', 'no' ) ) {
					if ( $wpnonce && isset( $args['billing_eu_vat_number'] ) && wcj_session_get( 'wcj_eu_vat_number_to_check' ) !== $args['billing_eu_vat_number'] ) {
						wcj_session_set( 'wcj_is_eu_vat_number_valid', null );
						wcj_session_set( 'wcj_eu_vat_number_to_check', null );
						wcj_session_set( 'wcj_eu_vat_unverified', 'no' );
					}
				}
			}
		}

		/**
		 * Restrictive_loading_valid.
		 *
		 * @version 10.2.0
		 * @since   4.9.0
		 *
		 * @return bool
		 */
		public function restrictive_loading_valid() {
			$restrictive_loading_conditions = wcj_get_option( 'wcj_eu_vat_number_restrictive_loading', array() );
			if ( empty( $restrictive_loading_conditions ) || ! is_array( $restrictive_loading_conditions ) ) {
				$default_load = ( function_exists( 'is_checkout' ) && is_checkout() )
					|| ( 'yes' === wcj_get_option( 'wcj_eu_vat_number_disable_for_valid_on_cart', 'no' ) && function_exists( 'is_cart' ) && is_cart() );
				return (bool) apply_filters( 'wcj_eu_vat_number_enqueue_assets', $default_load );
			}
			foreach ( $restrictive_loading_conditions as $condition ) {
				if ( is_string( $condition ) && function_exists( $condition ) && $condition() ) {
					return true;
				}
			}
			return false;
		}

		/**
		 * Enqueue_scripts.
		 *
		 * @version 10.2.0
		 */
		public function enqueue_scripts() {
			if (
			( 'no' === wcj_get_option( 'wcj_eu_vat_number_validate', 'yes' ) && 'no' === wcj_get_option( 'wcj_eu_vat_number_field_required', 'yes' ) ) ||
			! $this->restrictive_loading_valid()
			) {
				return;
			}
			$show_eu_only = apply_filters( 'booster_option', 'no', wcj_get_option( 'wcj_eu_vat_number_show_vat_field_for_eu_only', 'no' ) );
			wp_enqueue_script( 'wcj-eu-vat-number', wcj_plugin_url() . '/includes/js/wcj-eu-vat-number.js', array( 'jquery' ), w_c_j()->version, true );
			wp_localize_script(
				'wcj-eu-vat-number',
				'ajax_object',
				array(
					'ajax_url'                          => admin_url( 'admin-ajax.php' ),
					'eu_countries'                      => wcj_get_european_union_countries(),
					'show_vat_field_for_eu_only'        => $show_eu_only,
					'is_vat_field_required_for_eu_only' => wcj_get_option( 'wcj_eu_vat_number_field_required', 'no' ),
					'add_progress_text'                 => wcj_get_option( 'wcj_eu_vat_number_add_progress_text', 'no' ),
					'progress_text_validating'          => do_shortcode( wcj_get_option( 'wcj_eu_vat_number_progress_text_validating', __( 'Validating VAT. Please wait...', 'woocommerce-jetpack' ) ) ),
					'progress_text_valid'               => do_shortcode( wcj_get_option( 'wcj_eu_vat_number_progress_text_valid', __( 'VAT is valid.', 'woocommerce-jetpack' ) ) ),
					'progress_text_not_valid'           => do_shortcode( wcj_get_option( 'wcj_eu_vat_number_progress_text_not_valid', __( 'VAT is not valid.', 'woocommerce-jetpack' ) ) ),
					'progress_text_validation_failed'   => do_shortcode( wcj_get_option( 'wcj_eu_vat_number_progress_text_validation_failed', __( "We couldn't verify this VAT number right now. You can order with VAT included, or try again in a few minutes.", 'woocommerce-jetpack' ) ) ),
					'_wpnonce'                          => wp_create_nonce( 'wcj_eu_vat_number_to_check' ),
				)
			);
		}

		/**
		 * Normalize configured skip countries list safely (avoiding Norway 'no' trap).
		 *
		 * @version 10.2.0
		 * @since   10.2.0
		 * @return array<int, string>
		 */
		public function get_skip_countries() {
			$skip_country = wcj_get_option( 'wcj_eu_vat_number_advanced_skip_countries', '' );
			if ( ! is_string( $skip_country ) || '' === trim( $skip_country ) ) {
				return array();
			}
			return array_values( array_filter( array_map( 'strtoupper', array_map( 'trim', explode( ',', $skip_country ) ) ) ) );
		}

		/**
		 * Wcj_validate_eu_vat_number.
		 *
		 * @version 10.2.0
		 * @param array $param defines the param.
		 */
		public function wcj_validate_eu_vat_number( $param ) {
			$param                            = wp_parse_args(
				$param,
				array(
					'wcj_eu_vat_number_to_check' => '',
					'echo'                       => true,
				)
			);
			$wpnonce                          = isset( $_REQUEST['_wpnonce'] ) && is_scalar( $_REQUEST['_wpnonce'] ) ? wp_verify_nonce( sanitize_key( wp_unslash( $_REQUEST['_wpnonce'] ) ), 'wcj_eu_vat_number_to_check' ) : false;
			$eu_vat_number                    = isset( $param['wcj_eu_vat_number_to_check'] ) && is_scalar( $param['wcj_eu_vat_number_to_check'] ) && '' !== (string) $param['wcj_eu_vat_number_to_check'] ? sanitize_text_field( wp_unslash( (string) $param['wcj_eu_vat_number_to_check'] ) ) : '';
			$wcj_eu_country_to_check          = isset( $param['wcj_eu_country_to_check'] ) && is_scalar( $param['wcj_eu_country_to_check'] ) && '' !== (string) $param['wcj_eu_country_to_check'] ? strtoupper( sanitize_text_field( wp_unslash( (string) $param['wcj_eu_country_to_check'] ) ) ) : '';
			$wcj_eu_shipping_country_to_check = isset( $param['wcj_eu_shipping_country_to_check'] ) && is_scalar( $param['wcj_eu_shipping_country_to_check'] ) && '' !== (string) $param['wcj_eu_shipping_country_to_check'] ? strtoupper( sanitize_text_field( wp_unslash( (string) $param['wcj_eu_shipping_country_to_check'] ) ) ) : '';

			if ( $param['echo'] && ! $wpnonce ) {
				wp_send_json( array( 'result' => '3' ), 403 );
			}

			$eu_vat_number       = $wpnonce && empty( $eu_vat_number ) && isset( $_POST['wcj_eu_vat_number_to_check'] ) && is_scalar( $_POST['wcj_eu_vat_number_to_check'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['wcj_eu_vat_number_to_check'] ) ) : $eu_vat_number;
			$eu_country          = $wpnonce && empty( $wcj_eu_country_to_check ) && isset( $_POST['wcj_eu_country_to_check'] ) && is_scalar( $_POST['wcj_eu_country_to_check'] ) ? strtoupper( sanitize_text_field( wp_unslash( (string) $_POST['wcj_eu_country_to_check'] ) ) ) : $wcj_eu_country_to_check;
			$eu_shipping_country = $wpnonce && empty( $wcj_eu_shipping_country_to_check ) && isset( $_POST['wcj_eu_shipping_country_to_check'] ) && is_scalar( $_POST['wcj_eu_shipping_country_to_check'] ) ? strtoupper( sanitize_text_field( wp_unslash( (string) $_POST['wcj_eu_shipping_country_to_check'] ) ) ) : $wcj_eu_shipping_country_to_check;

			$eu_vat_number          = strtoupper( preg_replace( '/\s+/', '', trim( $eu_vat_number ) ) );
			$shipping_eu_vat_number = '';
			$vies_unavailable       = false;

			if ( '' !== $eu_vat_number ) {
				if ( 'yes' === apply_filters( 'booster_option', 'no', wcj_get_option( 'wcj_eu_vat_number_apply_country_code', 'no' ) ) ) {
					if ( ctype_digit( substr( $eu_vat_number, 0, 2 ) ) ) {
						$eu_vat_number_to_check         = $eu_vat_number;
						$eu_vat_number_country_to_check = $eu_country;
						$eu_vat_number                  = $eu_country . $eu_vat_number_to_check;
						if ( 'yes' === apply_filters( 'booster_option', 'no', wcj_get_option( 'wcj_eu_vat_number_preserve_in_base_country_by_shipping_country', 'no' ) ) ) {
							$shipping_eu_vat_number = $eu_shipping_country . $eu_vat_number_to_check;
						}
					} else {
						$eu_vat_number_to_check         = substr( $eu_vat_number, 2 );
						$eu_vat_number_country_to_check = '' !== $eu_country ? $eu_country : substr( $eu_vat_number, 0, 2 );
						$eu_vat_number                  = $eu_vat_number_country_to_check . $eu_vat_number_to_check;
						if ( 'yes' === apply_filters( 'booster_option', 'no', wcj_get_option( 'wcj_eu_vat_number_preserve_in_base_country_by_shipping_country', 'no' ) ) ) {
							$shipping_eu_vat_number = $eu_shipping_country . $eu_vat_number_to_check;
						}
					}
				} else {
					$eu_vat_number_to_check         = substr( $eu_vat_number, 2 );
					$eu_vat_number_country_to_check = substr( $eu_vat_number, 0, 2 );
					if ( 'yes' === apply_filters( 'booster_option', 'no', wcj_get_option( 'wcj_eu_vat_number_preserve_in_base_country_by_shipping_country', 'no' ) ) && '' !== $eu_shipping_country ) {
						$shipping_eu_vat_number = $eu_shipping_country . $eu_vat_number_to_check;
					}
				}

				if ( 'yes' === apply_filters( 'booster_option', 'no', wcj_get_option( 'wcj_eu_vat_number_check_ip_location_country', 'no' ) ) ) {
					$location = WC_Geolocation::geolocate_ip();
					if ( empty( $location['country'] ) ) {
						$location = wc_format_country_state_string( apply_filters( 'woocommerce_customer_default_location', wcj_get_option( 'woocommerce_default_country' ) ) );
					}
					$is_valid = ( strtoupper( (string) $location['country'] ) === strtoupper( $eu_vat_number_country_to_check ) )
						? wcj_validate_vat( $eu_vat_number_country_to_check, $eu_vat_number_to_check )
						: false;
				} else {
					$is_valid = wcj_validate_vat( $eu_vat_number_country_to_check, $eu_vat_number_to_check );
				}
				if ( null === $is_valid ) {
					$vies_unavailable = true;
				}
			} else {
				$is_valid = null;
			}

			wcj_session_set( 'wcj_is_eu_vat_number_valid', $is_valid );
			wcj_session_set( 'wcj_eu_vat_number_to_check', '' !== $eu_vat_number ? $eu_vat_number : null );
			wcj_session_set( 'wcj_eu_vat_unverified', $vies_unavailable ? 'yes' : 'no' );
			if ( 'yes' === apply_filters( 'booster_option', 'no', wcj_get_option( 'wcj_eu_vat_number_preserve_in_base_country_by_shipping_country', 'no' ) ) ) {
				wcj_session_set( 'wcj_shipping_eu_vat_number_to_check', $shipping_eu_vat_number );
			}

			$this->maybe_exclude_vat();

			$response = '3';
			if ( false === $is_valid ) {
				$response = '0';
			} elseif ( true === $is_valid ) {
				$response = '1';
			} elseif ( $vies_unavailable ) {
				$response = '2';
			} else {
				$response = '3';
			}
			if ( $param['echo'] ) {
				wp_send_json( array( 'result' => $response ) );
			} else {
				return $response;
			}
		}

		/**
		 * Need_to_exclude_vat.
		 *
		 * @version 10.2.0
		 * @since   4.6.0
		 *
		 * @return bool
		 */
		public function need_to_exclude_vat() {
			$eu_vat_number          = wcj_session_get( 'wcj_eu_vat_number_to_check' );
			$shipping_eu_vat_number = wcj_session_get( 'wcj_shipping_eu_vat_number_to_check' );
			$is_store_api           = function_exists( 'wcj_is_store_api_request' ) && wcj_is_store_api_request();
			if (
			(
				( function_exists( 'is_checkout' ) && is_checkout() ) ||
				( function_exists( 'is_cart' ) && is_cart() ) ||
				$is_store_api ||
				defined( 'WOOCOMMERCE_CHECKOUT' ) || defined( 'WOOCOMMERCE_CART' ) || ( defined( 'DOING_AJAX' ) && DOING_AJAX )
			) &&
			! empty( WC()->customer ) &&
			'yes' === wcj_get_option( 'wcj_eu_vat_number_validate', 'yes' ) &&
			'yes' === wcj_get_option( 'wcj_eu_vat_number_disable_for_valid', 'yes' ) &&
			(
				( true === wcj_session_get( 'wcj_is_eu_vat_number_valid' ) && null !== ( $eu_vat_number ) && '' !== (string) $eu_vat_number ) ||
				( 'yes' === wcj_get_option( 'wcj_eu_vat_number_disable_for_valid_by_user_vat', 'no' ) && is_user_logged_in() && ! empty( $eu_vat_number = get_user_meta( get_current_user_id(), 'billing_eu_vat_number', true ) ) && '1' === $this->wcj_validate_eu_vat_number( // phpcs:ignore Squiz.PHP.DisallowMultipleAssignments.FoundInControlStructure, WordPress.CodeAnalysis.AssignmentInCondition.Found, Generic.CodeAnalysis.AssignmentInCondition.Found -- Capture the user VAT only inside this short-circuited branch; earlier assignment would change validation inputs.
					array(
						'wcj_eu_vat_number_to_check' => $eu_vat_number,
						'echo'                       => false,
					)
				) )
			)
			) {
				$preserve_base_country_check_passed = true;
				$location                           = wc_get_base_location();
				if ( empty( $location['country'] ) ) {
					$location = wc_format_country_state_string( apply_filters( 'woocommerce_customer_default_location', wcj_get_option( 'woocommerce_default_country' ) ) );
				}
				if ( 'yes' === apply_filters( 'booster_option', 'no', wcj_get_option( 'wcj_eu_vat_number_preserve_in_base_country', 'no' ) ) && 'no' === apply_filters( 'booster_option', 'no', wcj_get_option( 'wcj_eu_vat_number_preserve_in_base_country_by_shipping_country', 'no' ) ) ) {
					$selected_country = substr( $eu_vat_number, 0, 2 );
					if ( 'EL' === $selected_country ) {
						$selected_country = 'GR';
					}
					$preserve_base_country_check_passed = ( strtoupper( $location['country'] ) !== strtoupper( $selected_country ) );
				} elseif ( 'yes' === apply_filters( 'booster_option', 'no', wcj_get_option( 'wcj_eu_vat_number_preserve_in_base_country_by_shipping_country', 'no' ) ) && 'no' === apply_filters( 'booster_option', 'no', wcj_get_option( 'wcj_eu_vat_number_preserve_in_base_country', 'no' ) ) ) {
					$selected_country = substr( $shipping_eu_vat_number, 0, 2 );
					if ( 'EL' === $selected_country ) {
						$selected_country = 'GR';
					}
					$preserve_base_country_check_passed = ( strtoupper( $location['country'] ) !== strtoupper( $selected_country ) );
				} elseif ( 'yes' === apply_filters( 'booster_option', 'no', wcj_get_option( 'wcj_eu_vat_number_preserve_in_base_country', 'no' ) ) && 'yes' === apply_filters( 'booster_option', 'no', wcj_get_option( 'wcj_eu_vat_number_preserve_in_base_country_by_shipping_country', 'no' ) ) ) {
					$selected_country          = substr( $eu_vat_number, 0, 2 );
					$selected_shipping_country = substr( $shipping_eu_vat_number, 0, 2 );
					if ( 'EL' === $selected_country ) {
						$selected_country = 'GR';
					}
					if ( 'EL' === $selected_shipping_country ) {
						$selected_shipping_country = 'GR';
					}
					$check_both_countries               = array( $selected_country, $selected_shipping_country );
					$preserve_base_country_check_passed = ( ! in_array( $location['country'], $check_both_countries, true ) );
				}
				if ( $preserve_base_country_check_passed ) {
					return true;
				} else {
					return false;
				}
			} elseif ( ! function_exists( 'WC' ) || ! empty( WC()->customer ) ) {
					return false;
			}
			return false;
		}

		/**
		 * Maybe_exclude_vat.
		 *
		 * @version 4.6.0
		 */
		public function maybe_exclude_vat() {
			if ( $this->need_to_exclude_vat() ) {
				WC()->customer->set_is_vat_exempt( true );
			} elseif ( ! empty( WC()->customer ) ) {
					WC()->customer->set_is_vat_exempt( false );
			}
		}

		/**
		 * Checkout_validate_vat.
		 *
		 * @version 10.2.0
		 * @param  array $_posted defines the _posted.
		 */
		public function checkout_validate_vat( $_posted ) {
			$skip_country          = $this->get_skip_countries();
			$billing_country       = isset( $_posted['billing_country'] ) && is_scalar( $_posted['billing_country'] ) ? strtoupper( trim( (string) $_posted['billing_country'] ) ) : '';
			$shipping_country      = isset( $_posted['shipping_country'] ) && is_scalar( $_posted['shipping_country'] ) ? strtoupper( trim( (string) $_posted['shipping_country'] ) ) : $billing_country;
			$billing_eu_vat_number = isset( $_posted['billing_eu_vat_number'] ) && is_scalar( $_posted['billing_eu_vat_number'] ) ? trim( (string) $_posted['billing_eu_vat_number'] ) : '';
			$prev_exempt           = ( ! empty( WC()->customer ) && WC()->customer->get_is_vat_exempt() );

			$clear_vat_exemption = static function () use ( $prev_exempt ) {
				wcj_session_set( 'wcj_is_eu_vat_number_valid', null );
				wcj_session_set( 'wcj_eu_vat_number_to_check', null );
				wcj_session_set( 'wcj_eu_vat_unverified', 'no' );
				if ( ! empty( WC()->customer ) ) {
					WC()->customer->set_is_vat_exempt( false );
				}
				if ( $prev_exempt && function_exists( 'WC' ) && WC()->cart ) {
					WC()->cart->calculate_totals();
				}
			};

			if ( in_array( $billing_country, $skip_country, true ) ) {
				if ( '' === $billing_eu_vat_number ) {
					$clear_vat_exemption();
				}
				return;
			}

			$is_eu_country = in_array( $billing_country, wcj_get_european_union_countries(), true );
			$is_required   = 'yes' === wcj_get_option( 'wcj_eu_vat_number_field_required', 'no' );

			if ( '' === $billing_eu_vat_number ) {
				$clear_vat_exemption();
				if ( $is_required && $is_eu_country ) {
					wc_add_notice(
						__( '<strong>Billing EU VAT Number</strong> is a required field.', 'woocommerce-jetpack' ),
						'error'
					);
				}
				return;
			}

			if ( 'yes' === wcj_get_option( 'wcj_eu_vat_number_validate', 'yes' ) ) {
				$result = $this->wcj_validate_eu_vat_number(
					array(
						'wcj_eu_vat_number_to_check'       => $billing_eu_vat_number,
						'wcj_eu_country_to_check'          => $billing_country,
						'wcj_eu_shipping_country_to_check' => $shipping_country,
						'echo'                             => false,
					)
				);
				if ( '1' === $result ) {
					$should_exempt = $this->need_to_exclude_vat();
					if ( ! empty( WC()->customer ) ) {
						WC()->customer->set_is_vat_exempt( $should_exempt );
					}
					if ( $should_exempt !== $prev_exempt && function_exists( 'WC' ) && WC()->cart ) {
						WC()->cart->calculate_totals();
					}
				} elseif ( '0' === $result ) {
					if ( ! empty( WC()->customer ) ) {
						WC()->customer->set_is_vat_exempt( false );
					}
					if ( $prev_exempt && function_exists( 'WC' ) && WC()->cart ) {
						WC()->cart->calculate_totals();
					}
					if ( $is_eu_country ) {
						wc_add_notice(
							get_option( 'wcj_eu_vat_number_not_valid_message', __( '<strong>EU VAT Number</strong> is not valid.', 'woocommerce-jetpack' ) ),
							'error'
						);
					}
				} elseif ( '2' === $result ) {
					// VIES unavailable: revoke any stale exemption and recalculate tax before order creation.
					if ( ! empty( WC()->customer ) ) {
						WC()->customer->set_is_vat_exempt( false );
					}
					if ( $prev_exempt && function_exists( 'WC' ) && WC()->cart ) {
						WC()->cart->calculate_totals();
					}
					if ( apply_filters( 'wcj_eu_vat_number_block_on_vies_outage', false, $billing_eu_vat_number, $billing_country ) ) {
						wc_add_notice(
							__( "We couldn't verify this VAT number right now. Please try again in a few minutes.", 'woocommerce-jetpack' ),
							'error'
						);
					}
				}
			}
		}

		/**
		 * Record order meta and note when an order proceeds during a VIES outage.
		 *
		 * @version 10.2.0
		 * @since   10.2.0
		 * @param WC_Order $order WooCommerce order object.
		 */
		public function maybe_note_unverified_vat_on_order( $order ) {
			if ( ! ( $order instanceof WC_Order ) ) {
				return;
			}
			if ( 'yes' !== wcj_session_get( 'wcj_eu_vat_unverified', 'no' ) ) {
				return;
			}
			if ( 'yes' === $order->get_meta( '_wcj_eu_vat_unverified', true ) ) {
				return;
			}
			$order->update_meta_data( '_wcj_eu_vat_unverified', 'yes' );
			$note = ( (float) $order->get_total_tax() > 0 )
				? __( 'EU VAT number could not be verified with VIES at checkout (service unavailable); VAT was charged.', 'woocommerce-jetpack' )
				: __( 'EU VAT number could not be verified with VIES at checkout (service unavailable); VAT exemption was not applied.', 'woocommerce-jetpack' );
			$order->add_order_note( $note );
			$order->save();
			wcj_session_set( 'wcj_eu_vat_unverified', 'no' );
		}

		/**
		 * Add_billing_eu_vat_number_field_to_admin_order_display.
		 *
		 * @version 7.1.4
		 * @param  array $fields defines the fields.
		 */
		public function add_billing_eu_vat_number_field_to_admin_order_display( $fields ) {
			$vat_number = '';

			$fields[ $this->id ] = array(
				'type'  => 'text',
				'label' => wcj_get_option( 'wcj_eu_vat_number_field_label' ),
				'show'  => true,
			);

			// Try to read meta from 'vat_number' if '_billing_eu_vat_number' is empty.
			if ( 'yes' === wcj_get_option( 'wcj_eu_vat_number_read_vat_number_meta', 'no' ) ) {
				global $post;
				$order = wc_get_order( $post->ID );
				if ( is_a( $order, 'WC_Order' ) ) {
					$metas = array( '_billing_eu_vat_number', '_vat_number', '_billing_vat_number' );
					foreach ( $metas as $meta ) {
						if ( true === wcj_is_hpos_enabled() ) {
							$order_id = isset( $_REQUEST['id'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['id'] ) ) : ''; //phpcs:ignore WordPress.Security.NonceVerification
							$order    = wcj_get_order( $order_id );
							if ( $order && false !== $order ) {
								$vat_number = $order->get_meta( $meta );
							}
						} else {
							$vat_number = get_post_meta( $order->get_id(), $meta, true );
						}
						if ( ! empty( $vat_number ) ) {
							break;
						}
					}
					$fields[ $this->id ]['value'] = $vat_number;
				}
			}

			return $fields;
		}

		/**
		 * Add_eu_vat_number_checkout_field_to_frontend.
		 *
		 * @version 5.3.
		 * @param  array $fields defines the fields.
		 */
		public function add_eu_vat_number_checkout_field_to_frontend( $fields ) {
			$fields['billing'][ 'billing_' . $this->id ] = array(
				'type'              => 'text',
				'label'             => wcj_get_option( 'wcj_eu_vat_number_field_label' ),
				'description'       => wcj_get_option( 'wcj_eu_vat_number_field_description' ),
				'placeholder'       => wcj_get_option( 'wcj_eu_vat_number_field_placeholder' ),

				'custom_attributes' => array(),
				'clear'             => ( 'yes' === wcj_get_option( 'wcj_eu_vat_number_field_clear', 'yes' ) ),
				'class'             => array( wcj_get_option( 'wcj_eu_vat_number_field_class', 'form-row-wide' ) ),
				'validate'          => ( 'yes' === wcj_get_option( 'wcj_eu_vat_number_validate', 'yes' ) ) ? array( 'eu-vat-number' ) : array(),
			);
			return $fields;
		}
	}

endif;

return new WCJ_EU_VAT_Number();
