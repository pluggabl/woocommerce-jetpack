<?php
/**
 * Booster for WooCommerce - Module - Wishlist
 *
 * @version 7.3.0
 * @author  Pluggabl LLC.
 * @package Booster_For_WooCommerce/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

if ( ! class_exists( 'WCJ_Wishlist' ) ) :
		/**
		 * WCJ_Wishlist.
		 *
		 * @version 1.0.0
		 */
	class WCJ_Wishlist extends WCJ_Module {

		/**
		 * Constructor.
		 *
		 * @version 1.0.0
		 */
		public function __construct() {
			$this->id         = 'wishlist';
			$this->short_desc = 'Wishlist';
			wcj_init_presentation(
				function () {
					$this->short_desc = __( 'Wishlist', 'woocommerce-jetpack' );
				}
			);
			$this->desc = 'Wishlist';
			wcj_init_presentation(
				function () {
					$this->desc = __( 'Wishlist', 'woocommerce-jetpack' );
				}
			);
			$this->link_slug = 'woocommerce-wishlist';
			parent::__construct();

			if ( $this->is_enabled() ) {
				if ( wcj_is_frontend() ) {

					add_shortcode( 'wcj_wishlist', array( $this, 'wcj_wishlist' ) );

					add_action( 'wp_enqueue_scripts', array( $this, 'wcj_wishlist_enqueue_scripts' ) );

					add_action( 'wp_ajax_wcj_ajax_add_to_wishlist', array( $this, 'wcj_ajax_add_to_wishlist' ) );
					add_action( 'wp_ajax_nopriv_wcj_ajax_add_to_wishlist', array( $this, 'wcj_ajax_add_to_wishlist' ) );

					add_action( 'wp_ajax_wcj_ajax_remove_from_wishlist', array( $this, 'wcj_ajax_remove_from_wishlist' ) );
					add_action( 'wp_ajax_nopriv_wcj_ajax_remove_from_wishlist', array( $this, 'wcj_ajax_remove_from_wishlist' ) );

					add_action( 'wp_ajax_wcj_ajax_add_to_cart_wishlist_pro', array( $this, 'wcj_ajax_add_to_cart_wishlist_pro' ) );
					add_action( 'wp_ajax_nopriv_wcj_ajax_add_to_cart_wishlist_pro', array( $this, 'wcj_ajax_add_to_cart_wishlist_pro' ) );

					add_action( 'wp_ajax_wcj_wishlist_table_products', array( $this, 'wcj_wishlist_table_products' ) );
					add_action( 'wp_ajax_nopriv_wcj_wishlist_table_products', array( $this, 'wcj_wishlist_table_products' ) );

					add_action( 'wp_head', array( $this, 'wcj_wishlist_custom_inline_styles' ), 10 );

					if ( get_option( 'wcj_wishlist_enabled_single' ) === 'yes' ) {
						add_action(
							get_option( 'wcj_wishlist_hook_single', 'woocommerce_after_add_to_cart_button' ),
							array( $this, 'wcj_add_single_wishlist_btn' ),
							15
						);
					}
				}
			}
		}

		/**
		 * Wcj_wishlist_custom_inline_styles.
		 *
		 * @version 1.0.0
		 */
		public function wcj_wishlist_custom_inline_styles() {
			$styles = '<style type="text/css">
			.wcj_wishlist_like_icon::before{
				background-color:' . esc_attr( wcj_get_option( 'wcj_add_wishlist_icon_color', '#000000' ) ) . '
			}
			.wcj_wishlist_like_icon.wcj_wishlist_adeed::before{
				background-color:' . esc_attr( wcj_get_option( 'wcj_added_wishlist_icon_color', '#f46c5e' ) ) . '
			}
		</style>';

			echo wp_kses_post( $styles );
		}

		/**
		 * Wcj_wishlist_enqueue_scripts.
		 *
		 * Registers wishlist assets globally (using self-hosted SVG heart mask, no FontAwesome CDN)
		 * and enqueues only on shop/product/wishlist pages (or via render callback/filter).
		 *
		 * @version 10.2.0
		 */
		public function wcj_wishlist_enqueue_scripts() {
			wp_register_style( 'wcj-wishlist-style', wcj_plugin_url() . '/includes/css/wcj-wishlist-style.css', array(), w_c_j()->version );
			wp_register_script( 'wcj-wishlist-script', wcj_plugin_url() . '/includes/js/wcj-wishlist-script.js', array( 'jquery' ), w_c_j()->version, true );

			if ( is_user_logged_in() ) {
				$logged_user_id = get_current_user_id();
			} else {
				$logged_user_id = 0;
			}

			$wcj_wishlist_page_url       = get_option( 'wcj_wishlist_page_url', '' );
			$wcj_wishlist_msg_fadeinout  = get_option( 'wcj_wishlist_enabled_msg_fadeinout', 'yes' );
			$wcj_added_to_wishlist_msg   = __( 'Added to wishlist', 'woocommerce-jetpack' );
			$wcj_already_to_wishlist_msg = __( 'Removed from wishlist', 'woocommerce-jetpack' );
			$wcj_wishlist_url            = $wcj_wishlist_page_url;
			$wcj_wishlist_url_text       = __( 'Browse wishlist', 'woocommerce-jetpack' );
			$wishlist_page_table_msg     = __( 'No products added to the wishlist', 'woocommerce-jetpack' );

			wp_localize_script(
				'wcj-wishlist-script',
				'ajax_object_wishlist',
				array(
					'ajax_url'                    => admin_url( 'admin-ajax.php' ),
					'logged_user_id'              => $logged_user_id,
					'wcj_added_to_wishlist_msg'   => $wcj_added_to_wishlist_msg,
					'wcj_already_to_wishlist_msg' => $wcj_already_to_wishlist_msg,
					'wcj_wishlist_url'            => $wcj_wishlist_url,
					'wcj_wishlist_url_text'       => $wcj_wishlist_url_text,
					'wishlist_page_table_msg'     => $wishlist_page_table_msg,
					'wcj_wishlist_msg_fadeinout'  => $wcj_wishlist_msg_fadeinout,
					'wishlist_wpnonce'            => wp_create_nonce( 'wcj-wishlist' ),
				)
			);

			$is_wishlist_page = false;
			if ( '' !== $wcj_wishlist_page_url && function_exists( 'get_permalink' ) ) {
				$current_url      = trailingslashit( (string) get_permalink() );
				$is_wishlist_page = ( '' !== $current_url && trailingslashit( (string) $wcj_wishlist_page_url ) === $current_url );
			}
			$should_enqueue = ( function_exists( 'is_product' ) && is_product() )
				|| ( function_exists( 'is_shop' ) && is_shop() )
				|| ( function_exists( 'is_product_taxonomy' ) && is_product_taxonomy() )
				|| $is_wishlist_page;

			if ( apply_filters( 'wcj_wishlist_enqueue_assets', $should_enqueue ) ) {
				wp_enqueue_style( 'wcj-wishlist-style' );
				wp_enqueue_script( 'wcj-wishlist-script' );
			}
		}

		/**
		 * Wcj_add_single_wishlist_btn.
		 *
		 * @version 1.0.0
		 */
		public function wcj_add_single_wishlist_btn() {
			global $product;
			wp_enqueue_style( 'wcj-wishlist-style' );
			wp_enqueue_script( 'wcj-wishlist-script' );
			$product_id             = $product->get_id();
			$wcj_wishlist_btn_style = get_option( 'wcj_wishlist_style_single', 'text' );
			$styleposition          = get_option( 'wcj_wishlist_hook_single', 'woocommerce_after_add_to_cart_button' );

			?>
		<div class="wcj_wishlist_btn wcj_wishlist_btn_single" data-styleposition="<?php echo wp_kses_post( $styleposition ); ?>" style="
			<?php
			if ( 'woocommerce_product_thumbnails' === $styleposition ) {
				echo 'margin-top: 10px !important;'; }
			?>
		">
			<?php
			if ( 'button_icon' === $wcj_wishlist_btn_style ) {
				?>
						<button data-product_id="<?php echo wp_kses_post( $product_id ); ?>" class="button wcj_ajax_add_to_wishlist wcj_wishlist_general_loader wcj_wishlist_like_button_icon_main">
							<span class="wcj_wishlist_like_icon 
							<?php
							if ( 1 === $this->wcj_check_wishlist( $product_id ) ) {
								echo 'wcj_wishlist_adeed'; }
							?>
							"> <?php echo wp_kses_post( get_option( 'wcj_wishlist_title_single', 'Add to wishlist' ) ); ?> </span>
						</button>
					<?php
			} elseif ( 'button' === $wcj_wishlist_btn_style ) {

				?>
						<button data-product_id="<?php echo wp_kses_post( $product_id ); ?>" class="button wcj_ajax_add_to_wishlist wcj_wishlist_general_loader">
							<span> <?php echo wp_kses_post( get_option( 'wcj_wishlist_title_single', 'Add to wishlist' ) ); ?> </span>
						</button>
				<?php

			} elseif ( 'text' === $wcj_wishlist_btn_style ) {
				?>
						<a href="#" data-product_id="<?php echo wp_kses_post( $product_id ); ?>" class="wcj_ajax_add_to_wishlist wcj_wishlist_general_loader">
							<span> <?php echo wp_kses_post( get_option( 'wcj_wishlist_title_single', 'Add to wishlist' ) ); ?> </span>
						</a>
				<?php
			} elseif ( 'icon' === $wcj_wishlist_btn_style ) {
				if ( 'woocommerce_product_thumbnails' === $styleposition ) {
					?>
						<a href="#" data-product_id="<?php echo wp_kses_post( $product_id ); ?>" class="wcj_ajax_add_to_wishlist wcj_wishlist_general_loader wcj_wishlist_like_icon_main">
							<span class="wcj_wishlist_like_icon 
							<?php
							if ( 1 === $this->wcj_check_wishlist( $product_id ) ) {
								echo 'wcj_wishlist_adeed'; }
							?>
							"></span>
						</a>
						<?php
				} else {
					?>
						<button data-product_id="<?php echo wp_kses_post( $product_id ); ?>" class="button wcj_ajax_add_to_wishlist wcj_wishlist_like_button_icon_main wcj_wishlist_general_loader">
							<span class="wcj_wishlist_like_icon 
							<?php
							if ( $this->wcj_check_wishlist( $product_id ) === 1 ) {
								echo 'wcj_wishlist_adeed'; }
							?>
							"> </span>
						</button>
					<?php
				}
			}
			?>
		</div>
			<?php
		}

		/**
		 * Wcj_ajax_add_to_wishlist.
		 *
		 * @version 1.0.0
		 */
		public function wcj_ajax_add_to_wishlist() {
			$wpnonce = isset( $_REQUEST['wishlist_wpnonce'] ) ? wp_verify_nonce( sanitize_key( $_REQUEST['wishlist_wpnonce'] ), 'wcj-wishlist' ) : false;
			if ( ! $wpnonce ) {
				die();
			}
			$product_id = isset( $_POST['product_id'] ) ? sanitize_text_field( wp_unslash( $_POST['product_id'] ) ) : '0';
			$added      = 0;
			if ( is_user_logged_in() ) {
				$current_user          = wp_get_current_user();
				$current_user_wishlist = get_user_meta( $current_user->ID, 'wcj_wishlist', true );

				if ( '' !== $current_user_wishlist ) {
					$current_user_wishlist_arr = explode( ',', $current_user_wishlist );
					if ( ! in_array( $product_id, $current_user_wishlist_arr, true ) ) {
						array_push( $current_user_wishlist_arr, $product_id );
						$current_user_wishlist_str = implode( ',', $current_user_wishlist_arr );
						update_user_meta( $current_user->ID, 'wcj_wishlist', $current_user_wishlist_str );
						$added = 1;
					}
				} else {
					update_user_meta( $current_user->ID, 'wcj_wishlist', $product_id );
					$added = 1;
				}
			}

			$wcj_wishlist_page_url    = get_option( 'wcj_wishlist_page_url', '' );
			$response_data['success'] = 1;

			if ( 1 === $added ) {
				$response_data['messages'] = __( 'Added to wishlist', 'woocommerce-jetpack' );
				$response_data['added']    = 1;
			} else {
				$response_data['messages'] = __( 'Removed from wishlist', 'woocommerce-jetpack' );
				$response_data['added']    = 0;
				$this->wcj_remove_from_wishlist( $product_id );
			}

			$response_data['wishlist_url'] = $wcj_wishlist_page_url;
			$response_data['url_text']     = __( 'Browse wishlist', 'woocommerce-jetpack' );

			echo wp_json_encode( $response_data );

			die();
		}

		/**
		 * Wcj_check_wishlist.
		 *
		 * @version 1.0.0
		 * @param int $product_id Get shortcode ID.
		 */
		public function wcj_check_wishlist( $product_id = 0 ) {

			$return = 0;

			if ( is_user_logged_in() ) {
				$current_user          = wp_get_current_user();
				$current_user_wishlist = get_user_meta( $current_user->ID, 'wcj_wishlist', true );

				if ( '' !== $current_user_wishlist ) {
					$current_user_wishlist_arr = explode( ',', $current_user_wishlist );
					if ( in_array( (string) $product_id, $current_user_wishlist_arr, true ) ) {
						$return = 1;
					}
				}
			}

			return $return;
		}


		/**
		 * Wcj_ajax_remove_from_wishlist.
		 *
		 * @version 1.0.0
		 */
		public function wcj_ajax_remove_from_wishlist() {
			$wpnonce = isset( $_REQUEST['wishlist_wpnonce'] ) ? wp_verify_nonce( sanitize_key( $_REQUEST['wishlist_wpnonce'] ), 'wcj-wishlist' ) : false;
			if ( ! $wpnonce ) {
				die();
			}
			$product_id = isset( $_POST['product_id'] ) ? sanitize_text_field( wp_unslash( $_POST['product_id'] ) ) : '0';
			$removed    = $this->wcj_remove_from_wishlist( $product_id );

			$response_data['success'] = 1;
			$response_data['removed'] = $removed;

			echo wp_json_encode( $response_data );
			die();
		}

		/**
		 * Wcj_remove_from_wishlist.
		 *
		 * @version 1.0.0
		 * @param int $product_id Get shortcode ID.
		 */
		public function wcj_remove_from_wishlist( $product_id ) {
			$removed = 0;
			if ( '' === $product_id ) {
				return 0;
			}

			if ( is_user_logged_in() ) {
				$current_user          = wp_get_current_user();
				$current_user_wishlist = get_user_meta( $current_user->ID, 'wcj_wishlist', true );

				if ( '' !== $current_user_wishlist ) {
					$current_user_wishlist_arr = explode( ',', $current_user_wishlist );
					$key                       = array_search( $product_id, $current_user_wishlist_arr, true );
					if ( false !== $key ) {
						unset( $current_user_wishlist_arr[ $key ] );
						$current_user_wishlist_str = implode( ',', $current_user_wishlist_arr );
						update_user_meta( $current_user->ID, 'wcj_wishlist', $current_user_wishlist_str );
						$removed = 1;
					} else {
						$removed = 0;
					}
				}
			}

			return $removed;
		}

		/**
		 * Wcj_ajax_add_to_cart_wishlist_pro.
		 *
		 * @version 1.0.0
		 */
		public function wcj_ajax_add_to_cart_wishlist_pro() {
			$response_data = array(
				'success'              => 0,
				'removed'              => 0,
				'remove_from_wishlist' => false,
				'messages'             => '',
			);
			$wpnonce       = isset( $_REQUEST['wishlist_wpnonce'] ) && is_scalar( $_REQUEST['wishlist_wpnonce'] ) ? wp_verify_nonce( sanitize_key( $_REQUEST['wishlist_wpnonce'] ), 'wcj-wishlist' ) : false;
			if ( ! $wpnonce ) {
				wp_send_json( $response_data, 403 );
			}
			$product_id = isset( $_POST['product_id'] ) && is_scalar( $_POST['product_id'] ) ? sanitize_text_field( wp_unslash( $_POST['product_id'] ) ) : '0';
			$product    = ctype_digit( (string) $product_id ) ? wc_get_product( $product_id ) : false;
			if ( ! $product || ! WC()->cart ) {
				wp_send_json( $response_data );
			}

			$product_added_to_cart = false;
			$passed_validation     = false;
			$quantity              = 1;
			$remove_on_add         = 'yes' === wcj_get_option( 'wcj_wishlist_remove_on_add_to_cart', 'yes' );
			$add_to_cart_handler   = apply_filters( 'woocommerce_add_to_cart_handler', $product->get_type(), $product );
			if ( 'simple' === $add_to_cart_handler ) {
				$passed_validation = apply_filters( 'woocommerce_add_to_cart_validation', true, $product_id, $quantity );
				if ( $passed_validation && WC()->cart->add_to_cart( $product_id, $quantity ) ) {
					wc_add_notice( $this->get_add_to_cart_message( $quantity, $product->get_title() ), 'success' );
					$product_added_to_cart = true;
					if ( $remove_on_add ) {
						$response_data['removed'] = $this->wcj_remove_from_wishlist( $product_id );
					}
				}
				WC()->cart->maybe_set_cart_cookies();
				ob_start();
				wc_print_notices();
				$response_data['messages'] = ob_get_clean();
			}
			if ( $passed_validation && $product_added_to_cart ) {
				$response_data['success']              = 1;
				$response_data['remove_from_wishlist'] = $remove_on_add;
				do_action( 'woocommerce_ajax_added_to_cart', $product_id );
			}
			wp_send_json( $response_data );
		}

		/**
		 * Get_add_to_cart_message
		 *
		 * @version 1.0.0
		 * @since  1.0.0
		 * @param int | string $quantity Get product Quantity.
		 * @param string       $product_title Get shortcode Title.
		 */
		private function get_add_to_cart_message( $quantity, $product_title ) {

			$product_title = '&quot;' . $product_title;

			if ( $quantity > 1 ) {
				$product_title = $quantity . ' &times; ' . $product_title;
			}
			/* translators: %s: cart message*/
			return sprintf( __( '%s&quot; product added to cart successfully.', 'woocommerce-jetpack' ), $product_title );
		}

		/**
		 * Wcj_wishlist.
		 *
		 * @version 1.0.0
		 * @param array $atts Get shortcode Attributes.
		 */
		public function wcj_wishlist( $atts ) {
			wp_enqueue_style( 'wcj-wishlist-style' );
			wp_enqueue_script( 'wcj-wishlist-script' );
			$wcj_wishlist  = '<div class="wcj_wishlist_page"><div class="wcj_wishlist_page_notice"></div>';
			$wcj_wishlist .= '<table class="wcj_wishlist_table">
            <tr>
            	<thead>
	            	<th class="wcj_wt_remove_product"></th>
	            	<th class="wcj_wt_product_img"></th>
	                <th class="wcj_wt_product_name">' . esc_html__( 'Name', 'woocommerce-jetpack' ) . '</th>
	                <th class="wcj_wt_product_price">' . esc_html__( 'Price', 'woocommerce-jetpack' ) . '</th>
	                <th class="wcj_wt_product_stock">' . esc_html__( 'Stock', 'woocommerce-jetpack' ) . '</th>
	                <th class="wcj_wt_product_cart"></th>
	            </thead>
            </tr>';

			if ( is_user_logged_in() ) {
				$current_user          = wp_get_current_user();
				$current_user_wishlist = get_user_meta( $current_user->ID, 'wcj_wishlist', true );
				if ( '' !== $current_user_wishlist ) {

					$current_user_wishlist_arr = explode( ',', $current_user_wishlist );

					foreach ( $current_user_wishlist_arr as $id ) {
						$product = wc_get_product( $id );
						if ( $product ) {
							$product_type = $product->get_type();
							$id           = $product->get_id();

							if ( ! $product->managing_stock() && ! $product->is_in_stock() ) {
								$stock_status_lable = __( 'Out Of Stock', 'woocommerce-jetpack' );
								$stock_status       = '<td style="color:red"> ' . $stock_status_lable . '  </td>';
							} else {
								$stock_status_lable = __( 'In Stock', 'woocommerce-jetpack' );
								$stock_status       = '<td style="color:green"> ' . $stock_status_lable . '  </td>';
							}

							if ( 'simple' === $product_type ) {
								$add_to_cart      = __( 'Add to cart', 'woocommerce-jetpack' );
								$add_to_cart_link = '<a class="wcj_ajax_add_to_cart_wishlist_pro wcj_wishlist_general_loader" href="#" data-product_id="' . $id . '"> <span> ' . $add_to_cart . ' </span> </a>';
							} else {
								$add_to_cart      = __( 'Select options', 'woocommerce-jetpack' );
								$add_to_cart_link = '<a class="" href="' . get_permalink( $id ) . '" data-product_id="' . $id . '"> <span> ' . $add_to_cart . ' </span> </a>';
							}

							$product_img = wp_get_attachment_url( $product->get_image_id() );
							if ( '' === $product_img ) {
								$product_img = wc_placeholder_img_src();
							}

							$wcj_wishlist .= '<tr>
								<td> 
									<a href="#" class="wcj_ajax_remove_from_wishlist wcj_wishlist_general_loader" data-product_id="' . $id . '" aria-label="' . esc_attr__( 'Remove', 'woocommerce-jetpack' ) . '"><span aria-hidden="true">&times;</span></a>
								</td>
								<td> <a href="' . get_permalink( $id ) . '"> <img width="50" height="50" src="' . $product_img . '" /> </a> </td>
								<td> <a href="' . get_permalink( $id ) . '" data-product_id="' . $id . '"> ' . $product->get_title() . ' </a> </td>
								<td> ' . $product->get_price_html() . '  </td>
								' . $stock_status . '
								<td> ' . $add_to_cart_link . ' </td>
							</tr>';
						}
					}
				} else {
					$wcj_wishlist .= '<tr><td colspan="6" style="text-align: center;">' . esc_html__( 'No products added to the wishlist', 'woocommerce-jetpack' ) . '</td><tr>';
				}
			} else {
				$wcj_wishlist .= '<tbody id="wcj_wishlist_table_products" class="wcj_wishlist_table_products">';
			}

			$wcj_wishlist .= '</table></div>';

			return $wcj_wishlist; // phpcs:ignore
		}

		/**
		 * Wcj_wishlist_table_products.
		 *
		 * @version 1.0.0
		 */
		public function wcj_wishlist_table_products() {
			$wpnonce = isset( $_REQUEST['wishlist_wpnonce'] ) ? wp_verify_nonce( sanitize_key( $_REQUEST['wishlist_wpnonce'] ), 'wcj-wishlist' ) : false;
			if ( ! $wpnonce ) {
				die();
			}
			$wcj_guest_wishlist_str = isset( $_POST['wcj_guest_wishlist_str'] ) ? sanitize_text_field( wp_unslash( $_POST['wcj_guest_wishlist_str'] ) ) : '';
			$guest_wishlist_html    = '';

			if ( '' !== $wcj_guest_wishlist_str ) {
				$wcj_guest_wishlist_str_arr = explode( ',', $wcj_guest_wishlist_str );
				foreach ( $wcj_guest_wishlist_str_arr as $id ) {
					$product = wc_get_product( $id );
					if ( $product ) {
						$product_type = $product->get_type();
						$id           = $product->get_id();

						if ( ! $product->managing_stock() && ! $product->is_in_stock() ) {
							$stock_status_lable = __( 'Out Of Stock', 'woocommerce-jetpack' );
							$stock_status       = '<td style="color:red"> ' . $stock_status_lable . '  </td>';
						} else {
							$stock_status_lable = __( 'In Stock', 'woocommerce-jetpack' );
							$stock_status       = '<td style="color:green"> ' . $stock_status_lable . '  </td>';
						}

						if ( 'simple' === $product_type ) {
							$add_to_cart      = __( 'Add to cart', 'woocommerce-jetpack' );
							$add_to_cart_link = '<a class="wcj_ajax_add_to_cart_wishlist_pro wcj_wishlist_general_loader" href="#" data-product_id="' . $id . '"> <span> ' . $add_to_cart . ' </span> </a>';
						} else {
							$add_to_cart      = __( 'Select options', 'woocommerce-jetpack' );
							$add_to_cart_link = '<a class="" href="' . get_permalink( $id ) . '" data-product_id="' . $id . '"> <span> ' . $add_to_cart . ' </span> </a>';
						}

						$product_img = wp_get_attachment_url( $product->get_image_id() );
						if ( '' === $product_img ) {
							$product_img = wc_placeholder_img_src();
						}

						$guest_wishlist_html .= '<tr>
						<td> 
							<a href="#" class="wcj_ajax_remove_from_wishlist wcj_wishlist_general_loader" data-product_id="' . $id . '" aria-label="' . esc_attr__( 'Remove', 'woocommerce-jetpack' ) . '"><span aria-hidden="true">&times;</span></a>
						</td>
						<td> <a href="' . get_permalink( $id ) . '"> <img width="50" height="50" src="' . $product_img . '" /> </a> </td>
						<td> <a href="' . get_permalink( $id ) . '" data-product_id="' . $id . '"> ' . $product->get_title() . ' </a> </td>
						<td> ' . $product->get_price_html() . '  </td>
						' . $stock_status . '
						<td> ' . $add_to_cart_link . ' </td>
					</tr>';
					}
				}
			} else {
				$guest_wishlist_html .= '<tr><td colspan="6" style="text-align: center;">' . esc_html__( 'No products added to the wishlist', 'woocommerce-jetpack' ) . '</td><tr>';
			}

			$response_data['guest_wishlist_html'] = $guest_wishlist_html;
			echo wp_json_encode( $response_data );
			die();
		}
	}

endif;

return new WCJ_Wishlist();
