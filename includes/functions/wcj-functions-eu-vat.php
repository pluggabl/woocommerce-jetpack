<?php
/**
 * Booster for WooCommerce - Functions - EU VAT
 *
 * @version 5.6.8
 * @since   2.9.0
 * @author  Pluggabl LLC.
 * @package Booster_For_WooCommerce/functions
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wcj_validate_vat_no_soap' ) ) {
	/**
	 * Wcj_validate_vat_no_soap.
	 *
	 * @version 10.2.0
	 * @since   2.5.7
	 * @return  mixed: bool on successful checking (can be true or false), null otherwise
	 * @param   string $country_code defines the country_code.
	 * @param   string $vat_number defines the vat_number.
	 * @param   string $method defines the method.
	 */
	function wcj_validate_vat_no_soap( $country_code, $vat_number, $method ) {
		$country_code = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $country_code ) );
		$vat_number   = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $vat_number ) );
		if ( ! preg_match( '/^[A-Z]{2}$/', $country_code ) || ! preg_match( '/^[A-Z0-9]{2,14}$/', $vat_number ) ) {
			return false;
		}
		$api_url = esc_url_raw(
			add_query_arg(
				array(
					'requesterMemberStateCode' => $country_code,
					'requesterNumber'          => $vat_number,
				),
				'https://ec.europa.eu/taxation_customs/vies/rest-api/ms/' . rawurlencode( $country_code ) . '/vat/' . rawurlencode( $vat_number )
			)
		);
		$body    = false;
		switch ( $method ) {
			case 'file_get_contents':
				if ( ini_get( 'allow_url_fopen' ) ) {
					require_once ABSPATH . '/wp-admin/includes/file.php';
					global $wp_filesystem;
					WP_Filesystem();
					if ( is_object( $wp_filesystem ) ) {
						$body = $wp_filesystem->get_contents( $api_url );
					}
				} else {
					return null;
				}
				break;
			default: // 'curl'.
				if ( function_exists( 'wp_remote_get' ) ) {
					$response = wp_remote_get(
						$api_url,
						array(
							'timeout' => 5,
						)
					);
					if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
						return null;
					}
					$body = wp_remote_retrieve_body( $response );
				} else {
					return null;
				}
				break;
		}
		if ( ! is_string( $body ) || '' === $body ) {
			return null;
		}
		$decoded = json_decode( $body );
		if ( ! is_object( $decoded ) || ! isset( $decoded->isValid ) ) {
			return null;
		}
		if ( true === $decoded->isValid ) {
			return true;
		}
		if ( false === $decoded->isValid && isset( $decoded->userError ) && 'INVALID' === strtoupper( (string) $decoded->userError ) ) {
			return false;
		}
		return null;
	}
}

if ( ! function_exists( 'wcj_validate_vat_soap' ) ) {
	/**
	 * Wcj_validate_vat_soap.
	 *
	 * @version 10.2.0
	 * @return  mixed: bool on successful checking (can be true or false), null otherwise
	 * @param   string | int $country_code defines the country_code.
	 * @param   string | int $vat_number defines the vat_number.
	 */
	function wcj_validate_vat_soap( $country_code, $vat_number ) {
		$country_code = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $country_code ) );
		$vat_number   = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $vat_number ) );
		if ( ! preg_match( '/^[A-Z]{2}$/', $country_code ) || ! preg_match( '/^[A-Z0-9]{2,14}$/', $vat_number ) ) {
			return false;
		}
		try {
			if ( class_exists( 'SoapClient' ) ) {
				$opts   = array(
					'http' => array(
						'user_agent' => 'PHPSoapClient',
						'timeout'    => 5,
					),
				);
				$client = new SoapClient(
					'https://ec.europa.eu/taxation_customs/vies/checkVatService.wsdl',
					array(
						'exceptions'         => true,
						'connection_timeout' => 5,
						'stream_context'     => stream_context_create( $opts ),
						'cache_wsdl'         => WSDL_CACHE_NONE,
					)
				);
				$result = $client->checkVat(
					array(
						'countryCode' => $country_code,
						'vatNumber'   => $vat_number,
					)
				);
				return ( isset( $result->valid ) ) ? (bool) $result->valid : null;
			} else {
				return null;
			}
		} catch ( Exception $exception ) {
			return null;
		}
	}
}

