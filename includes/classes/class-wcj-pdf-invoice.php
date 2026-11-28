<?php
/**
 * Booster for WooCommerce PDF Invoice
 *
 * @version 7.0.0
 * @author  Pluggabl LLC.
 * @package Booster_For_WooCommerce/classes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WCJ_PDF_Invoice' ) ) :
		/**
		 * WCJ_PDF_Invoice.
		 */
	class WCJ_PDF_Invoice extends WCJ_Invoice {
		/**
		 * Original_internal_coding.
		 *
		 * @var $original_internal_coding
		 */
		private $original_internal_coding = '';

		/**
		 * Constructor.
		 *
		 * @param int    $order_id Get order id.
		 * @param string $invoice_type Get invoice type.
		 */
		public function __construct( $order_id, $invoice_type ) {
			$this->wcj_invoice_type = $invoice_type;
			parent::__construct( $order_id, $invoice_type );
		}

		/**
		 * Render only a validated synthetic starter document with the existing engine.
		 * Deliberately avoids order methods, merchant options, shortcodes and font downloads.
		 *
		 * @param array $draft Plain starter fields.
		 * @return string PDF bytes, never a production invoice or filename.
		 * @throws RuntimeException When the local sample cannot be safely rendered.
		 */
		public static function setup_sample_pdf( $draft ) {
			WCJ_Invoice_Setup::authorize();
			$content = WCJ_Invoice_Setup::sample_content( $draft );
			$library = dirname( __DIR__ ) . '/lib/tcpdf/';
			if ( ! class_exists( 'TCPDF' ) ) {
				require_once $library . 'tcpdf.php';
			}
			// The base engine avoids WCJ_TCPDF::Footer(), which evaluates merchant shortcodes.
			$pdf = new class( 'P', 'mm', 'A4', true, 'UTF-8', false ) extends TCPDF {
				/**
				 * Convert engine failures into a recoverable setup error.
				 *
				 * @param string $message Internal engine error.
				 * @throws RuntimeException Always, without exposing engine internals.
				 */
				public function Error( $message ) { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- TCPDF override.
					throw new RuntimeException( esc_html__( 'The sample PDF engine could not complete the document. No setup settings were activated.', 'woocommerce-jetpack' ) );
				}
			};
			$pdf->setPrintHeader( false );
			$pdf->setPrintFooter( false );
			$pdf->SetCreator( 'Booster starter sample' );
			$pdf->SetTitle( __( 'SAMPLE - NOT A VALID INVOICE', 'woocommerce-jetpack' ) );
			$pdf->SetMargins( 15, 15, 15 );
			$pdf->SetAutoPageBreak( true, 15 );
			// Explicit shipped font paths also work if another PDF initialized global font constants.
			foreach ( array(
				''   => 'helvetica',
				'B'  => 'helveticab',
				'I'  => 'helveticai',
				'BI' => 'helveticabi',
			) as $style => $font ) {
				$pdf->AddFont( 'helvetica', $style, $library . 'fonts/' . $font . '.php' );
			}
			$pdf->SetFont( 'helvetica', '', 10 );
			$pdf->AddPage();
			if ( '' !== $content['logo_path'] ) {
				// Same bounded 35 x 15 mm logo box as the proposed production header.
				$pdf->Image( $content['logo_path'], 15, 15, (float) $content['logo_width_mm'], $content['logo_height_mm'] );
				$pdf->SetY( 45 );
			}
			$css = '<style>h1,th{color:' . $content['accent'] . ';}table{width:100%;}td,th{padding:4px;}h1{font-size:20pt;}</style>';
			$pdf->writeHTMLCell( 0, 0, '', '', $css . $content['html'], 0, 1, 0, true, '', true );
			$bytes = $pdf->Output( '', 'S' );
			if ( ! is_string( $bytes ) || 0 !== strpos( $bytes, '%PDF-' ) || strlen( $bytes ) < 500 || strlen( $bytes ) > 4194304 ) {
				throw new RuntimeException( esc_html__( 'The sample PDF could not be generated within the supported size limit.', 'woocommerce-jetpack' ) );
			}
			return $bytes;
		}

		/**
		 * Existing attachment persistence primitive, also exercised by the no-mail rehearsal.
		 * Callers own destination validation and cleanup; legacy invoice paths are unchanged.
		 *
		 * @param string $path Caller-owned destination.
		 * @param string $bytes PDF bytes.
		 * @return bool Whether the write succeeded.
		 */
		public static function write_pdf_bytes( $path, $bytes ) {
			global $wp_filesystem;
			require_once ABSPATH . '/wp-admin/includes/file.php';
			if ( ! $wp_filesystem && ! WP_Filesystem() ) {
				return false;
			}
			$mode = defined( 'FS_CHMOD_FILE' ) ? FS_CHMOD_FILE : 0644;
			return $wp_filesystem->put_contents( $path, $bytes, $mode );
		}

		/**
		 * Prepare_pdf.
		 *
		 * @version 7.0.0
		 * @todo    [dev] check `addTTFfont()`
		 * @todo    [dev] maybe `$pdf->SetAuthor( 'Booster Elite for WooCommerce' )`
		 * @todo    [dev] maybe `$pdf->setLanguageArray( $l )`
		 * @todo    [feature] (maybe) option to set different font in footer (and maybe also header)
		 */
		public function prepare_pdf() {

			wcj_check_and_maybe_download_tcpdf_fonts();

			$invoice_type = $this->invoice_type;

			$page_format = wcj_get_option( 'wcj_invoicing_' . $invoice_type . '_page_format', 'A4' );
			if ( 'custom' === $page_format ) {
				$page_format = array(
					get_option( 'wcj_invoicing_' . $invoice_type . '_page_format_custom_width', 0 ),
					get_option( 'wcj_invoicing_' . $invoice_type . '_page_format_custom_height', 0 ),
				);
			}

			// Create new PDF document.
			$background_image = do_shortcode( wcj_get_option( 'wcj_invoicing_' . $invoice_type . '_background_image', '' ) );
			if ( '' !== $background_image && 'yes' === wcj_get_option( 'wcj_invoicing_' . $invoice_type . '_multipages_background', '' ) ) {

				require_once wcj_free_plugin_path() . '/includes/classes/class-wcj-tcpdfbg.php';
			} else {
				require_once wcj_free_plugin_path() . '/includes/classes/class-wcj-tcpdf.php';

			}
			$pdf = new WCJ_TCPDF(
				get_option( 'wcj_invoicing_' . $invoice_type . '_page_orientation', 'P' ),
				PDF_UNIT,
				$page_format,
				true,
				'UTF-8',
				false
			);

			$pdf->set_invoice_type( $invoice_type );

			// Set document information.
			$pdf->SetCreator( PDF_CREATOR );
			$invoice_title = $invoice_type;
			$invoice_types = wcj_get_invoice_types();
			foreach ( $invoice_types as $invoice_type_data ) {
				if ( $invoice_type === $invoice_type_data['id'] ) {
					$invoice_title = $invoice_type_data['title'];
					break;
				}
			}
			$pdf->SetTitle( $invoice_title );
			$pdf->SetSubject( 'Invoice PDF' );
			$pdf->SetKeywords( 'invoice, PDF' );

			// Header - set default header data.
			if ( 'yes' === wcj_get_option( 'wcj_invoicing_' . $invoice_type . '_header_enabled', 'yes' ) ) {
				$the_logo          = '';
				$the_logo_width_mm = 0;
				$header_image      = do_shortcode( wcj_get_option( 'wcj_invoicing_' . $invoice_type . '_header_image', '' ) );
				if ( '' !== $header_image ) {
					$the_logo          = wp_parse_url( $header_image, PHP_URL_PATH );
					$the_logo_width_mm = wcj_get_option( 'wcj_invoicing_' . $invoice_type . '_header_image_width_mm', 50 );
					if ( ! file_exists( K_PATH_IMAGES . $the_logo ) ) {
						$the_logo          = '';
						$the_logo_width_mm = 0;
					}
				}
				$pdf->SetHeaderData(
					$the_logo,
					$the_logo_width_mm,
					do_shortcode( wcj_get_option( 'wcj_invoicing_' . $invoice_type . '_header_title_text', $invoice_title ) ),
					do_shortcode( wcj_get_option( 'wcj_invoicing_' . $invoice_type . '_header_text', __( 'Company Name', 'woocommerce-jetpack' ) ) ),
					wcj_hex2rgb( wcj_get_option( 'wcj_invoicing_' . $invoice_type . '_header_text_color', '#cccccc' ) ),
					wcj_hex2rgb( wcj_get_option( 'wcj_invoicing_' . $invoice_type . '_header_line_color', '#cccccc' ) )
				);
			} else {
				$pdf->SetPrintHeader( false );
			}

			// Footer.
			if ( 'yes' === wcj_get_option( 'wcj_invoicing_' . $invoice_type . '_footer_enabled', 'yes' ) ) {
				$pdf->setFooterData(
					wcj_hex2rgb( wcj_get_option( 'wcj_invoicing_' . $invoice_type . '_footer_text_color', '#cccccc' ) ),
					wcj_hex2rgb( wcj_get_option( 'wcj_invoicing_' . $invoice_type . '_footer_line_color', '#cccccc' ) )
				);
			} else {
				$pdf->SetPrintFooter( false );
			}

			$tcpdf_font = wcj_get_tcpdf_font( $invoice_type );

			// Set Header and Footer fonts.
			$pdf->setHeaderFont( array( $tcpdf_font, '', PDF_FONT_SIZE_MAIN ) );
			$pdf->setFooterFont( array( $tcpdf_font, '', PDF_FONT_SIZE_DATA ) );

			// Set default monospaced font.
			$pdf->SetDefaultMonospacedFont( PDF_FONT_MONOSPACED );

			// Set margins.
			$pdf->SetMargins(
				get_option( 'wcj_invoicing_' . $invoice_type . '_margin_left', 15 ),
				get_option( 'wcj_invoicing_' . $invoice_type . '_margin_top', 27 ),
				get_option( 'wcj_invoicing_' . $invoice_type . '_margin_right', 15 )
			);
			$pdf->SetHeaderMargin( wcj_get_option( 'wcj_invoicing_' . $invoice_type . '_margin_header', 10 ) );
			$pdf->SetFooterMargin( wcj_get_option( 'wcj_invoicing_' . $invoice_type . '_margin_footer', 10 ) );

			// Set auto page breaks.
			$pdf->SetAutoPageBreak( true, wcj_get_option( 'wcj_invoicing_' . $invoice_type . '_margin_bottom', 10 ) );

			// Set image scale factor.
			$pdf->setImageScale( PDF_IMAGE_SCALE_RATIO );

			// Set default font subsetting mode.
			$pdf->setFontSubsetting( true );

			// Set font.
			$pdf->SetFont( $tcpdf_font, '', wcj_get_option( 'wcj_invoicing_' . $invoice_type . '_general_font_size', 8 ), '', true );

			// Add a page.
			$pdf->AddPage();

			// Set text shadow effect.
			if ( 'yes' === wcj_get_option( 'wcj_invoicing_' . $invoice_type . '_general_font_shadowed', 'no' ) ) {
				$pdf->setTextShadow(
					array(
						'enabled'    => true,
						'depth_w'    => 0.2,
						'depth_h'    => 0.2,
						'color'      => array( 196, 196, 196 ),
						'opacity'    => 1,
						'blend_mode' => 'Normal',
					)
				);
			}

			// Background image.
			$background_image = do_shortcode( wcj_get_option( 'wcj_invoicing_' . $invoice_type . '_background_image', '' ) );
			if ( '' !== $background_image ) {
				$pdf->SetPrintHeader( true );

				$background_opacity     = do_shortcode( wcj_get_option( 'wcj_invoicing_' . $invoice_type . '_background_opacity', '0.5' ) );
				$background_margin_top  = do_shortcode( wcj_get_option( 'wcj_invoicing_' . $invoice_type . '_background_margin_top', '25' ) );
				$background_margin_left = do_shortcode( wcj_get_option( 'wcj_invoicing_' . $invoice_type . '_background_margin_left', '0' ) );
				$background_opacity     = isset( $background_opacity ) && '' !== $background_opacity ? $background_opacity : '0.5';

				$pdf->SetAlpha( $background_opacity );

				$parse_bkg_image  = wcj_get_option( 'wcj_invoicing_' . $invoice_type . '_background_image_parse', 'yes' );
				$document_root    = isset( $_SERVER['DOCUMENT_ROOT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['DOCUMENT_ROOT'] ) ) : '';
				$background_image = 'yes' === ( $parse_bkg_image ) ? $document_root . wp_parse_url( $background_image, PHP_URL_PATH ) : $background_image;

				$background_margin_top  = isset( $background_margin_top ) && '' !== $background_margin_top ? $background_margin_top : '25';
				$background_margin_left = isset( $background_margin_left ) && '' !== $background_margin_left ? $background_margin_left : '0';

				$pdf->SetAutoPageBreak( false, 0 );
				$pdf->Image( $background_image, $background_margin_left, $background_margin_top, $pdf->getPageWidth(), $pdf->getPageHeight(), '', '', '', false, 300, '', false, false, 0 );
				$pdf->SetAutoPageBreak( true, wcj_get_option( 'wcj_invoicing_' . $invoice_type . '_margin_bottom', 10 ) );
				$pdf->setPageMark();
				$pdf->SetAlpha( 1 );
			}
			return $pdf;
		}

		/**
		 * Maybe_replace_tcpdf_method_params.
		 *
		 * @version 6.0.0
		 * @since  1.0.0
		 * @param mixed $html Get pdf html.
		 * @param mixed $pdf Get pdfs.
		 */
		public function maybe_replace_tcpdf_method_params( $html, $pdf ) {
			$start_str        = 'wcj_tcpdf_method_params_start';
			$end_str          = 'wcj_tcpdf_method_params_end';
			$start_str_length = strlen( $start_str );
			$end_str_length   = strlen( $end_str );
			$start            = strpos( $html, $start_str );
			while ( false !== $start ) {
				$params_start  = $start + $start_str_length;
				$params_length = strpos( $html, $end_str ) - $params_start;
				$params        = $pdf->serializeTCPDFtagParameters( json_decode( substr( $html, $params_start, $params_length ) ) );
				$html          = substr_replace( $html, 'params="' . $params . '"', $start, $start_str_length + $params_length + $end_str_length );
			}
			return $html;
		}

		/**
		 * Snapshots and sets temporary order globals for a PDF render pass.
		 *
		 * @version 10.1.0
		 * @since   10.1.0
		 *
		 * @param int $order_id Order ID.
		 * @return array Saved snapshot for pop_order_render_state().
		 */
		private function push_order_render_state( $order_id ) {
			global $wcj_pdf_invoice_data;
			// phpcs:disable WordPress.Security.NonceVerification
			$state = array(
				'has_order_id' => array_key_exists( 'order_id', $_GET ),
				'order_id'     => array_key_exists( 'order_id', $_GET ) ? $_GET['order_id'] : null,
				'has_country'  => array_key_exists( 'billing_country', $_GET ),
				'country'      => array_key_exists( 'billing_country', $_GET ) ? $_GET['billing_country'] : null,
				'has_method'   => array_key_exists( 'payment_method', $_GET ),
				'method'       => array_key_exists( 'payment_method', $_GET ) ? $_GET['payment_method'] : null,
				'has_user_id'  => is_array( $wcj_pdf_invoice_data ) && array_key_exists( 'user_id', $wcj_pdf_invoice_data ),
				'user_id'      => ( is_array( $wcj_pdf_invoice_data ) && array_key_exists( 'user_id', $wcj_pdf_invoice_data ) ) ? $wcj_pdf_invoice_data['user_id'] : null,
				'pushed'       => false,
			);
			try {
				$the_order = wcj_get_order( $order_id );
				if ( $the_order ) {
					$_GET['billing_country'] = ( WCJ_IS_WC_VERSION_BELOW_3 ? $the_order->billing_country : $the_order->get_billing_country() );
					$_GET['payment_method']  = wcj_order_get_payment_method( $the_order );
					if ( ! is_array( $wcj_pdf_invoice_data ) ) {
						$wcj_pdf_invoice_data = array();
					}
					$wcj_pdf_invoice_data['user_id'] = ( WCJ_IS_WC_VERSION_BELOW_3 ? $the_order->customer_user : $the_order->get_customer_id() );
				} else {
					unset( $_GET['billing_country'], $_GET['payment_method'] );
					if ( is_array( $wcj_pdf_invoice_data ) ) {
						unset( $wcj_pdf_invoice_data['user_id'] );
					}
				}
				$_GET['order_id'] = $order_id;
				$state['pushed']  = wcj_internal_order_render_context( 'push', $order_id );
			} catch ( \Throwable $e ) {
				$this->pop_order_render_state( $state );
				throw $e;
			}
			// phpcs:enable WordPress.Security.NonceVerification
			return $state;
		}

		/**
		 * Restores saved order globals after a PDF render pass.
		 *
		 * @version 10.1.0
		 * @since   10.1.0
		 *
		 * @param array $state Snapshot returned by push_order_render_state().
		 */
		private function pop_order_render_state( $state ) {
			global $wcj_pdf_invoice_data;
			if ( ! empty( $state['pushed'] ) ) {
				wcj_internal_order_render_context( 'pop' );
			}
			// phpcs:disable WordPress.Security.NonceVerification
			if ( $state['has_order_id'] ) {
				$_GET['order_id'] = $state['order_id'];
			} else {
				unset( $_GET['order_id'] );
			}
			if ( $state['has_country'] ) {
				$_GET['billing_country'] = $state['country'];
			} else {
				unset( $_GET['billing_country'] );
			}
			if ( $state['has_method'] ) {
				$_GET['payment_method'] = $state['method'];
			} else {
				unset( $_GET['payment_method'] );
			}
			// phpcs:enable WordPress.Security.NonceVerification
			if ( $state['has_user_id'] ) {
				if ( ! is_array( $wcj_pdf_invoice_data ) ) {
					$wcj_pdf_invoice_data = array();
				}
				$wcj_pdf_invoice_data['user_id'] = $state['user_id'];
			} elseif ( is_array( $wcj_pdf_invoice_data ) ) {
				unset( $wcj_pdf_invoice_data['user_id'] );
			}
		}

		/**
		 * Get_html.
		 *
		 * Gets invoice content HTML.
		 *
		 * @version 10.1.0
		 * @since  1.0.0
		 * @todo    [dev] pass other params (billing_country, payment_method) as global (same as user_id) instead of $_GET
		 * @todo    [fix] `force_balance_tags()` - there are some bugs and performance issues, see http://wordpress.stackexchange.com/questions/89121/why-doesnt-default-wordpress-page-view-use-force-balance-tags
		 * @param int   $order_id get order id.
		 * @param mixed $pdf Get pdfs.
		 */
		public function get_html( $order_id, $pdf ) {
			$this->original_internal_coding = mb_internal_encoding();
			$internal_encoding              = wcj_get_option( 'wcj_general_advanced_mb_internal_encoding', '' );
			if ( ! empty( $internal_encoding ) ) {
				mb_internal_encoding( $internal_encoding );
			}
			$render_state = $this->push_order_render_state( $order_id );
			try {
				$html = do_shortcode(
					wcj_get_option(
						'wcj_invoicing_' . $this->invoice_type . '_template',
						w_c_j()->all_modules['pdf_invoicing_templates']->get_default_template( $this->invoice_type )
					)
				);
				$html = $this->maybe_replace_tcpdf_method_params( $html, $pdf );
				$html = force_balance_tags( $html );
			} finally {
				$this->pop_order_render_state( $render_state );
				mb_internal_encoding( $this->original_internal_coding );
			}
			return $html;
		}

		/**
		 * Get_pdf.
		 *
		 * @version 6.0.1
		 * @todo    [dev] (maybe) `die()` on success
		 * @param string $dest define dest.
		 */
		public function get_pdf( $dest ) {
			global $wp_filesystem;
			require_once ABSPATH . '/wp-admin/includes/file.php';
			WP_Filesystem();
			$render_state = $this->push_order_render_state( $this->order_id );
			try {
				$pdf     = $this->prepare_pdf();
				$html    = $this->get_html( $this->order_id, $pdf );
				$styling = '<style>' . wcj_get_option(
					'wcj_invoicing_' . $this->invoice_type . '_css',
					w_c_j()->all_modules['pdf_invoicing_styling']->get_default_css_template( $this->invoice_type )
				) . '</style>';
				$pdf->writeHTMLCell( 0, 0, '', '', $styling . $html, 0, 1, 0, true, '', true );
				// Invoice Paid Stamp.
				if ( 'invoice' === $this->invoice_type && 'yes' === wcj_get_option( 'wcj_invoicing_invoice_paid_stamp_enabled', 'yes' ) ) {
					$paid_stamp_image = '';
					if ( wcj_get_option( 'wcj_invoicing_invoice_custom_paid_stamp', 'yes' ) !== '' ) {
						$paid_stamp_image = wcj_get_option( 'wcj_invoicing_invoice_custom_paid_stamp', 'yes' );
					} else {
						$paid_stamp_image = wcj_plugin_url() . '/assets/images/paid_stamp_1.png';
					}

					$included_gateways = wcj_get_option( 'wcj_invoicing_invoice_paid_stamp_payment_gateways', array() );
					$the_order         = wc_get_order( $this->order_id );
					$payment_method    = wcj_order_get_payment_method( $the_order );

					if ( empty( $included_gateways ) ) {
						$included_gateway = true;
					} else {
						$included_gateway = in_array( $payment_method, $included_gateways, true );
					}
					if ( true === $included_gateway ) {
						$pdf->Image( $paid_stamp_image, 90, 180, 40, 40 );
					}
				}

				$result_pdf = $pdf->Output( '', 'S' );
				$file_name  = $this->get_file_name();
			} finally {
				$this->pop_order_render_state( $render_state );
			}
			if ( 'F' === $dest ) {
				$file_path = wcj_get_invoicing_temp_dir() . '/' . $file_name;
				if ( ! self::write_pdf_bytes( $file_path, $result_pdf ) ) {
					return null;
				}
				return $file_path;
			} elseif ( 'D' === $dest || 'I' === $dest ) {
				if ( 'D' === $dest ) {
					header( 'Content-Type: application/octet-stream' );
					header( 'Content-Disposition: attachment; filename=' . rawurlencode( $file_name ) );
					header( 'Content-Type: application/octet-stream' );
					header( 'Content-Type: application/download' );
					header( 'Content-Description: File Transfer' );
				} elseif ( 'I' === $dest ) {
					header( 'Content-type: application/pdf' );
					header( 'Content-Disposition: inline; filename=' . rawurlencode( $file_name ) );
				}
				if ( 'yes' === wcj_get_option( 'wcj_general_advanced_disable_save_sys_temp_dir', 'no' ) ) {
					header( 'Content-Length: ' . strlen( $result_pdf ) );
					echo $result_pdf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				} else {
					$file_path = wcj_get_invoicing_temp_dir() . '/' . $file_name;
					if ( ! self::write_pdf_bytes( $file_path, $result_pdf ) ) {
						return null;
					}
					if ( apply_filters( 'wcj_invoicing_header_content_length', true ) ) {
						header( 'Content-Length: ' . filesize( $file_path ) );
					}
					echo $wp_filesystem->get_contents( $file_path ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
			}
			return null;
		}
	}

endif;
