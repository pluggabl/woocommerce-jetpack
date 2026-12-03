<?php
/**
 * Booster for WooCommerce - Shortcodes - Invoices
 *
 * @version 7.1.9
 * @author  Pluggabl LLC.
 * @package Booster_For_WooCommerce/shortcodes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Automattic\WooCommerce\Utilities\OrderUtil;

if ( ! class_exists( 'WCJ_Invoices_Shortcodes' ) ) :

		/**
		 * WCJ_Invoices_Shortcodes.
		 *
		 * @version 5.5.0
		 */
	class WCJ_Invoices_Shortcodes extends WCJ_Shortcodes {

		/**
		 * Constructor.
		 *
		 * @version 7.1.9
		 */
		public function __construct() {

			$this->the_shortcodes = array(

				'wcj_invoice_number',
				'wcj_proforma_invoice_number',
				'wcj_packing_slip_number',
				'wcj_credit_note_number',
				'wcj_custom_doc_number',
				'wcj_encode_img',
				'wcj_invoice_date',
				'wcj_proforma_invoice_date',
				'wcj_packing_slip_date',
				'wcj_credit_note_date',
				'wcj_custom_doc_date',

			);

			$this->the_atts = array(
				'order_id'     => 0,
				'date_format'  => wcj_get_option( 'date_format' ),
				'days'         => 0,
				'invoice_type' => 'invoice',
				'doc_nr'       => 1,
				'srcs'         => '',
			);

			parent::__construct();
		}

		/**
		 * Init_atts.
		 *
		 * @version 7.1.8
		 * @param array $atts The user defined shortcode attributes.
		 */
		public function init_atts( $atts ) {
			// Atts.
			// phpcs:disable WordPress.Security.NonceVerification
			$from_query = false;
			if ( 0 === absint( $atts['order_id'] ) ) {
				if ( isset( $_GET['order_id'] ) && is_scalar( $_GET['order_id'] ) ) {
					$atts['order_id'] = absint( wp_unslash( $_GET['order_id'] ) );
					$from_query       = true;
				} else {
					$atts['order_id'] = absint( get_the_ID() );
				}
			}
			$atts['order_id'] = absint( wcj_sanitize_input_attribute_values( $atts['order_id'] ) );
			if ( $atts['order_id'] <= 0 ) {
				return false;
			}
			if ( true === wcj_is_hpos_enabled() ) {
				if ( 'shop_order' !== OrderUtil::get_order_type( $atts['order_id'] ) ) {
					return false;
				}
			} elseif ( 'shop_order' !== get_post_type( $atts['order_id'] ) ) {
					return false;
			}
			$order = wcj_get_order( $atts['order_id'] );
			if ( ! $order || ! wcj_current_user_can_access_order( $order, ! $from_query ) ) {
				return false;
			}
			// phpcs:enable WordPress.Security.NonceVerification

			$atts['date_format']  = wcj_sanitize_input_attribute_values( $atts['date_format'], 'date_format' );
			$atts['days']         = wcj_sanitize_input_attribute_values( $atts['days'] );
			$atts['invoice_type'] = wcj_sanitize_input_attribute_values( $atts['invoice_type'] );
			$atts['doc_nr']       = wcj_sanitize_input_attribute_values( $atts['doc_nr'] );
			$atts['srcs']         = wcj_sanitize_input_attribute_values( $atts['srcs'], 'src' );

			return $atts;
		}

		/**
		 * Wcj_encode_img.
		 *
		 * @param array $atts The user defined shortcode attributes.
		 */
		public function wcj_encode_img( $atts ) {

			if ( isset( $atts['srcs'] ) ) {
				$img_base64_encoded = $atts['srcs'];
				$img                = '<img  src="@' . preg_replace( '#^data:image/[^;]+;base64,#', '', $img_base64_encoded ) . '">';

				return $img;

			}
		}

		/**
		 * Wcj_invoice_date.
		 *
		 * @param array $atts The user defined shortcode attributes.
		 */
		public function wcj_invoice_date( $atts ) {
			return wcj_get_invoice_date( $atts['order_id'], $atts['invoice_type'], $atts['days'], $atts['date_format'] );
		}

		/**
		 * Wcj_proforma_invoice_date.
		 *
		 * @param array $atts The user defined shortcode attributes.
		 */
		public function wcj_proforma_invoice_date( $atts ) {
			return wcj_get_invoice_date( $atts['order_id'], 'proforma_invoice', $atts['days'], $atts['date_format'] );
		}

		/**
		 * Wcj_packing_slip_date.
		 *
		 * @param array $atts The user defined shortcode attributes.
		 */
		public function wcj_packing_slip_date( $atts ) {
			return wcj_get_invoice_date( $atts['order_id'], 'packing_slip', $atts['days'], $atts['date_format'] );
		}

		/**
		 * Wcj_credit_note_date.
		 *
		 * @param array $atts The user defined shortcode attributes.
		 */
		public function wcj_credit_note_date( $atts ) {
			return wcj_get_invoice_date( $atts['order_id'], 'credit_note', $atts['days'], $atts['date_format'] );
		}

		/**
		 * Wcj_custom_doc_date.
		 *
		 * @version 2.7.0
		 * @param array $atts The user defined shortcode attributes.
		 */
		public function wcj_custom_doc_date( $atts ) {
			$invoice_type_id = ( 1 === $atts['doc_nr'] ) ? 'custom_doc' : 'custom_doc_' . $atts['doc_nr'];
			return wcj_get_invoice_date( $atts['order_id'], $invoice_type_id, $atts['days'], $atts['date_format'] );
		}

		/**
		 * Wcj_invoice_number.
		 *
		 * @param array $atts The user defined shortcode attributes.
		 */
		public function wcj_invoice_number( $atts ) {
			return wcj_get_invoice_number( $atts['order_id'], $atts['invoice_type'] );
		}

		/**
		 * Wcj_proforma_invoice_number.
		 *
		 * @param array $atts The user defined shortcode attributes.
		 */
		public function wcj_proforma_invoice_number( $atts ) {
			return wcj_get_invoice_number( $atts['order_id'], 'proforma_invoice' );
		}

		/**
		 * Wcj_packing_slip_number.
		 *
		 * @param array $atts The user defined shortcode attributes.
		 */
		public function wcj_packing_slip_number( $atts ) {
			return wcj_get_invoice_number( $atts['order_id'], 'packing_slip' );
		}

		/**
		 * Wcj_credit_note_number.
		 *
		 * @param array $atts The user defined shortcode attributes.
		 */
		public function wcj_credit_note_number( $atts ) {
			return wcj_get_invoice_number( $atts['order_id'], 'credit_note' );
		}

		/**
		 * Wcj_custom_doc_number.
		 *
		 * @version 7.0.0
		 * @param array $atts The user defined shortcode attributes.
		 */
		public function wcj_custom_doc_number( $atts ) {
			$invoice_type_id = ( 1 === $atts['doc_nr'] || '1' === $atts['doc_nr'] ) ? 'custom_doc' : 'custom_doc_' . $atts['doc_nr'];
			return wcj_get_invoice_number( $atts['order_id'], $invoice_type_id );
		}
	}

endif;

return new WCJ_Invoices_Shortcodes();