if ( ! function_exists( 'wcj_validate_vat_with_method' ) ) {
	/**
	 * Wcj_validate_vat_with_method.
	 *
	 * @version 2.9.0
	 * @since   2.9.0
	 * @return  mixed: bool on successful checking (can be true or false), null otherwise
	 * @param   string | int $country_code defines the country_code.
	 * @param   int          $vat_number defines the vat_number.
	 * @param   string       $method defines the method.
	 */
	function wcj_validate_vat_with_method( $country_code, $vat_number, $method ) {
		switch ( $method ) {
			case 'soap':
				return wcj_validate_vat_soap( $country_code, $vat_number );
			default: // 'curl. file_get_contents.
				return wcj_validate_vat_no_soap( $country_code, $vat_number, $method );
		}
	}
}

if ( ! function_exists( 'wcj_validate_vat' ) ) {
	/**
	 * Wcj_validate_vat.
	 *
	 * Validates EU VAT number with strict format checks and transient caching
	 * (24h valid, 1h invalid, 5m service outage) to prevent repeated VIES calls.
	 *
	 * @version 10.2.0
	 * @since   2.9.0
	 * @return  mixed: bool on successful checking (can be true or false), null otherwise
	 * @param   string | int $country_code defines the country_code.
	 * @param   string | int $vat_number defines the vat_number.
	 */
	function wcj_validate_vat( $country_code, $vat_number ) {
		$country_code = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $country_code ) );
		$vat_number   = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $vat_number ) );

		$skip_countries = wcj_get_option( 'wcj_eu_vat_number_advanced_skip_countries', '' );
		if ( is_string( $skip_countries ) && '' !== trim( $skip_countries ) ) {
			$skip_countries = array_filter( array_map( 'strtoupper', array_map( 'trim', explode( ',', $skip_countries ) ) ) );
			if ( in_array( $country_code, $skip_countries, true ) ) {
				return true;
			}
		}

		// Reject syntactically invalid country/VAT inputs before contacting VIES or writing transients.
		if ( ! preg_match( '/^[A-Z]{2}$/', $country_code ) || ! preg_match( '/^[A-Z0-9]{2,14}$/', $vat_number ) ) {
			return false;
		}

		$pre = apply_filters( 'wcj_pre_validate_vat', null, $country_code, $vat_number );
		if ( null !== $pre ) {
			return $pre;
		}

		$cache_key = 'wcj_vies_' . md5( $country_code . ':' . $vat_number );
		$cached    = get_transient( $cache_key );
		if ( 'valid' === $cached ) {
			return true;
		}
		if ( 'invalid' === $cached ) {
			return false;
		}
		if ( 'error' === $cached ) {
			return null;
		}

		$methods = array();
		switch ( wcj_get_option( 'wcj_eu_vat_number_first_method', 'soap' ) ) {
			case 'curl':
				$methods = array( 'curl', 'file_get_contents', 'soap' );
				break;
			case 'file_get_contents':
				$methods = array( 'file_get_contents', 'curl', 'soap' );
				break;
			default: // 'soap'.
				$methods = array( 'soap', 'curl', 'file_get_contents' );
				break;
		}

		$result = null;
		foreach ( $methods as $method ) {
			$result = wcj_validate_vat_with_method( $country_code, $vat_number, $method );
			if ( null !== $result ) {
				break;
			}
		}

		if ( true === $result ) {
			$ttl = (int) apply_filters( 'wcj_vies_cache_ttl', DAY_IN_SECONDS, 'valid', $country_code, $vat_number );
			if ( $ttl > 0 ) {
				set_transient( $cache_key, 'valid', $ttl );
			}
		} elseif ( false === $result ) {
			$ttl = (int) apply_filters( 'wcj_vies_cache_ttl', HOUR_IN_SECONDS, 'invalid', $country_code, $vat_number );
			if ( $ttl > 0 ) {
				set_transient( $cache_key, 'invalid', $ttl );
			}
		} else {
			$ttl = (int) apply_filters( 'wcj_vies_cache_ttl', 5 * MINUTE_IN_SECONDS, 'error', $country_code, $vat_number );
			if ( $ttl > 0 ) {
				set_transient( $cache_key, 'error', $ttl );
			}
		}

		return $result;
	}
}
