<?php
/**
 * Booster for WooCommerce - Left to Free Shipping - WooCommerce Cart & Checkout Blocks Integration.
 *
 * Exposes live threshold & message state on the Cart Store API schema and registers
 * an ExperimentalOrderMeta Blocks integration respecting Cart vs Checkout settings
 * and the Elite-only progress bar boundary.
 *
 * @version 10.2.0
 * @since   10.2.0
 * @author  Pluggabl LLC.
 * @package Booster_For_WooCommerce/includes/blocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WCJ_Left_To_Free_Shipping_Blocks' ) ) :

	/**
	 * Cart & Checkout Blocks coordinator for Left to Free Shipping.
	 *
	 * @version 10.2.0
	 * @since   10.2.0
	 */
	class WCJ_Left_To_Free_Shipping_Blocks {

		/**
		 * Store API extension namespace.
		 */
		const STORE_API_NAMESPACE = 'booster-wcj-free-shipping';

		/**
		 * Parent module instance.
		 *
		 * @var WCJ_Left_To_Free_Shipping
		 */
		private $module;

		/**
		 * Constructor.
		 *
		 * @param WCJ_Left_To_Free_Shipping $module Parent module instance.
		 */
		public function __construct( $module ) {
			$this->module = $module;

			if ( did_action( 'woocommerce_blocks_loaded' ) ) {
				$this->register_store_api_data();
			} else {
				add_action( 'woocommerce_blocks_loaded', array( $this, 'register_store_api_data' ) );
			}

			add_action( 'woocommerce_blocks_cart_block_registration', array( $this, 'register_integration' ) );
			add_action( 'woocommerce_blocks_checkout_block_registration', array( $this, 'register_integration' ) );
		}

		/**
		 * Detect whether the current package is Booster Elite (progress bar is Elite-only).
		 *
		 * @return bool
		 */
		private function is_elite_edition() {
			return property_exists( $this->module, 'progress_bar_woocommerce_cart' );
		}

		/**
		 * Register Cart Store API extension data.
		 *
		 * @return void
		 */
		public function register_store_api_data() {
			if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) || ! class_exists( '\Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema' ) ) {
				return;
			}

			woocommerce_store_api_register_endpoint_data(
				array(
					'endpoint'        => \Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema::IDENTIFIER,
					'namespace'       => self::STORE_API_NAMESPACE,
					'data_callback'   => array( $this, 'get_store_api_data' ),
					'schema_callback' => array( $this, 'get_store_api_schema' ),
					'schema_type'     => ARRAY_A,
				)
			);
		}

		/**
		 * Format a plain-text message from a Booster Left-to-Free-Shipping template.
		 *
		 * @param string               $template Template string.
		 * @param array<string, mixed> $state    Structured state from wcj_get_left_to_free_shipping_data().
		 * @return string
		 */
		private function format_plain_message( $template, $state ) {
			if ( ! $state['has_threshold'] ) {
				return '';
			}
			if ( $state['reached'] ) {
				$reached = do_shortcode( (string) wcj_get_option( 'wcj_shipping_left_to_free_info_content_reached', __( 'You have Free delivery', 'woocommerce-jetpack' ) ) );
				return trim( html_entity_decode( wp_strip_all_tags( $reached ), ENT_QUOTES, 'UTF-8' ) );
			}
			$left_str  = trim( html_entity_decode( wp_strip_all_tags( wc_price( $state['left_amount'] ) ), ENT_QUOTES, 'UTF-8' ) );
			$min_str   = trim( html_entity_decode( wp_strip_all_tags( wc_price( $state['min_amount'] ) ), ENT_QUOTES, 'UTF-8' ) );
			$total_str = trim( html_entity_decode( wp_strip_all_tags( wc_price( $state['cart_total'] ) ), ENT_QUOTES, 'UTF-8' ) );

			$raw = '' !== trim( (string) $template ) ? do_shortcode( (string) $template ) : __( '%left_to_free% away from free shipping', 'woocommerce-jetpack' );
			$msg = str_replace(
				array( '%left_to_free%', '%free_shipping_min_amount%', '%cart_total%', '%cart_total_percentage%', '%left_to_free_percentage%' ),
				array( $left_str, $min_str, $total_str, (string) $state['percentage'], (string) $state['left_percentage'] ),
				$raw
			);
			return trim( html_entity_decode( wp_strip_all_tags( $msg ), ENT_QUOTES, 'UTF-8' ) );
		}

		/**
		 * Store API data payload for Cart and Checkout Blocks.
		 *
		 * @return array<string, mixed>
		 */
		public function get_store_api_data() {
			$state            = function_exists( 'wcj_get_left_to_free_shipping_data' ) ? wcj_get_left_to_free_shipping_data() : array( 'has_threshold' => false, 'reached' => false, 'percentage' => 0 );
			$cart_enabled     = 'yes' === wcj_get_option( 'wcj_shipping_left_to_free_info_enabled_cart', 'no' );
			$checkout_enabled = 'yes' === apply_filters( 'booster_option', 'no', wcj_get_option( 'wcj_shipping_left_to_free_info_enabled_checkout', 'no' ) );

			$is_elite       = $this->is_elite_edition();
			$bar_cart       = $is_elite && ! empty( $this->module->progress_bar_woocommerce_cart );
			$bar_checkout   = $is_elite && ! empty( $this->module->progress_bar_woocommerce_checkout );
			$cart_tpl       = wcj_get_option( 'wcj_shipping_left_to_free_info_content_cart', __( '%left_to_free% away from free shipping', 'woocommerce-jetpack' ) );
			$checkout_tpl   = wcj_get_option( 'wcj_shipping_left_to_free_info_content_checkout', __( '%left_to_free% away from free shipping', 'woocommerce-jetpack' ) );
			$progress_color = $is_elite ? sanitize_hex_color( (string) get_option( 'wcj_shipping_left_to_free_progress_color', '#6495ED' ) ) : '#6495ED';
			$progress_bg    = $is_elite ? sanitize_hex_color( (string) get_option( 'wcj_shipping_left_to_free_progress_bgcolor', '#e5e5e5' ) ) : '#e5e5e5';

			return array(
				'has_threshold'         => ! empty( $state['has_threshold'] ),
				'reached'               => ! empty( $state['reached'] ),
				'percentage'            => isset( $state['percentage'] ) ? (int) $state['percentage'] : 0,
				'cart_enabled'          => $cart_enabled,
				'checkout_enabled'      => $checkout_enabled,
				'cart_message'          => $cart_enabled ? $this->format_plain_message( $cart_tpl, $state ) : '',
				'checkout_message'      => $checkout_enabled ? $this->format_plain_message( $checkout_tpl, $state ) : '',
				'progress_bar_cart'     => $bar_cart,
				'progress_bar_checkout' => $bar_checkout,
				'progress_color'        => $progress_color ? $progress_color : '#6495ED',
				'progress_bg'           => $progress_bg ? $progress_bg : '#e5e5e5',
			);
		}

		/**
		 * Store API JSON schema for Cart extension data.
		 *
		 * @return array<string, array<string, mixed>>
		 */
		public function get_store_api_schema() {
			return array(
				'has_threshold'         => array( 'type' => 'boolean', 'readonly' => true ),
				'reached'               => array( 'type' => 'boolean', 'readonly' => true ),
				'percentage'            => array( 'type' => 'integer', 'readonly' => true ),
				'cart_enabled'          => array( 'type' => 'boolean', 'readonly' => true ),
				'checkout_enabled'      => array( 'type' => 'boolean', 'readonly' => true ),
				'cart_message'          => array( 'type' => 'string', 'readonly' => true ),
				'checkout_message'      => array( 'type' => 'string', 'readonly' => true ),
				'progress_bar_cart'     => array( 'type' => 'boolean', 'readonly' => true ),
				'progress_bar_checkout' => array( 'type' => 'boolean', 'readonly' => true ),
				'progress_color'        => array( 'type' => 'string', 'readonly' => true ),
				'progress_bg'           => array( 'type' => 'string', 'readonly' => true ),
			);
		}

		/**
		 * Register WooCommerce Blocks frontend integration.
		 *
		 * @param \Automattic\WooCommerce\Blocks\Integrations\IntegrationRegistry $integration_registry Registry.
		 * @return void
		 */
		public function register_integration( $integration_registry ) {
			if ( ! interface_exists( '\Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface' ) ) {
				return;
			}
			$integration_registry->register( new WCJ_Left_To_Free_Shipping_Blocks_Integration() );
		}
	}

	/**
	 * IntegrationInterface provider for Cart & Checkout Blocks Left-to-Free-Shipping slot.
	 *
	 * @version 10.2.0
	 * @since   10.2.0
	 */
	class WCJ_Left_To_Free_Shipping_Blocks_Integration implements \Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface {

		/**
		 * Integration namespace.
		 *
		 * @return string
		 */
		public function get_name() {
			return 'wcj_left_to_free_shipping';
		}

		/**
		 * Register frontend Blocks slot script.
		 *
		 * @return void
		 */
		public function initialize() {
			$ver = function_exists( 'WCJ' ) ? WCJ()->version : ( function_exists( 'w_c_j' ) ? w_c_j()->version : '10.2.0' );
			wp_register_script(
				'wcj-left-to-free-shipping-blocks',
				wcj_plugin_url() . '/includes/js/wcj-left-to-free-shipping-blocks.js',
				array( 'wc-blocks-checkout', 'wp-element', 'wp-plugins' ),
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
			return array( 'wcj-left-to-free-shipping-blocks' );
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
		 * Script data.
		 *
		 * @return array<string, mixed>
		 */
		public function get_script_data() {
			return array(
				'namespace' => WCJ_Left_To_Free_Shipping_Blocks::STORE_API_NAMESPACE,
			);
		}
	}

endif;
