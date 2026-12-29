<?php
/**
 * Booster for WooCommerce - Scripts
 *
 * @version 7.3.1
 * @since   2.9.0
 * @author  Pluggabl LLC.
 * @package Booster_For_WooCommerce/core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WCJ_Scripts' ) ) :

		/**
		 * WCJ_Scripts.
		 *
		 * @version 3.4.0
		 * @since   2.9.0
		 */
	class WCJ_Scripts {

		/**
		 * Constructor.
		 *
		 * @version 7.3.1
		 * @since   2.9.0
		 */
		public function __construct() {
			// Scripts - Admin.
			if ( is_admin() ) {
				add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_wcj_backend_scripts' ) );
				if (
				wcj_is_module_enabled( 'export' ) ||
				wcj_is_module_enabled( 'purchase_data' ) ||
				wcj_is_module_enabled( 'pdf_invoicing' ) ||
				wcj_is_module_enabled( 'crowdfunding' ) ||
				wcj_is_module_enabled( 'reports' ) ||
				wcj_is_module_enabled( 'product_by_date' ) ||
				wcj_is_module_enabled( 'preorders' )
				) {
					add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_backend_scripts' ) );
				}
			}
			// Scripts - Frontend.
			if (
			wcj_is_module_enabled( 'product_input_fields' ) ||
			wcj_is_module_enabled( 'checkout_custom_fields' ) ||
			wcj_is_module_enabled( 'product_bookings' )
			) {
				add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_scripts' ) );
			}
		}

		/**
		 * Enqueue_wcj_backend_scripts.
		 *
		 * Scoped to Booster and WooCommerce admin screens with stable plugin version.
		 *
		 * @version 10.2.0
		 * @since   2.5.3
		 */
		public function enqueue_wcj_backend_scripts() {
			$screen         = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			$should_enqueue = true;
			if ( $screen && isset( $screen->id ) ) {
				$screen_id      = (string) $screen->id;
				$should_enqueue = (
					false !== strpos( $screen_id, 'wcj' ) ||
					false !== strpos( $screen_id, 'woocommerce' ) ||
					false !== strpos( $screen_id, 'booster' ) ||
					'shop_order' === $screen_id ||
					'edit-shop_order' === $screen_id ||
					'product' === $screen_id ||
					'edit-product' === $screen_id
				);
			}
			if ( ! apply_filters( 'wcj_scripts_enqueue_admin_css', $should_enqueue, $screen ) ) {
				return;
			}
			wp_enqueue_style( 'wcj-admin', wcj_plugin_url() . '/includes/css/wcj-admin.css', array(), w_c_j()->version );
		}

		/**
		 * Enqueue_backend_scripts.
		 *
		 * @version 2.4.0
		 */
		public function enqueue_backend_scripts() {
			$this->maybe_enqueue_datepicker_scripts();
			$this->maybe_enqueue_datepicker_style();
		}

		/**
		 * Enqueue_frontend_scripts.
		 *
		 * Scoped to product/checkout pages where datepicker/timepicker inputs render,
		 * with an explicit filter escape hatch for custom shortcodes/builders.
		 *
		 * @version 10.2.0
		 * @since   2.3.0
		 */
		public function enqueue_frontend_scripts() {
			$needs_on_page =
				( wcj_is_module_enabled( 'checkout_custom_fields' ) && function_exists( 'is_checkout' ) && is_checkout() ) ||
				( ( wcj_is_module_enabled( 'product_input_fields' ) || wcj_is_module_enabled( 'product_bookings' ) ) && function_exists( 'is_product' ) && is_product() );
			if ( ! apply_filters( 'wcj_scripts_enqueue_frontend_datepicker_assets', $needs_on_page ) ) {
				return;
			}
			$this->maybe_enqueue_datepicker_scripts();
			$this->maybe_enqueue_timepicker_scripts();
			$this->maybe_enqueue_datepicker_style();
			$this->maybe_enqueue_timepicker_style();
		}

		/**
		 * Maybe_enqueue_datepicker_scripts.
		 *
		 * @version 2.9.0
		 * @since   2.4.0
		 */
		public function maybe_enqueue_datepicker_scripts() {
			if ( ! wcj_is_module_enabled( 'general' ) || ( wcj_is_module_enabled( 'general' ) && 'no' === wcj_get_option( 'wcj_general_advanced_disable_datepicker_js', 'no' ) ) ) {
				wp_enqueue_script( 'jquery-ui-datepicker' );
				wp_enqueue_script(
					'wcj-datepicker',
					wcj_plugin_url() . '/includes/js/wcj-datepicker.js',
					array( 'jquery' ),
					w_c_j()->version,
					true
				);
				wp_enqueue_script(
					'wcj-weekpicker',
					wcj_plugin_url() . '/includes/js/wcj-weekpicker.js',
					array( 'jquery' ),
					w_c_j()->version,
					true
				);
			}
		}

		/**
		 * Maybe_enqueue_timepicker_scripts.
		 *
		 * @version 2.9.0
		 * @since   2.4.0
		 */
		public function maybe_enqueue_timepicker_scripts() {
			if ( ! wcj_is_module_enabled( 'general' ) || ( wcj_is_module_enabled( 'general' ) && 'no' === wcj_get_option( 'wcj_general_advanced_disable_timepicker_js', 'no' ) ) ) {
				wp_enqueue_script(
					'jquery-ui-timepicker',
					wcj_plugin_url() . '/includes/lib/timepicker/jquery.timepicker.min.js',
					array( 'jquery' ),
					w_c_j()->version,
					true
				);
				wp_enqueue_script(
					'wcj-timepicker',
					wcj_plugin_url() . '/includes/js/wcj-timepicker.js',
					array( 'jquery' ),
					w_c_j()->version,
					true
				);
			}
		}

		/**
		 * Maybe_enqueue_datepicker_style.
		 *
		 * @version 2.9.0
		 * @since   2.4.0
		 */
		public function maybe_enqueue_datepicker_style() {
			if ( ! wcj_is_module_enabled( 'general' ) || ( wcj_is_module_enabled( 'general' ) && 'no' === wcj_get_option( 'wcj_general_advanced_disable_datepicker_css', 'no' ) ) ) {
				$datepicker_css_path = wcj_plugin_url() . '/includes/css/jquery-ui.css';
				if ( wcj_is_module_enabled( 'general' ) ) {
					$datepicker_css_path = wcj_get_option( 'wcj_general_advanced_datepicker_css', $datepicker_css_path );
				}
				wp_enqueue_style( 'jquery-ui-style', $datepicker_css_path, array(), w_c_j()->version );
			}
		}

		/**
		 * Maybe_enqueue_timepicker_style.
		 *
		 * @version 2.9.0
		 * @since   2.4.0
		 */
		public function maybe_enqueue_timepicker_style() {
			if ( ! wcj_is_module_enabled( 'general' ) || ( wcj_is_module_enabled( 'general' ) && 'no' === wcj_get_option( 'wcj_general_advanced_disable_timepicker_css', 'no' ) ) ) {
				wp_enqueue_style( 'wcj-timepicker-style', wcj_plugin_url() . '/includes/lib/timepicker/jquery.timepicker.min.css', array(), w_c_j()->version );
			}
		}
	}

endif;

return new WCJ_Scripts();
