<?php
/**
 * Booster Elite for WooCommerce - Module - Cart Abandonment
 *
 * @version 7.2.7
 * @author  Pluggabl LLC.
 * @package Booster_Elite_For_WooCommerce/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

if ( ! class_exists( 'WCJ_Cart_Abandonment' ) ) :

	/**
	 * WCJ_Cart_Abandonment.
	 *
	 * @version 7.2.1
	 */
	class WCJ_Cart_Abandonment extends WCJ_Module {

		/**
		 * Database schema version for Cart Abandonment tables.
		 */
		const DB_VERSION = '1.0.0';

		/**
		 * Option storing the verified per-site DB schema version.
		 */
		const DB_VERSION_OPTION = 'wcj_cart_abandonment_db_version';

		/**
		 * Constructor.
		 *
		 * @version 10.2.0
		 */
		public function __construct() {

			$this->id         = 'cart_abandonment';
			$this->short_desc = 'Cart Abandonment';
			wcj_init_presentation(
				function () {
					$this->short_desc = __( 'Cart Abandonment', 'woocommerce-jetpack' );
				}
			);
			$this->desc = 'Stop Cart Abandonments and Recover Your Lost Amount!';
			wcj_init_presentation(
				function () {
					$this->desc = __( 'Stop Cart Abandonments and Recover Your Lost Amount!', 'woocommerce-jetpack' );
				}
			);
			$this->desc_pro = 'Stop Cart Abandonments and Recover Your Lost Amount!';
			wcj_init_presentation(
				function () {
					$this->desc_pro = __( 'Stop Cart Abandonments and Recover Your Lost Amount!', 'woocommerce-jetpack' );
				}
			);
			$this->link_slug = 'woocommerce-cart-abandonment';
			parent::__construct();
			$this->add_tools(
				array(
					'cart_abandonment' => array(
						'title' => 'Cart Abandonment Report',
						'desc'  => 'Cart Abandonment Report.',
					),
				)
			);
			wcj_init_presentation(
				function () {
					$this->tools_array = array(
						'cart_abandonment' => array(
							'title' => __( 'Cart Abandonment Report', 'woocommerce-jetpack' ),
							'desc'  => __( 'Cart Abandonment Report.', 'woocommerce-jetpack' ),
						),
					);
				}
			);

			// Create required tables.
			register_activation_hook( WCJ_FREE_PLUGIN_FILE, array( $this, 'wcj_cart_abandonment_required_tables' ) );
			add_action( 'plugins_loaded', array( $this, 'myplugin_update_db_check' ), PHP_INT_MAX );
			add_action( 'upgrader_process_complete', array( $this, 'wcj_ca_upgrader_process_completed' ), 10, 2 );

			if ( $this->is_enabled() ) {

				add_action( 'admin_enqueue_scripts', array( $this, 'load_admin_cart_abandonment_script' ), 20 );

				// delete / recover abandonment data (Classic + Blocks Store API).
				add_action( 'woocommerce_new_order', array( $this, 'wcj_change_abandonment_data_status' ) );
				add_action( 'woocommerce_thankyou', array( $this, 'wcj_change_abandonment_data_status' ) );
				add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'wcj_change_abandonment_data_status' ) );

				// Restore cart data.
				add_filter( 'wp', array( $this, 'wcj_restore_cart_data' ), 10 );

				// schedules cron.
				add_filter( 'cron_schedules', array( $this, 'wcj_cart_abandonment_update_order_status_action' ) );

				if ( is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
					add_action( 'init', array( $this, 'maybe_schedule_cron' ) );
				}
				add_action( 'wcj_version_updated', array( $this, 'maybe_schedule_cron' ) );

				add_action( 'wcj_cart_abandonment_update_order_status_action', array( $this, 'wcj_cart_abandonment_email_schedules' ) );

				if ( wcj_is_frontend() ) {

					add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_wcj_cart_abandonment_scripts' ) );

					// save abandonment data.
					add_action( 'wp_ajax_wcj_save_cart_abandonment_data', array( $this, 'wcj_save_cart_abandonment_data' ) );
					add_action( 'wp_ajax_nopriv_wcj_save_cart_abandonment_data', array( $this, 'wcj_save_cart_abandonment_data' ) );
				}
			}
		}

		/**
		 * Ensure Cart Abandonment cron is scheduled once without touching storefront traffic.
		 *
		 * @version 10.2.0
		 * @since   10.2.0
		 */
		public function maybe_schedule_cron() {
			if ( ! wp_next_scheduled( 'wcj_cart_abandonment_update_order_status_action' ) ) {
				wp_schedule_event( time(), 'every_fifteen_minutes', 'wcj_cart_abandonment_update_order_status_action' );
			}
		}

		/**
		 * Get or initialize the upgrade cutoff timestamp so pre-10.2.0 historical carts are not mass-emailed.
		 *
		 * @version 10.2.0
		 * @since   10.2.0
		 * @return string MySQL datetime in site local time.
		 */
		public function get_extended_window_since() {
			$since = get_option( 'wcj_ca_extended_window_since', '' );
			if ( ! is_string( $since ) || '' === $since ) {
				$since = current_time( 'Y-m-d H:i:s' );
				update_option( 'wcj_ca_extended_window_since', $since, false );
			}
			return $since;
		}

		/**
		 * Wcj_cart_abandonment_mail_schedule_data.
		 *
		 * Uses site-local time with a bounded multi-day lookback window (fixing 'day' triggers
		 * and UTC midnight cutoffs) while respecting the post-upgrade cutoff and 1-email/cart/run guard.
		 *
		 * @version 10.2.0
		 * @param string             $email_trigger_time Optional email trigger time (e.g. '+30 minute', '+1 day').
		 * @param int                $template_id        Optional template id for email.
		 * @param array<string,bool> $sent_session_ids   Session IDs already emailed during this cron run.
		 * @return array<int, array<string, mixed>>
		 */
		public function wcj_cart_abandonment_mail_schedule_data( $email_trigger_time = '+30 minutes', $template_id = 1, $sent_session_ids = array() ) {

			global $wpdb;
			$wcj_cart_abandonment_data = $wpdb->prefix . 'wcj_cart_abandonment_data';
			$wcj_cart_email_tbl        = $wpdb->prefix . 'wcj_abandonment_email_history';

			$now_ts           = (int) current_time( 'timestamp' );
			$lookback_days    = max( 1, (int) apply_filters( 'wcj_cart_abandonment_lookback_days', 30 ) );
			$lookback_start   = gmdate( 'Y-m-d H:i:s', $now_ts - ( $lookback_days * DAY_IN_SECONDS ) );
			$today_start      = gmdate( 'Y-m-d 00:00:00', $now_ts );
			$extended_since   = $this->get_extended_window_since();
			$effective_cutoff = ( $extended_since > $lookback_start ) ? $extended_since : $lookback_start;
			if ( $today_start < $effective_cutoff ) {
				$effective_cutoff = $today_start;
			}

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$data          = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$wcj_cart_abandonment_data} WHERE `order_status` != %s AND `time` >= %s ORDER BY `time` ASC",
					'recovered',
					$effective_cutoff
				),
				ARRAY_A
			);
			$schedule_data = array();
			if ( $data ) {
				foreach ( $data as $value ) {
					$sid = isset( $value['session_id'] ) ? (string) $value['session_id'] : '';
					if ( '' === $sid || isset( $sent_session_ids[ $sid ] ) ) {
						continue;
					}
					$already_sent = $wpdb->get_var(
						$wpdb->prepare( "SELECT id FROM {$wcj_cart_email_tbl} WHERE `session_id` = %s AND `template_id` = %d LIMIT 1", $sid, $template_id )
					);
					if ( empty( $already_sent ) ) {
						$cart_ts = strtotime( (string) $value['time'] );
						if ( false === $cart_ts ) {
							continue;
						}
						$trigger_ts = strtotime( (string) $email_trigger_time, $cart_ts );
						if ( false !== $trigger_ts && $now_ts >= $trigger_ts ) {
							$schedule_data[] = $value;
						}
					}
				}
			}
			// phpcs:enable

			return $schedule_data;
		}

		/**
		 * Load_admin_cart_abandonment_script.
		 *
		 * @version 10.2.0
		 */
		public function load_admin_cart_abandonment_script() {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin screen check.
			$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
			if ( 0 !== strpos( $page, 'wcj-' ) ) {
				return;
			}
			// Styles.
			wp_enqueue_style( 'wcj-cart-abandonment-css', wcj_plugin_url() . '/includes/css/wcj-cart-abandonment.css', array(), w_c_j()->version );
		}

		/**
		 * Create_cart_abandonment_tool.
		 *
		 * @version 7.2.1
		 */
		public function create_cart_abandonment_tool() {
			$view_detail = filter_input( INPUT_GET, 'view_detail', FILTER_UNSAFE_RAW );
			if ( $view_detail ) {
				require_once 'cart-abandonment/wcj-cart-abandonment-orders-detail.php';
			} else {
				require_once 'cart-abandonment/wcj-cart-abandonment-orders-report.php';
			}
		}

		/**
		 * Enqueue_wcj_cart_abandonment_scripts.
		 *
		 * @version 7.2.1
		 */
		public function enqueue_wcj_cart_abandonment_scripts() {

			if ( is_checkout() ) {
				$user_roles = wcj_get_option( 'wcj_cart_abandonment_disable_user_role', array() );
				if ( ! is_array( $user_roles ) ) {
					$user_roles = array();
				}
				if ( empty( $user_roles ) || ! in_array( wcj_get_current_user_first_role(), $user_roles, true ) ) {
					wp_enqueue_script( 'wcj-cart-abandonment-js', wcj_plugin_url() . '/includes/js/wcj-cart-abandonment.js', array( 'jquery' ), w_c_j()->version, true );
					wp_localize_script(
						'wcj-cart-abandonment-js',
						'ajax_object',
						array(
							'ajax_url'     => admin_url( 'admin-ajax.php' ),
							'post_id'      => get_the_ID(),
							'wcj_ca_nonce' => wp_create_nonce( 'wcj_ca_capture' ),
						)
					);
				}
			}
		}

		/**
		 * Wcj_cart_get_report_by_type.
		 *
		 * @version 6.0.1
		 * @param string $from_date optional | from date for filter data by start date.
		 * @param string $to_date optional | to date for filter data by end date.
		 * @param string $type optional | type of the cart.
		 */
		public function wcj_cart_get_report_by_type( $from_date, $to_date, $type = 'normal' ) {
			global $wpdb;
			$wcj_cart_abandonment_data = $wpdb->prefix . 'wcj_cart_abandonment_data';

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$data = $wpdb->get_row(
				$wpdb->prepare( "SELECT  SUM(`cart_total`) as amount, count('*') as no_of_orders  FROM {$wcj_cart_abandonment_data} WHERE `order_status` = %s AND DATE(`time`) >= %s AND DATE(`time`) <= %s  ", $type, $from_date, $to_date ),
				ARRAY_A
			);
			// phpcs:enable
			return $data;
		}

		/**
		 * Wcj_percentage_of_recovered.
		 *
		 * @version 6.0.1
		 * @param string $from_date contains from date for filter record.
		 * @param string $to_date contains to date for filter record.
		 */
		public function wcj_percentage_of_recovered( $from_date, $to_date ) {
			$normal          = $this->wcj_cart_get_report_by_type( $from_date, $to_date, 'normal' );
			$recovered       = $this->wcj_cart_get_report_by_type( $from_date, $to_date, 'recovered' );
			$lost            = $this->wcj_cart_get_report_by_type( $from_date, $to_date, 'lost' );
			$conversion_rate = 0;
			$total           = ( $normal['no_of_orders'] + $recovered['no_of_orders'] + $lost['no_of_orders'] );
			if ( $total ) {
				$conversion_rate = ( $recovered['no_of_orders'] / $total ) * 100;
			}
			$conversion_rate = number_format_i18n( $conversion_rate, 2 );
			return $conversion_rate;
		}

		/**
		 * Wcj_save_cart_abandonment_data.
		 *
		 * Supports both Classic checkout nonce and dedicated wcj_ca_capture nonce (Checkout Block),
		 * sanitizes all fields strictly, rate-limits capture per IP/email, and self-heals missing tables.
		 *
		 * @version 10.2.0
		 */
		public function wcj_save_cart_abandonment_data() {
			$classic_nonce = isset( $_POST['wpnonce'] ) && is_scalar( $_POST['wpnonce'] ) ? wp_verify_nonce( sanitize_key( wp_unslash( (string) $_POST['wpnonce'] ) ), 'woocommerce-process_checkout' ) : false;
			$ca_nonce_raw  = isset( $_POST['wcj_ca_nonce'] ) && is_scalar( $_POST['wcj_ca_nonce'] ) ? sanitize_key( wp_unslash( (string) $_POST['wcj_ca_nonce'] ) ) : ( isset( $_POST['wpnonce'] ) && is_scalar( $_POST['wpnonce'] ) ? sanitize_key( wp_unslash( (string) $_POST['wpnonce'] ) ) : '' );
			$ca_nonce      = '' !== $ca_nonce_raw ? wp_verify_nonce( $ca_nonce_raw, 'wcj_ca_capture' ) : false;

			if ( ! $classic_nonce && ! $ca_nonce ) {
				wp_send_json_error( array( 'message' => __( 'Security check failed.', 'woocommerce-jetpack' ) ), 403 );
			}

			if ( ! isset( $_POST['billing_email'] ) || ! is_scalar( $_POST['billing_email'] ) ) {
				wp_send_json_error( array( 'message' => __( 'Invalid email.', 'woocommerce-jetpack' ) ), 400 );
			}

			$billing_email = sanitize_email( wp_unslash( (string) $_POST['billing_email'] ) );
			if ( '' === $billing_email || strlen( $billing_email ) > 100 || ! is_email( $billing_email ) ) {
				wp_send_json_error( array( 'message' => __( 'Invalid email.', 'woocommerce-jetpack' ) ), 400 );
			}

			// Respect excluded user roles server-side as well as client-side.
			$user_roles = wcj_get_option( 'wcj_cart_abandonment_disable_user_role', array() );
			if ( is_array( $user_roles ) && ! empty( $user_roles ) && in_array( wcj_get_current_user_first_role(), $user_roles, true ) ) {
				wp_send_json_success();
			}

			// Rate-limit anonymous capture writes: per-(IP, email) burst limit + per-IP-only limit + per-session email cap.
			$remote_ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) ) : '';
			$rate_key  = 'wcj_ca_rl_' . md5( $remote_ip . '|' . strtolower( $billing_email ) );
			$rate_hits = (int) get_transient( $rate_key );
			if ( $rate_hits >= (int) apply_filters( 'wcj_cart_abandonment_capture_rate_limit', 15 ) ) {
				wp_send_json_error( array( 'message' => __( 'Too many requests.', 'woocommerce-jetpack' ) ), 429 );
			}
			set_transient( $rate_key, $rate_hits + 1, MINUTE_IN_SECONDS );

			$ip_rate_key  = 'wcj_ca_ip_rl_' . md5( $remote_ip );
			$ip_rate_hits = (int) get_transient( $ip_rate_key );
			if ( $ip_rate_hits >= (int) apply_filters( 'wcj_cart_abandonment_capture_ip_rate_limit', 20 ) ) {
				wp_send_json_error( array( 'message' => __( 'Too many requests.', 'woocommerce-jetpack' ) ), 429 );
			}
			set_transient( $ip_rate_key, $ip_rate_hits + 1, 10 * MINUTE_IN_SECONDS );

			if ( ! function_exists( 'WC' ) || ! WC()->cart || ! WC()->session ) {
				wp_send_json_error( array( 'message' => __( 'Cart session unavailable.', 'woocommerce-jetpack' ) ), 400 );
			}

			$session_emails = WC()->session->get( 'wcj_ca_capture_emails', array() );
			if ( ! is_array( $session_emails ) ) {
				$session_emails = array();
			}
			$email_lc = strtolower( $billing_email );
			if ( ! in_array( $email_lc, $session_emails, true ) ) {
				if ( count( $session_emails ) >= (int) apply_filters( 'wcj_cart_abandonment_capture_session_email_limit', 5 ) ) {
					wp_send_json_error( array( 'message' => __( 'Too many requests.', 'woocommerce-jetpack' ) ), 429 );
				}
				$session_emails[] = $email_lc;
				WC()->session->set( 'wcj_ca_capture_emails', $session_emails );
			}

			global $wpdb;
			$cart_abandonment_table = $wpdb->prefix . 'wcj_cart_abandonment_data';

			$session_id           = WC()->session->get( 'wcj_ca_session_id' );
			$session_chekout_data = null;

			if ( is_string( $session_id ) && '' !== $session_id ) {
				$session_chekout_data = $this->get_checkout_deta( $session_id );
			} else {
				$session_chekout_data = $this->get_checkout_deta_by_email( $billing_email );
				if ( $session_chekout_data ) {
					$session_id = $session_chekout_data->session_id;
					WC()->session->set( 'wcj_ca_session_id', $session_id );
				} else {
					$session_id = md5( uniqid( (string) wp_rand(), true ) );
				}
			}

			$checkout_data = $this->get_checkout_data_for_cart_abandonment( $_POST );
			if ( empty( $checkout_data ) ) {
				wp_send_json_error( array( 'message' => __( 'Cart data unavailable.', 'woocommerce-jetpack' ) ), 400 );
			}

			if ( isset( $session_chekout_data ) && 'completed' === $session_chekout_data->order_status ) {
				WC()->session->__unset( 'wcj_ca_session_id' );
				$session_id           = md5( uniqid( (string) wp_rand(), true ) );
				$session_chekout_data = null;
			}

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			if ( isset( $checkout_data['cart_total'] ) && (float) $checkout_data['cart_total'] > 0 ) {

				if ( is_string( $session_id ) && '' !== $session_id && null !== $session_chekout_data ) {

					$updated = $wpdb->update(
						$cart_abandonment_table,
						$checkout_data,
						array( 'session_id' => $session_id )
					);
					if ( false === $updated && ! empty( $wpdb->last_error ) ) {
						delete_option( self::DB_VERSION_OPTION );
						$this->wcj_cart_abandonment_required_tables();
						$wpdb->update(
							$cart_abandonment_table,
							$checkout_data,
							array( 'session_id' => $session_id )
						);
					}
				} else {

					$checkout_data['session_id'] = sanitize_text_field( (string) $session_id );
					// Inserting row into Database.
					$inserted = $wpdb->insert(
						$cart_abandonment_table,
						$checkout_data
					);
					if ( false === $inserted && ! empty( $wpdb->last_error ) ) {
						delete_option( self::DB_VERSION_OPTION );
						$this->wcj_cart_abandonment_required_tables();
						$wpdb->insert(
							$cart_abandonment_table,
							$checkout_data
						);
					}

					// Storing session_id in WooCommerce session.
					WC()->session->set( 'wcj_ca_session_id', $session_id );
				}
			} elseif ( is_string( $session_id ) && '' !== $session_id ) {
				$wpdb->delete( $cart_abandonment_table, array( 'session_id' => sanitize_key( $session_id ) ) );
			}
			// phpcs:enable

			wp_send_json_success();
		}
		/**
		 * Wcj_decode_token.
		 *
		 * @version 6.0.1
		 * @param string $token contains encoded token.
		 */
		public function wcj_decode_token( $token ) {
			$token = sanitize_text_field( $token );
			parse_str( base64_decode( urldecode( $token ) ), $token ); //phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
			return $token;
		}
		/**
		 * Is_valid_token.
		 *
		 * @version 6.0.1
		 * @param string $token contains encoded token.
		 */
		public function is_valid_token( $token ) {
			$is_valid   = false;
			$token_data = $this->wcj_decode_token( $token );
			if ( is_array( $token_data ) && array_key_exists( 'wcj_ca_session_id', $token_data ) ) {
				$result = $this->get_checkout_deta( $token_data['wcj_ca_session_id'] );
				if ( isset( $result ) ) {
					$is_valid = true;
				}
			}
			return $is_valid;
		}

		/**
		 * Get_checkout_deta.
		 *
		 * @version 6.0.1
		 * @param string $wcj_ca_session_id contains session id.
		 */
		public function get_checkout_deta( $wcj_ca_session_id ) {
			global $wpdb;
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$result = $wpdb->get_row(
				$wpdb->prepare( "SELECT * FROM `{$wpdb->prefix}wcj_cart_abandonment_data` WHERE session_id = %s", $wcj_ca_session_id )
			);
			// phpcs:enable
			return $result;
		}

		/**
		 * Get_scheduled_email.
		 *
		 * @version 6.0.1
		 * @param string $wcj_ca_session_id contains session id.
		 */
		public function get_scheduled_email( $wcj_ca_session_id ) {
			global $wpdb;
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$result = $wpdb->get_results(
				$wpdb->prepare( "SELECT * FROM `{$wpdb->prefix}wcj_abandonment_email_history` WHERE session_id = %s", $wcj_ca_session_id )
			);
			// phpcs:enable
			return $result;
		}

		/**
		 * Get_checkout_data_for_cart_abandonment.
		 *
		 * @version 10.2.0
		 * @param array $post optional | contains the post data.
		 * @return array
		 */
		public function get_checkout_data_for_cart_abandonment( $post = array() ) {
			$checkout_details = array();
			if ( function_exists( 'WC' ) && WC()->cart ) {
				$read_text     = static function ( $key, $max_len = 120 ) use ( $post ) {
					if ( ! isset( $post[ $key ] ) || ! is_scalar( $post[ $key ] ) ) {
						return '';
					}
					return substr( sanitize_text_field( wp_unslash( (string) $post[ $key ] ) ), 0, $max_len );
				};
				$cart_total    = WC()->cart->total;
				$products      = WC()->cart->get_cart();
				$current_time  = current_time( 'Y-m-d H:i' );
				$checkout_data = array(
					'billing_first_name'  => $read_text( 'billing_first_name', 80 ),
					'billing_last_name'   => $read_text( 'billing_last_name', 80 ),
					'billing_phone'       => $read_text( 'billing_phone', 40 ),
					'billing_company'     => $read_text( 'billing_company', 120 ),
					'billing_address_1'   => $read_text( 'billing_address_1', 200 ),
					'billing_address_2'   => $read_text( 'billing_address_2', 200 ),
					'billing_state'       => $read_text( 'billing_state', 80 ),
					'billing_postcode'    => $read_text( 'billing_postcode', 30 ),
					'billing_country'     => $read_text( 'billing_country', 10 ),
					'billing_city'        => $read_text( 'billing_city', 100 ),
					'shipping_first_name' => $read_text( 'shipping_first_name', 80 ),
					'shipping_last_name'  => $read_text( 'shipping_last_name', 80 ),
					'shipping_company'    => $read_text( 'shipping_company', 120 ),
					'shipping_country'    => $read_text( 'shipping_country', 10 ),
					'shipping_address_1'  => $read_text( 'shipping_address_1', 200 ),
					'shipping_address_2'  => $read_text( 'shipping_address_2', 200 ),
					'shipping_city'       => $read_text( 'shipping_city', 100 ),
					'shipping_state'      => $read_text( 'shipping_state', 80 ),
					'shipping_postcode'   => $read_text( 'shipping_postcode', 30 ),
					'order_comments'      => isset( $post['order_comments'] ) && is_scalar( $post['order_comments'] ) ? substr( sanitize_textarea_field( wp_unslash( (string) $post['order_comments'] ) ), 0, 500 ) : '',
				);

				$post_id          = isset( $post['post_id'] ) && is_scalar( $post['post_id'] ) ? absint( $post['post_id'] ) : 0;
				$email            = isset( $post['billing_email'] ) && is_scalar( $post['billing_email'] ) ? sanitize_email( wp_unslash( (string) $post['billing_email'] ) ) : '';
				$coupon_code      = isset( $post['coupon_code'] ) && is_scalar( $post['coupon_code'] ) ? substr( wc_format_coupon_code( sanitize_text_field( wp_unslash( (string) $post['coupon_code'] ) ) ), 0, 50 ) : '';
				$checkout_details = array(
					'checkout_id'   => $post_id,
					'email'         => $email,
					'cart_data'     => serialize( $products ), //phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
					'cart_total'    => sanitize_text_field( (string) $cart_total ),
					'time'          => sanitize_text_field( $current_time ),
					'coupon_code'   => $coupon_code,
					'checkout_data' => serialize( $checkout_data ), //phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
				);
			}
			return $checkout_details;
		}

		/**
		 * Get_checkout_deta_by_email.
		 *
		 * @version 6.0.1
		 * @param string $email email for get checkout data.
		 */
		public function get_checkout_deta_by_email( $email ) {
			global $wpdb;
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$result = $wpdb->get_row(
				$wpdb->prepare( "SELECT * FROM `{$wpdb->prefix}wcj_cart_abandonment_data` WHERE email = %s AND `order_status` IN ( %s, %s )", $email, 'abandoned', 'normal' )
			);
			// phpcs:enable
			return $result;
		}


		/**
		 * Wcj_change_abandonment_data_status.
		 *
		 * Accepts either a WC_Order object (Store API checkout hook) or order ID,
		 * ignores Blocks checkout-draft orders, and uses parameterized DB updates.
		 *
		 * @version 10.2.0
		 * @param WC_Order|int|null $order_id Order object or order ID.
		 */
		public function wcj_change_abandonment_data_status( $order_id = null ) {
			global $wpdb;
			$order = ( $order_id instanceof WC_Order ) ? $order_id : ( $order_id ? wc_get_order( absint( $order_id ) ) : false );
			if ( $order instanceof WC_Order && $order->has_status( 'checkout-draft' ) ) {
				return;
			}

			if ( function_exists( 'WC' ) && isset( WC()->session ) ) {
				$session_id = WC()->session->get( 'wcj_ca_session_id' );
				if ( ! is_string( $session_id ) || '' === $session_id ) {
					return;
				}

				$cart_abandonment_table = $wpdb->prefix . 'wcj_cart_abandonment_data';
				$scheduled_email        = $this->get_scheduled_email( $session_id );
				$checkout_deta          = $this->get_checkout_deta( $session_id );

				// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				if ( empty( $scheduled_email ) ) {
					$wpdb->delete( $cart_abandonment_table, array( 'session_id' => sanitize_key( $session_id ) ), array( '%s' ) );
				} elseif ( $checkout_deta && ( 'normal' === $checkout_deta->order_status || 'lost' === $checkout_deta->order_status ) ) {
					$wpdb->update(
						$cart_abandonment_table,
						array( 'order_status' => 'recovered' ),
						array( 'session_id' => $session_id ),
						array( '%s' ),
						array( '%s' )
					);
				}
				// phpcs:enable
			}
		}

		/**
		 * Wcj_cart_abandonment_update_order_status_action.
		 *
		 * @version 6.0.1
		 * @param array $schedules contains cron schedules.
		 */
		public function wcj_cart_abandonment_update_order_status_action( $schedules ) {

			$cron_time = apply_filters( 'wcj_cart_abandonment_update_order_cron_interval', 10 );

			$schedules['every_fifteen_minutes'] = array(
				'interval' => 15 * 60,
				'display'  => __( 'Every Fifteen Minutes', 'woocommerce-jetpack' ),
			);

			return $schedules;
		}

		/**
		 * Wcj_generate_new_coupon_code.
		 *
		 * @version 6.0.1
		 * @param string $discount_type coupon discont.
		 * @param string $amount | optional coupon amount.
		 * @param string $expiry | optional coupon expiry.
		 * @param string $free_shipping | optional indicates flag for free shipping.
		 * @param string $individual_use | optional indicates the coupon is for individual use or not.
		 */
		public function wcj_generate_new_coupon_code( $discount_type, $amount, $expiry = '', $free_shipping = 'no', $individual_use = 'no' ) {

			$coupon_code = '';

			$coupon_code = 'ca-' . wp_generate_password( 8, false, false );

			$new_coupon_id = wp_insert_post(
				array(
					'post_title'   => $coupon_code,
					'post_content' => '',
					'post_status'  => 'publish',
					'post_author'  => 1,
					'post_type'    => 'shop_coupon',
				)
			);

				$coupon_post_data = array(
					'discount_type'       => $discount_type,
					'description'         => 'This coupon is for cart abandonment module booster',
					'coupon_amount'       => $amount,
					'individual_use'      => $individual_use,
					'product_ids'         => '',
					'exclude_product_ids' => '',
					'usage_limit'         => '1',
					'usage_count'         => '0',
					'date_expires'        => $expiry,
					'apply_before_tax'    => 'yes',
					'free_shipping'       => $free_shipping,
					'coupon_generated_by' => 'woocommerce-jetpack',
				);

				$coupon_post_data = apply_filters( 'woo_ca_generate_coupon', $coupon_post_data ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Preserve the existing public coupon filter name for integrations.

				foreach ( $coupon_post_data as $key => $value ) {
					update_post_meta( $new_coupon_id, $key, $value );
				}

				return $coupon_code;
		}

		/**
		 * Wcj_ca_upgrader_process_completed.
		 *
		 * @version 6.0.1
		 * @param string $upgrader_object indicates the coupon is for individual use or not.
		 * @param string $options indicates the coupon is for individual use or not.
		 */
		public function wcj_ca_upgrader_process_completed( $upgrader_object, $options ) {
			$our_plugin = plugin_basename( WCJ_FREE_PLUGIN_FILE );
			if ( 'update' === $options['action'] && 'plugin' === $options['type'] && isset( $options['plugins'] ) ) {
				foreach ( $options['plugins'] as $plugin ) {
					if ( $plugin === $our_plugin ) {
						$this->wcj_cart_abandonment_required_tables();
					}
				}
			}
		}

		/**
		 * Wcj_cart_abandonment_email_schedules.
		 *
		 * @version 6.0.1
		 */
		public function wcj_cart_abandonment_email_schedules() {
			require_once 'cart-abandonment/wcj_cart_abandonment_email_schedules.php';
		}

		/**
		 * Wcj_restore_cart_data.
		 *
		 * @version 10.2.0
		 * @param array $fields optional indicates cart fields.
		 * @return array
		 */
		public function wcj_restore_cart_data( $fields = array() ) {
			global $woocommerce;
			$result = null;

			$wcj_restore_ac_token = filter_input( INPUT_GET, 'wcj_restore_ac_token', FILTER_UNSAFE_RAW );
			if ( is_string( $wcj_restore_ac_token ) && '' !== $wcj_restore_ac_token && $this->is_valid_token( $wcj_restore_ac_token ) ) {

				$token_data = $this->wcj_decode_token( $wcj_restore_ac_token );
				if ( is_array( $token_data ) && isset( $token_data['wcj_ca_session_id'] ) ) {
					$result = $this->get_checkout_deta( $token_data['wcj_ca_session_id'] );
					if ( $result && ( 'normal' === $result->order_status || 'lost' === $result->order_status ) && function_exists( 'WC' ) && WC()->session ) {
						WC()->session->set( 'wcj_ca_session_id', $token_data['wcj_ca_session_id'] );
					}
				}

				if ( $result && is_object( $woocommerce ) && isset( $woocommerce->cart ) ) {
					$cart_content = unserialize( (string) $result->cart_data, array( 'allowed_classes' => false ) ); //phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize

					if ( is_array( $cart_content ) && ! empty( $cart_content ) ) {
						$woocommerce->cart->empty_cart();
						wc_clear_notices();
						foreach ( $cart_content as $cart_item ) {
							if ( ! is_array( $cart_item ) || empty( $cart_item['product_id'] ) ) {
								continue;
							}
							$variation_data = array();
							$id             = absint( $cart_item['product_id'] );
							$qty            = isset( $cart_item['quantity'] ) ? max( 1, (int) $cart_item['quantity'] ) : 1;
							$variation_id   = isset( $cart_item['variation_id'] ) ? absint( $cart_item['variation_id'] ) : 0;

							// Skip bundled products when added main product.
							if ( isset( $cart_item['bundled_by'] ) ) {
								continue;
							}

							if ( isset( $cart_item['variation'] ) && is_array( $cart_item['variation'] ) ) {
								foreach ( $cart_item['variation'] as $key => $value ) {
									$variation_data[ $key ] = $value;
								}
							}

							$cart_item_data = $cart_item;
							unset( $cart_item_data['data'] );

							$woocommerce->cart->add_to_cart( $id, $qty, $variation_id, $variation_data, $cart_item_data );
						}

						if ( ! empty( $result->coupon_code ) && ! $woocommerce->cart->applied_coupons ) {
							$woocommerce->cart->add_discount( sanitize_text_field( (string) $result->coupon_code ) );
						}
					}
					$user_details = unserialize( (string) $result->checkout_data, array( 'allowed_classes' => false ) ); //phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize
					if ( is_array( $user_details ) ) {
						$_POST['billing_first_name'] = sanitize_text_field( (string) ( $user_details['billing_first_name'] ?? '' ) );
						$_POST['billing_last_name']  = sanitize_text_field( (string) ( $user_details['billing_last_name'] ?? '' ) );
						$_POST['billing_phone']      = sanitize_text_field( (string) ( $user_details['billing_phone'] ?? '' ) );
						$_POST['billing_email']      = sanitize_email( (string) $result->email );
						$_POST['billing_city']       = sanitize_text_field( (string) ( $user_details['billing_city'] ?? '' ) );
						$_POST['billing_state']      = sanitize_text_field( (string) ( $user_details['billing_state'] ?? '' ) );
						$_POST['billing_country']    = sanitize_text_field( (string) ( $user_details['billing_country'] ?? '' ) );
						$_POST['billing_address_1']  = sanitize_text_field( (string) ( $user_details['billing_address_1'] ?? '' ) );
						$_POST['billing_address_2']  = sanitize_text_field( (string) ( $user_details['billing_address_2'] ?? '' ) );
						$_POST['billing_postcode']   = sanitize_text_field( (string) ( $user_details['billing_postcode'] ?? '' ) );
					}
				}
			}
			return $fields;
		}

		/**
		 * Wcj_cart_abandonment_required_tables.
		 *
		 * Creates missing Cart Abandonment tables with normalized dbDelta SQL and caches
		 * readiness in wcj_cart_abandonment_db_version once both per-site tables exist.
		 *
		 * @version 10.2.0
		 */
		public function wcj_cart_abandonment_required_tables() {

			global $wpdb;
			$wcj_db_version                  = self::DB_VERSION;
			$table_wcj_cart_abandonment_data = $wpdb->prefix . 'wcj_cart_abandonment_data';
			$table_wcj_email_history         = $wpdb->prefix . 'wcj_abandonment_email_history';

			$charset_collate = $wpdb->get_charset_collate();
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
			$cart_table_ready = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_wcj_cart_abandonment_data ) ) === $table_wcj_cart_abandonment_data;
			if ( ! $cart_table_ready ) {
				$sql = "CREATE TABLE {$table_wcj_cart_abandonment_data} (
				id BIGINT(20) NOT NULL AUTO_INCREMENT,
				checkout_id int(11) NOT NULL,
				session_id VARCHAR(60) NOT NULL,
				email VARCHAR(100) DEFAULT NULL,
				cart_data TEXT DEFAULT NULL,
				cart_total DECIMAL(10,2) DEFAULT NULL,
				checkout_data TEXT DEFAULT NULL,
				order_status VARCHAR(20) NOT NULL DEFAULT 'normal',
				is_subscribe tinyint(1) DEFAULT 1,
				coupon_code VARCHAR(50) DEFAULT NULL,
				time DATETIME DEFAULT NULL,
				PRIMARY KEY  (id)
			) {$charset_collate};";

				dbDelta( $sql );
				$cart_table_ready = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_wcj_cart_abandonment_data ) ) === $table_wcj_cart_abandonment_data;
			}

			$email_table_ready = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_wcj_email_history ) ) === $table_wcj_email_history;
			if ( ! $email_table_ready ) {
				$sql = "CREATE TABLE {$table_wcj_email_history} (
				id BIGINT(20) NOT NULL AUTO_INCREMENT,
				session_id VARCHAR(60) NOT NULL,
				email VARCHAR(100) DEFAULT NULL,
				template_id BIGINT(20) DEFAULT NULL,
				coupon_code VARCHAR(100) DEFAULT NULL,
				status tinyint(1) DEFAULT 1,
				time DATETIME DEFAULT NULL,
				PRIMARY KEY  (id)
			) {$charset_collate};";

				dbDelta( $sql );
				$email_table_ready = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_wcj_email_history ) ) === $table_wcj_email_history;
			}
			// phpcs:enable

			// Publish readiness only after both per-site tables have been observed.
			if ( $cart_table_ready && $email_table_ready ) {
				update_option( self::DB_VERSION_OPTION, $wcj_db_version, true );
				if ( false === get_option( 'test_db_version' ) ) {
					add_option( 'test_db_version', $wcj_db_version );
				}
			}
		}


		/**
		 * Myplugin_update_db_check.
		 *
		 * Short-circuits on normal requests once wcj_cart_abandonment_db_version matches DB_VERSION.
		 *
		 * @version 10.2.0
		 */
		public function myplugin_update_db_check() {
			if ( self::DB_VERSION === get_option( self::DB_VERSION_OPTION, '' ) ) {
				return;
			}
			$this->wcj_cart_abandonment_required_tables();
		}
	}

endif;

return new WCJ_Cart_Abandonment();
