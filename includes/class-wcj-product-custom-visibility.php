<?php
/**
 * Booster for WooCommerce - Module - Product Custom Visibility
 *
 * @version 7.3.0
 * @since   3.2.4
 * @author  Pluggabl LLC.
 * @package Booster_For_WooCommerce/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WCJ_Product_Custom_Visibility' ) ) :
	/**
	 * WCJ_Product_Custom_Visibility.
	 */
	class WCJ_Product_Custom_Visibility extends WCJ_Module_Product_By_Condition {

		/**
		 * Constructor.
		 *
		 * @version 7.3.0
		 * @since   3.2.4
		 */
		public function __construct() {

			$this->id         = 'product_custom_visibility';
			$this->short_desc = 'Product Custom Visibility';
			wcj_init_presentation(
				function () {
					$this->short_desc = __( 'Product Custom Visibility', 'woocommerce-jetpack' );
				}
			);
			$this->desc = 'Display products by custom param (Bulk actions available in Elite).';
			wcj_init_presentation(
				function () {
					$this->desc = __( 'Display products by custom param (Bulk actions available in Elite).', 'woocommerce-jetpack' );
				}
			);
			$this->desc_pro = 'Display products by custom param.';
			wcj_init_presentation(
				function () {
					$this->desc_pro = __( 'Display products by custom param.', 'woocommerce-jetpack' );
				}
			);
			$this->link_slug  = 'woocommerce-product-custom-visibility';
			$this->extra_desc = 'When enabled, module will add new "Booster: Product Custom Visibility" meta box to each product\'s edit page.<br>' .
			sprintf(
				/* translators: %s: translation added */
				'You can add selection drop box to frontend with "%1$s" widget (set "Product custom visibility" as "Selector Type") or %2$s shortcode.',
				'Booster - Selector',
				'<code>[wcj_selector selector_type="product_custom_visibility"]</code>'
			);
			wcj_init_presentation(
				function () {
					$this->extra_desc = __( 'When enabled, module will add new "Booster: Product Custom Visibility" meta box to each product\'s edit page.', 'woocommerce-jetpack' ) . '<br>' .
					sprintf(
						/* translators: %s: translation added */
						__( 'You can add selection drop box to frontend with "%1$s" widget (set "Product custom visibility" as "Selector Type") or %2$s shortcode.', 'woocommerce-jetpack' ),
						__( 'Booster - Selector', 'woocommerce-jetpack' ),
						'<code>[wcj_selector selector_type="product_custom_visibility"]</code>'
					);
				}
			);

			$this->title = 'Custom Visibility';
			wcj_init_presentation(
				function () {
					$this->title = __( 'Custom Visibility', 'woocommerce-jetpack' );
				}
			);

			parent::__construct();
		}

		/**
		 * Get_options_list.
		 *
		 * @version 3.6.0
		 * @since   3.6.0
		 */
		public function get_options_list() {
			return wcj_get_select_options( wcj_get_option( 'wcj_product_custom_visibility_options_list', '' ) );
		}

		/**
		 * Get_check_option.
		 *
		 * @version 3.6.0
		 * @since   3.6.0
		 */
		public function get_check_option() {
			return wcj_session_get( 'wcj_selected_product_custom_visibility' );
		}

		/**
		 * Maybe_add_extra_frontend_filters.
		 *
		 * @version 3.6.0
		 * @since   3.6.0
		 */
		public function maybe_add_extra_frontend_filters() {
			add_action( 'init', array( $this, 'save_selection_in_session' ), PHP_INT_MAX );
		}

		/**
		 * Save_selection_in_session.
		 *
		 * @version 5.6.8
		 * @since   3.2.4
		 */
		public function save_selection_in_session() {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Low-risk storefront visibility preference validated against configured allowlist (works on cached pages).
			if ( isset( $_REQUEST['wcj_product_custom_visibility_selector'] ) ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$selection = sanitize_text_field( wp_unslash( $_REQUEST['wcj_product_custom_visibility_selector'] ) );
				$allowed   = $this->get_options_list();
				if ( '' === $selection || ( is_array( $allowed ) && array_key_exists( $selection, $allowed ) ) ) {
					wcj_session_set( 'wcj_selected_product_custom_visibility', $selection );
				}
			} elseif ( null !== wcj_session_get( 'wcj_selected_product_custom_visibility' ) ) {
				wcj_send_nocache_for_dynamic_output();
			}
		}

		/**
		 * Maybe_add_extra_settings.
		 *
		 * @version 3.6.0
		 * @since   3.6.0
		 */
		public function maybe_add_extra_settings() {
			return array(
				array(
					'title' => __( 'Options List', 'woocommerce-jetpack' ),
					'type'  => 'title',
					'id'    => 'wcj_product_custom_visibility_options_list_options',
				),
				array(
					'title'    => __( 'Options', 'woocommerce-jetpack' ),
					'desc_tip' => __( 'One per line.', 'woocommerce-jetpack' ),
					'desc'     => __( 'Can not be empty. Options will be added to each product\'s admin edit page and to the selection drop box on frontend.', 'woocommerce-jetpack' ),
					'id'       => 'wcj_product_custom_visibility_options_list',
					'default'  => '',
					'type'     => 'textarea',
					'css'      => 'height:200px;',
				),
				array(
					'type' => 'sectionend',
					'id'   => 'wcj_product_custom_visibility_options_list_options',
				),
			);
		}
	}

endif;

return new WCJ_Product_Custom_Visibility();
