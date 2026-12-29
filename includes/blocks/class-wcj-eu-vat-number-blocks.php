<?php
/**
 * Booster for WooCommerce - EU VAT Number - WooCommerce Checkout Block Integration.
 *
 * Registers the EU VAT input in the Checkout Block contact section via WooCommerce's
 * Additional Checkout Fields API, synchronizes order/customer meta, validates live
 * and at POST order submission via Store API, and registers the Blocks UI helper.
 *
 * @version 10.2.0
 * @since   10.2.0
 * @author  Pluggabl LLC.
 * @package Booster_For_WooCommerce/includes/blocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WCJ_EU_VAT_Number_Blocks' ) ) :

	/**
	 * Checkout Block integration for EU VAT Number.
	 *
	 * @version 10.2.0
	 * @since   10.2.0
	 */
	class WCJ_EU_VAT_Number_Blocks {

		/**
		 * Additional Checkout Field ID.
		 */
		const FIELD_ID = 'booster-wcj/eu-vat-number';

		/**
		 * Parent module instance.
		 *
		 * @var WCJ_EU_VAT_Number
		 */
		private $module;

		/**
		 * Constructor.
		 *
		 * @param WCJ_EU_VAT_Number $module Parent EU VAT module instance.
		 */
		public function __construct( $module ) {
			$this->module = $module;

			if ( did_action( 'woocommerce_init' ) ) {
				$this->register_additional_checkout_field();
			} else {
				add_action( 'woocommerce_init', array( $this, 'register_additional_checkout_field' ) );
			}

			add_action( 'woocommerce_blocks_checkout_block_registration', array( $this, 'register_integration' ) );
			add_action( 'woocommerce_set_additional_field_value', array( $this, 'sync_additional_field_value' ), 10, 4 );
			add_action( 'woocommerce_store_api_checkout_update_customer_from_request', array( $this, 'apply_vat_before_store_api_totals' ), 10, 2 );
			add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'validate_and_apply_on_store_api_checkout' ), 10, 2 );
			if ( did_action( 'woocommerce_blocks_loaded' ) ) {
				$this->register_store_api_update_callback();
			} else {
				add_action( 'woocommerce_blocks_loaded', array( $this, 'register_store_api_update_callback' ) );
			}
		}

		/**
		 * Register Store API update callback so Checkout Block refreshes tax totals immediately after VAT check.
		 *
		 * @return void
		 */
		public function register_store_api_update_callback() {
			if ( ! function_exists( 'woocommerce_store_api_register_update_callback' ) ) {
				return;
			}
			woocommerce_store_api_register_update_callback(
				array(
					'namespace' => 'wcj_eu_vat_number',
					'callback'  => array( $this, 'handle_store_api_cart_refresh' ),
				)
			);
		}

		/**
		 * Re-apply VAT exemption state and recalculate cart totals on Store API extension update.
		 *
		 * @param array $data Extension update payload.
		 * @return void
		 */
		public function handle_store_api_cart_refresh( $data ) {
			unset( $data );
			$this->module->maybe_exclude_vat();
			if ( function_exists( 'WC' ) && WC()->cart ) {
				WC()->cart->calculate_totals();
			}
		}

		/**
		 * Register the EU VAT Number field in the Checkout Block contact section.
		 *
		 * Uses the `contact` location to avoid rendering twice across billing/shipping
		 * addresses and validates country-specific rules server-side on POST checkout.
		 *
		 * @return void
		 */
		public function register_additional_checkout_field() {
			if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
				return;
			}

			$label = wcj_get_option( 'wcj_eu_vat_number_field_label', __( 'EU VAT Number', 'woocommerce-jetpack' ) );
			if ( ! is_string( $label ) || '' === trim( $label ) ) {
				$label = __( 'EU VAT Number', 'woocommerce-jetpack' );
			}

			woocommerce_register_additional_checkout_field(
				array(
					'id'                         => self::FIELD_ID,
					'label'                      => wp_strip_all_tags( $label ),
					'optionalLabel'              => sprintf(
						/* translators: %s: field label */
						__( '%s (optional)', 'woocommerce-jetpack' ),
						wp_strip_all_tags( $label )
					),
					'location'                   => 'contact',
					'type'                       => 'text',
					'required'                   => false,
					'show_in_order_confirmation' => false,
					'sanitize_callback'          => array( $this, 'sanitize_field_value' ),
				)
			);
		}

		/**
		 * Sanitize submitted EU VAT value.
		 *
		 * @param mixed $value Raw value.
		 * @return string
		 */
		public function sanitize_field_value( $value ) {
			if ( ! is_scalar( $value ) ) {
				return '';
			}
			$clean = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $value ) );
			return substr( $clean, 0, 20 );
		}

		/**
		 * Register WooCommerce Blocks frontend integration script & settings.
		 *
		 * @param \Automattic\WooCommerce\Blocks\Integrations\IntegrationRegistry $integration_registry Registry instance.
		 * @return void
		 */
		public function register_integration( $integration_registry ) {
			if ( ! interface_exists( '\Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface' ) ) {
				return;
			}
			$integration_registry->register( new WCJ_EU_VAT_Number_Blocks_Integration( $this->module ) );
		}

		/**
		 * Mirror the Additional Checkout Field value to legacy Booster meta & customer meta.
		 *
		 * @param string               $key        Field key.
		 * @param mixed                $value      Field value.
		 * @param string               $group      Field group.
		 * @param WC_Customer|WC_Order $wc_object  Target WooCommerce object.
		 * @return void
		 */
		public function sync_additional_field_value( $key, $value, $group, $wc_object ) {
			unset( $group );
			if ( self::FIELD_ID !== $key ) {
				return;
			}
			$clean = $this->sanitize_field_value( $value );
			if ( $wc_object instanceof WC_Order ) {
				$wc_object->update_meta_data( '_billing_eu_vat_number', $clean );
			} elseif ( $wc_object instanceof WC_Customer ) {
				$wc_object->update_meta_data( 'billing_eu_vat_number', $clean );
			}
		}

		/**
		 * Extract submitted EU VAT number from Store API request or order meta.
		 *
		 * @param WC_Order        $order   Order object.
		 * @param WP_REST_Request $request Store API request.
		 * @return string
		 */
		private function extract_submitted_vat( $order, $request ) {
			$raw = '';
			if ( $request instanceof WP_REST_Request ) {
				$additional = $request->get_param( 'additional_fields' );
				if ( is_array( $additional ) && array_key_exists( self::FIELD_ID, $additional ) ) {
					return $this->sanitize_field_value( $additional[ self::FIELD_ID ] );
				}
			}
			if ( $order instanceof WC_Order ) {
				$meta_val = $order->get_meta( '_wc_other/' . self::FIELD_ID, true );
				if ( '' !== (string) $meta_val ) {
					$raw = (string) $meta_val;
				} else {
					$raw = (string) $order->get_meta( '_billing_eu_vat_number', true );
				}
			}
			return $this->sanitize_field_value( $raw );
		}

		/**
		 * Extract submitted VAT and update customer VAT exemption BEFORE Store API calculates order totals.
		 *
		 * @param WC_Customer     $customer Customer object.
		 * @param WP_REST_Request $request  Store API request.
		 * @return void
		 */
		public function apply_vat_before_store_api_totals( $customer, $request ) {
			if ( ! ( $request instanceof WP_REST_Request ) ) {
				return;
			}
			$billing_addr     = $request->get_param( 'billing_address' );
			$shipping_addr    = $request->get_param( 'shipping_address' );
			$billing_country  = ( is_array( $billing_addr ) && ! empty( $billing_addr['country'] ) )
				? strtoupper( trim( (string) $billing_addr['country'] ) )
				: ( $customer instanceof WC_Customer ? strtoupper( trim( (string) $customer->get_billing_country() ) ) : '' );
			$shipping_country = ( is_array( $shipping_addr ) && ! empty( $shipping_addr['country'] ) )
				? strtoupper( trim( (string) $shipping_addr['country'] ) )
				: ( $customer instanceof WC_Customer ? strtoupper( trim( (string) $customer->get_shipping_country() ) ) : '' );
			if ( '' === $shipping_country ) {
				$shipping_country = $billing_country;
			}

			$vat_number     = $this->extract_submitted_vat( null, $request );
			$show_eu_only   = 'yes' === apply_filters( 'booster_option', 'no', wcj_get_option( 'wcj_eu_vat_number_show_vat_field_for_eu_only', 'no' ) );
			$eu_countries   = function_exists( 'wcj_get_european_union_countries' ) ? wcj_get_european_union_countries() : array();
			$is_eu_country  = in_array( $billing_country, $eu_countries, true );
			$skip_countries = $this->module->get_skip_countries();

			$set_exempt = static function ( $exempt ) use ( $customer ) {
				if ( $customer instanceof WC_Customer ) {
					$customer->set_is_vat_exempt( $exempt );
				}
				if ( ! empty( WC()->customer ) ) {
					WC()->customer->set_is_vat_exempt( $exempt );
				}
			};

			// Clear stale exemption if EU-only hides field for non-EU, or if VAT is empty.
			if ( ( $show_eu_only && '' !== $billing_country && ! $is_eu_country ) || '' === $vat_number ) {
				wcj_session_set( 'wcj_is_eu_vat_number_valid', null );
				wcj_session_set( 'wcj_eu_vat_number_to_check', null );
				wcj_session_set( 'wcj_eu_vat_unverified', 'no' );
				$set_exempt( false );
				return;
			}

			if ( 'yes' !== wcj_get_option( 'wcj_eu_vat_number_validate', 'yes' ) ) {
				return;
			}

			$result = $this->module->wcj_validate_eu_vat_number(
				array(
					'wcj_eu_vat_number_to_check'       => $vat_number,
					'wcj_eu_country_to_check'          => $billing_country,
					'wcj_eu_shipping_country_to_check' => $shipping_country,
					'echo'                             => false,
				)
			);

			if ( '1' === $result && ! in_array( $billing_country, $skip_countries, true ) && $this->module->need_to_exclude_vat() ) {
				$set_exempt( true );
			} else {
				$set_exempt( false );
			}
		}

		/**
		 * Revalidate submitted EU VAT number on Store API checkout requests and enforce on POST.
		 *
		 * Never blocks PUT/PATCH draft sync while shopper is typing.
		 * Always revalidates VAT + billing/shipping country server-side so stale sessions cannot
		 * exempt a different VAT number or mismatched country.
		 *
		 * @param WC_Order        $order   Order being updated/placed.
		 * @param WP_REST_Request $request Store API request.
		 * @return void
		 * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException On POST validation failure.
		 */
		public function validate_and_apply_on_store_api_checkout( $order, $request ) {
			if ( ! ( $order instanceof WC_Order ) ) {
				return;
			}

			$method           = ( $request instanceof WP_REST_Request ) ? strtoupper( (string) $request->get_method() ) : 'POST';
			$is_final_submit  = ( 'POST' === $method );
			$billing_country  = strtoupper( trim( (string) $order->get_billing_country() ) );
			$shipping_country = strtoupper( trim( (string) $order->get_shipping_country() ) );
			if ( '' === $shipping_country ) {
				$shipping_country = $billing_country;
			}

			$show_eu_only   = 'yes' === apply_filters( 'booster_option', 'no', wcj_get_option( 'wcj_eu_vat_number_show_vat_field_for_eu_only', 'no' ) );
			$eu_countries   = function_exists( 'wcj_get_european_union_countries' ) ? wcj_get_european_union_countries() : array();
			$is_eu_country  = in_array( $billing_country, $eu_countries, true );
			$skip_countries = $this->module->get_skip_countries();
			$vat_number     = $this->extract_submitted_vat( $order, $request );

			// If EU-only mode is active and billing country is non-EU, clear VAT and exemption.
			if ( $show_eu_only && '' !== $billing_country && ! $is_eu_country ) {
				$vat_number = '';
				$order->update_meta_data( '_billing_eu_vat_number', '' );
				$order->update_meta_data( '_wc_other/' . self::FIELD_ID, '' );
				$order->update_meta_data( 'is_vat_exempt', 'no' );
				wcj_session_set( 'wcj_is_eu_vat_number_valid', null );
				wcj_session_set( 'wcj_eu_vat_number_to_check', null );
				wcj_session_set( 'wcj_eu_vat_unverified', 'no' );
				if ( ! empty( WC()->customer ) ) {
					WC()->customer->set_is_vat_exempt( false );
				}
				$order->calculate_totals( true );
				return;
			}

			$order->update_meta_data( '_billing_eu_vat_number', $vat_number );

			if ( in_array( $billing_country, $skip_countries, true ) ) {
				if ( '' !== $vat_number ) {
					$this->module->wcj_validate_eu_vat_number(
						array(
							'wcj_eu_vat_number_to_check'       => $vat_number,
							'wcj_eu_country_to_check'          => $billing_country,
							'wcj_eu_shipping_country_to_check' => $shipping_country,
							'echo'                             => false,
						)
					);
				} else {
					wcj_session_set( 'wcj_is_eu_vat_number_valid', null );
					wcj_session_set( 'wcj_eu_vat_number_to_check', null );
					wcj_session_set( 'wcj_eu_vat_unverified', 'no' );
					if ( ! empty( WC()->customer ) ) {
						WC()->customer->set_is_vat_exempt( false );
					}
					$order->update_meta_data( 'is_vat_exempt', 'no' );
					$order->calculate_totals( true );
				}
				return;
			}

			$is_required = 'yes' === wcj_get_option( 'wcj_eu_vat_number_field_required', 'no' );
			if ( '' === $vat_number ) {
				wcj_session_set( 'wcj_is_eu_vat_number_valid', null );
				wcj_session_set( 'wcj_eu_vat_number_to_check', null );
				wcj_session_set( 'wcj_eu_vat_unverified', 'no' );
				if ( ! empty( WC()->customer ) ) {
					WC()->customer->set_is_vat_exempt( false );
				}
				$order->update_meta_data( 'is_vat_exempt', 'no' );
				$order->calculate_totals( true );
				if ( $is_final_submit && $is_required && $is_eu_country ) {
					$label = wp_strip_all_tags( (string) wcj_get_option( 'wcj_eu_vat_number_field_label', __( 'EU VAT Number', 'woocommerce-jetpack' ) ) );
					$msg   = sprintf(
						/* translators: %s: EU VAT field label */
						__( '%s is required for EU billing countries.', 'woocommerce-jetpack' ),
						'' !== $label ? $label : __( 'EU VAT Number', 'woocommerce-jetpack' )
					);
					if ( class_exists( '\Automattic\WooCommerce\StoreApi\Exceptions\RouteException' ) ) {
						throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'wcj_eu_vat_required', $msg, 400 );
					}
				}
				return;
			}

			if ( 'yes' !== wcj_get_option( 'wcj_eu_vat_number_validate', 'yes' ) ) {
				return;
			}

			$result = $this->module->wcj_validate_eu_vat_number(
				array(
					'wcj_eu_vat_number_to_check'       => $vat_number,
					'wcj_eu_country_to_check'          => $billing_country,
					'wcj_eu_shipping_country_to_check' => $shipping_country,
					'echo'                             => false,
				)
			);

			if ( '1' === $result ) {
				if ( $this->module->need_to_exclude_vat() ) {
					if ( ! empty( WC()->customer ) ) {
						WC()->customer->set_is_vat_exempt( true );
					}
					$order->update_meta_data( 'is_vat_exempt', 'yes' );
					if ( WC()->cart ) {
						WC()->cart->calculate_totals();
					}
					$order->calculate_totals( true );
				}
				return;
			}

			// Not valid or VIES unavailable: never grant exemption and recalculate order taxes.
			if ( ! empty( WC()->customer ) ) {
				WC()->customer->set_is_vat_exempt( false );
			}
			$order->update_meta_data( 'is_vat_exempt', 'no' );
			if ( WC()->cart ) {
				WC()->cart->calculate_totals();
			}
			$order->calculate_totals( true );

			if ( '0' === $result ) {
				if ( $is_final_submit && $is_eu_country ) {
					$raw_msg = get_option( 'wcj_eu_vat_number_not_valid_message', __( 'EU VAT Number is not valid.', 'woocommerce-jetpack' ) );
					$msg     = trim( wp_strip_all_tags( (string) $raw_msg ) );
					if ( '' === $msg ) {
						$msg = __( 'EU VAT Number is not valid.', 'woocommerce-jetpack' );
					}
					if ( class_exists( '\Automattic\WooCommerce\StoreApi\Exceptions\RouteException' ) ) {
						throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'wcj_eu_vat_invalid', $msg, 400 );
					}
				}
				return;
			}

			if ( '2' === $result && $is_final_submit ) {
				if ( apply_filters( 'wcj_eu_vat_number_block_on_vies_outage', false, $vat_number, $billing_country ) ) {
					$msg = __( "We couldn't verify this VAT number right now. Please try again in a few minutes.", 'woocommerce-jetpack' );
					if ( class_exists( '\Automattic\WooCommerce\StoreApi\Exceptions\RouteException' ) ) {
						throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'wcj_eu_vat_vies_unavailable', $msg, 400 );
					}
				} else {
					if ( 'yes' !== $order->get_meta( '_wcj_eu_vat_unverified', true ) ) {
						$order->update_meta_data( '_wcj_eu_vat_unverified', 'yes' );
						$note = ( (float) $order->get_total_tax() > 0 )
							? __( 'EU VAT number could not be verified with VIES at checkout (service unavailable); VAT was charged.', 'woocommerce-jetpack' )
							: __( 'EU VAT number could not be verified with VIES at checkout (service unavailable); VAT exemption was not applied.', 'woocommerce-jetpack' );
						$order->add_order_note( $note );
					}
					wcj_session_set( 'wcj_eu_vat_unverified', 'no' );
				}
			}
		}
	}

	/**
	 * WooCommerce Blocks IntegrationInterface provider for EU VAT Number.
	 *
	 * @version 10.2.0
	 * @since   10.2.0
	 */
	class WCJ_EU_VAT_Number_Blocks_Integration implements \Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface {

		/**
		 * Parent module instance.
		 *
		 * @var WCJ_EU_VAT_Number
		 */
		private $module;

		/**
		 * Constructor.
		 *
		 * @param WCJ_EU_VAT_Number $module Parent module.
		 */
		public function __construct( $module ) {
			$this->module = $module;
		}

		/**
		 * Integration namespace.
		 *
		 * @return string
		 */
		public function get_name() {
			return 'wcj_eu_vat_number';
		}

		/**
		 * Register frontend Checkout Block companion script.
		 *
		 * @return void
		 */
		public function initialize() {
			$ver = function_exists( 'WCJ' ) ? WCJ()->version : ( function_exists( 'w_c_j' ) ? w_c_j()->version : '10.2.0' );
			wp_register_script(
				'wcj-eu-vat-number-blocks',
				wcj_plugin_url() . '/includes/js/wcj-eu-vat-number-blocks.js',
				array( 'wc-settings', 'wp-data' ),
				$ver,
				true
			);
		}

		/**
		 * Frontend script handles.
		 *
		 * @return string[]
		 */
		public function get_script_handles() {
			return array( 'wcj-eu-vat-number-blocks' );
		}

		/**
		 * Editor script handles.
		 *
		 * @return string[]
		 */
		public function get_editor_script_handles() {
			return array();
		}

		/**
		 * Pass safe configuration to Checkout Block JS.
		 *
		 * @return array<string, mixed>
		 */
		public function get_script_data() {
			$show_eu_only = apply_filters( 'booster_option', 'no', wcj_get_option( 'wcj_eu_vat_number_show_vat_field_for_eu_only', 'no' ) );
			return array(
				'fieldId'                        => WCJ_EU_VAT_Number_Blocks::FIELD_ID,
				'ajaxUrl'                        => admin_url( 'admin-ajax.php' ),
				'nonce'                          => wp_create_nonce( 'wcj_eu_vat_number_to_check' ),
				'euCountries'                    => function_exists( 'wcj_get_european_union_countries' ) ? array_values( wcj_get_european_union_countries() ) : array(),
				'showForEuOnly'                  => 'yes' === $show_eu_only,
				'required'                       => 'yes' === wcj_get_option( 'wcj_eu_vat_number_field_required', 'no' ),
				'validate'                       => 'yes' === wcj_get_option( 'wcj_eu_vat_number_validate', 'yes' ),
				'addProgressText'                => 'yes' === wcj_get_option( 'wcj_eu_vat_number_add_progress_text', 'no' ),
				'progressTextValidating'         => wp_strip_all_tags( do_shortcode( wcj_get_option( 'wcj_eu_vat_number_progress_text_validating', __( 'Validating VAT. Please wait...', 'woocommerce-jetpack' ) ) ) ),
				'progressTextValid'              => wp_strip_all_tags( do_shortcode( wcj_get_option( 'wcj_eu_vat_number_progress_text_valid', __( 'VAT is valid.', 'woocommerce-jetpack' ) ) ) ),
				'progressTextNotValid'           => wp_strip_all_tags( do_shortcode( wcj_get_option( 'wcj_eu_vat_number_progress_text_not_valid', __( 'VAT is not valid.', 'woocommerce-jetpack' ) ) ) ),
				'progressTextValidationFailed'   => wp_strip_all_tags( do_shortcode( wcj_get_option( 'wcj_eu_vat_number_progress_text_validation_failed', __( "We couldn't verify this VAT number right now. You can order with VAT included, or try again in a few minutes.", 'woocommerce-jetpack' ) ) ) ),
			);
		}
	}

endif;
