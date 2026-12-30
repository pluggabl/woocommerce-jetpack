<?php
/**
 * Booster for WooCommerce - Functions - Core
 *
 * @version 3.4.0
 * @since   3.3.0
 * @author  Pluggabl LLC.
 * @package Booster_For_WooCommerce/functions
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wcj_is_plugin_active_simple' ) ) {
	/**
	 * Wcj_is_plugin_active_simple.
	 *
	 * @version 3.4.0
	 * @since   2.8.0
	 * @param string $plugin defines the plugin.
	 * @return  bool
	 */
	function wcj_is_plugin_active_simple( $plugin ) {
		return (
			in_array( $plugin, apply_filters( 'active_plugins', get_option( 'active_plugins', array() ) ), true ) ||
			( is_multisite() && array_key_exists( $plugin, get_site_option( 'active_sitewide_plugins', array() ) ) )
		);
	}
}

if ( ! function_exists( 'wcj_get_active_plugins' ) ) {
	/**
	 * Wcj_get_active_plugins.
	 *
	 * @version 3.4.0
	 * @since   3.4.0
	 * @return  array
	 */
	function wcj_get_active_plugins() {
		$active_plugins = apply_filters( 'active_plugins', get_option( 'active_plugins', array() ) );
		if ( is_multisite() ) {
			$active_plugins = array_merge( $active_plugins, array_keys( get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		return $active_plugins;
	}
}

if ( ! function_exists( 'wcj_is_plugin_active_by_file' ) ) {
	/**
	 * Wcj_is_plugin_active_by_file.
	 *
	 * @version 3.4.0
	 * @since   3.4.0
	 * @return  bool
	 * @param string $plugin_file defines the plugin_file.
	 */
	function wcj_is_plugin_active_by_file( $plugin_file ) {
		foreach ( wcj_get_active_plugins() as $active_plugin ) {
			$active_plugin = explode( '/', $active_plugin );
			if ( isset( $active_plugin[1] ) && $plugin_file === $active_plugin[1] ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'wcj_is_plugin_activated' ) ) {
	/**
	 * Wcj_is_plugin_activated.
	 *
	 * @version 3.4.0
	 * @since   3.4.0
	 * @return  bool
	 * @param string $plugin_folder defines the plugin_folder.
	 * @param string $plugin_file defines the plugin_file.
	 */
	function wcj_is_plugin_activated( $plugin_folder, $plugin_file ) {
		if ( wcj_is_plugin_active_simple( $plugin_folder . '/' . $plugin_file ) ) {
			return true;
		} else {
			return wcj_is_plugin_active_by_file( $plugin_file );
		}
	}
}

if ( ! function_exists( 'wcj_clear_option_cache' ) ) {
	/**
	 * Invalidate request-level wcj_get_option() cache for a single option or all options.
	 *
	 * @since 10.2.0
	 * @param string|null $option_name Optional option name to clear; null clears all.
	 * @return void
	 */
	function wcj_clear_option_cache( $option_name = null ) {
		if ( ! function_exists( 'w_c_j' ) ) {
			return;
		}
		$core = w_c_j();
		if ( ! is_object( $core ) || ! isset( $core->options ) || ! is_array( $core->options ) ) {
			return;
		}
		if ( null === $option_name ) {
			$core->options = array();
			return;
		}
		$blog_id = function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 0;
		unset( $core->options[ $option_name ], $core->options[ $blog_id . '|' . $option_name ] );
	}
}

if ( ! function_exists( 'wcj_get_option' ) ) {
	/**
	 * Wcj_get_option.
	 *
	 * Caches raw DB values per blog ID using array_key_exists() and a missing sentinel,
	 * automatically invalidating on option updates/additions/deletions and blog switches.
	 *
	 * @version 10.2.0
	 * @since   5.3.3
	 *
	 * @param string $option_name define option_name.
	 * @param mixed  $default_val Default value when option is absent.
	 *
	 * @return mixed
	 */
	function wcj_get_option( $option_name, $default_val = null ) {
		static $hooks_registered = false;
		static $missing_sentinel = null;

		if ( null === $missing_sentinel ) {
			$missing_sentinel = new stdClass();
		}
		if ( ! $hooks_registered && function_exists( 'add_action' ) ) {
			$hooks_registered = true;
			add_action( 'updated_option', 'wcj_clear_option_cache', 10, 1 );
			add_action( 'added_option', 'wcj_clear_option_cache', 10, 1 );
			add_action( 'deleted_option', 'wcj_clear_option_cache', 10, 1 );
			add_action(
				'switch_blog',
				static function () {
					wcj_clear_option_cache( null );
				}
			);
		}

		$core      = w_c_j();
		$blog_id   = function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 0;
		$cache_key = $blog_id . '|' . $option_name;

		if ( ! is_array( $core->options ) ) {
			$core->options = array();
		}
		if ( ! array_key_exists( $cache_key, $core->options ) ) {
			$raw = get_option( $option_name, $missing_sentinel );
			$core->options[ $cache_key ] = $raw;
		}
		$value = ( $core->options[ $cache_key ] === $missing_sentinel ) ? $default_val : $core->options[ $cache_key ];
		return apply_filters( $option_name, $value );
	}
}

if ( ! function_exists( 'wcj_get_payment_gateway_admin_title' ) ) {
	/**
	 * Returns a safe, nonempty payment gateway label for Booster admin settings.
	 *
	 * Gateway extensions do not always populate the public title property. Prefer
	 * WooCommerce's label methods, then the public property, then a stable ID.
	 * This helper is for admin settings only and does not change checkout titles.
	 *
	 * @version 8.4.0
	 * @since   8.4.0
	 *
	 * @param object $gateway    Payment gateway object.
	 * @param string $gateway_id Gateway key supplied by WooCommerce.
	 * @return string
	 */
	function wcj_get_payment_gateway_admin_title( $gateway, $gateway_id = '' ) {
		$candidates = array();

		if ( is_object( $gateway ) ) {
			foreach ( array( 'get_method_title', 'get_title' ) as $method ) {
				if ( is_callable( array( $gateway, $method ) ) ) {
					try {
						$candidates[] = call_user_func( array( $gateway, $method ) );
					} catch ( Throwable $error ) {
						$error = $error;
					}
				}
			}

			$public_properties = get_object_vars( $gateway );
			if ( array_key_exists( 'title', $public_properties ) ) {
				$candidates[] = $public_properties['title'];
			}

			if ( is_callable( array( $gateway, 'get_id' ) ) ) {
				try {
					$candidates[] = $gateway->get_id();
				} catch ( Throwable $error ) {
					$error = $error;
				}
			}
			if ( array_key_exists( 'id', $public_properties ) ) {
				$candidates[] = $public_properties['id'];
			}
		}

		$candidates[] = $gateway_id;
		foreach ( $candidates as $candidate ) {
			if ( ! is_scalar( $candidate ) ) {
				continue;
			}
			$label = sanitize_text_field( wp_strip_all_tags( (string) $candidate ) );
			if ( '' !== trim( $label ) ) {
				return trim( $label );
			}
		}

		return __( 'Payment gateway', 'woocommerce-jetpack' );
	}
}
