<?php // phpcs:ignore WordPress.Files.FileName
/**
 * Booster for WooCommerce - Module - Cart Abandonment Orders
 *
 * @version 10.2.0
 * @author  Pluggabl LLC.
 * @package Booster_For_WooCommerce/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

global $wpdb;
$from_name        = str_replace( array( "\r", "\n" ), '', sanitize_text_field( (string) wcj_get_option( 'wcj_cart_abandonment_email_from_name', get_bloginfo( 'name' ) ) ) );
$from_email       = str_replace( array( "\r", "\n" ), '', sanitize_email( (string) wcj_get_option( 'wcj_cart_abandonment_email_from_email', get_option( 'admin_email' ) ) ) );
$admin_email      = sanitize_email( (string) get_option( 'admin_email' ) );
$total_number     = (int) apply_filters( 'booster_option', 1, wcj_get_option( 'wcj_ca_email_template_total_number', 1 ) );
$batch_limit      = max( 1, (int) apply_filters( 'wcj_cart_abandonment_cron_batch_limit', 50 ) );
$sent_count       = 0;
$sent_session_ids = array();

for ( $i = 1; $i <= $total_number; $i++ ) {
	if ( $sent_count >= $batch_limit ) {
		break;
	}
	$template_id = $i;
	$is_enable   = wcj_get_option( 'wcj_ca_email_template_enabled_' . $i );
	if ( 'yes' === $is_enable ) {
		$subject         = str_replace( array( "\r", "\n" ), '', sanitize_text_field( (string) wcj_get_option( 'wcj_ca_email_template_subject_' . $i ) ) );
		$message         = (string) wcj_get_option( 'wcj_ca_email_template_body_' . $i );
		$time            = absint( wcj_get_option( 'wcj_ca_email_trigger_time_' . $i, 30 ) );
		$time_type       = sanitize_key( (string) wcj_get_option( 'wcj_ca_email_trigger_time_type_' . $i, 'minute' ) );
		$discount_type   = (string) wcj_get_option( 'wcj_ca_email_discount_type_' . $i, 'no' );
		$discount_amount = (float) wcj_get_option( 'wcj_ca_email_discount_amount_' . $i, 0 );
		$auto_apply      = wcj_get_option( 'wcj_ca_auto_apply_coupon_' . $i, 'no' );

		if ( ! in_array( $time_type, array( 'minute', 'hour', 'day', 'minutes', 'hours', 'days' ), true ) ) {
			$time_type = 'minute';
		}
		if ( $time <= 0 ) {
			$time = 1;
		}

		$email_trigger = '+' . $time . ' ' . $time_type;
		$ems           = $this->wcj_cart_abandonment_mail_schedule_data( $email_trigger, $template_id, $sent_session_ids );

		if ( $ems ) {
			foreach ( $ems as $em ) {
				if ( $sent_count >= $batch_limit ) {
					break;
				}
				$session_id = isset( $em['session_id'] ) ? (string) $em['session_id'] : '';
				if ( '' === $session_id || isset( $sent_session_ids[ $session_id ] ) ) {
					continue;
				}

				$user_details = unserialize( (string) $em['checkout_data'], array( 'allowed_classes' => false ) ); //phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize
				if ( ! is_array( $user_details ) ) {
					$user_details = array();
				}

				$token_data        = array( 'wcj_ca_session_id' => $session_id );
				$token             = rawurlencode( base64_encode( http_build_query( $token_data ) ) ); //phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				$checkout_base_url = ! empty( $em['checkout_id'] ) ? get_permalink( absint( $em['checkout_id'] ) ) : '';
				if ( ! is_string( $checkout_base_url ) || '' === $checkout_base_url ) {
					$checkout_base_url = function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : home_url( '/' );
				}
				$checkout_url = esc_url( add_query_arg( 'wcj_restore_ac_token', $token, $checkout_base_url ) );

				$coupon_code = '';
				if ( in_array( $discount_type, array( 'percent', 'fixed_cart' ), true ) && $discount_amount > 0 ) {
					$coupon_code = $this->wcj_generate_new_coupon_code( $discount_type, (string) $discount_amount );
				}

				$first_name    = isset( $user_details['billing_first_name'] ) && is_scalar( $user_details['billing_first_name'] ) ? (string) $user_details['billing_first_name'] : '';
				$last_name     = isset( $user_details['billing_last_name'] ) && is_scalar( $user_details['billing_last_name'] ) ? (string) $user_details['billing_last_name'] : '';
				$customer_name = esc_html( trim( $first_name . ' ' . $last_name ) );

				$replaced_values = array(
					'%coupon_code%'   => esc_html( $coupon_code ),
					'%checkout_link%' => $checkout_url,
					'%customer_name%' => $customer_name,
					'%admin_email%'   => esc_html( $admin_email ),
				);

				$email_content = str_replace( array_keys( $replaced_values ), array_values( $replaced_values ), $message );

				$headers = array(
					'Content-Type: text/html; charset=UTF-8',
				);
				if ( '' !== $from_email ) {
					$headers[] = '' !== $from_name ? 'From: ' . $from_name . ' <' . $from_email . '>' : 'From: ' . $from_email;
				}
				$to           = sanitize_email( (string) $em['email'] );
				$email_status = 0;
				if ( '' !== $to && wp_mail( $to, $subject, $email_content, $headers ) ) {
					$email_status = 1;
				}

				$scheduled_email_table = $wpdb->prefix . 'wcj_abandonment_email_history';
				// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->insert(
					$scheduled_email_table,
					array(
						'session_id'  => $session_id,
						'email'       => $to,
						'template_id' => $template_id,
						'coupon_code' => $coupon_code,
						'status'      => $email_status,
						'time'        => current_time( 'Y-m-d H:i:s' ),
					),
					array( '%s', '%s', '%d', '%s', '%d', '%s' )
				);

				if ( 'yes' === $auto_apply && '' !== $coupon_code ) {
					$cart_abandonment_table = $wpdb->prefix . 'wcj_cart_abandonment_data';
					$wpdb->update(
						$cart_abandonment_table,
						array( 'coupon_code' => $coupon_code ),
						array( 'session_id' => $session_id ),
						array( '%s' ),
						array( '%s' )
					);
				}
				// phpcs:enable

				$sent_session_ids[ $session_id ] = true;
				++$sent_count;
			}
		}
	}
}
