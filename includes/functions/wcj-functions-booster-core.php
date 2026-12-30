<?php
/**
 * Booster for WooCommerce - Functions - Booster Core
 *
 * @version 6.0.0
 * @since   2.9.0
 * @author  Pluggabl LLC.
 * @package Booster_For_WooCommerce/functions
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wcj_handle_deprecated_options' ) ) {
	/**
	 * Wcj_handle_deprecated_options.
	 *
	 * @version 3.8.0
	 * @since   3.8.0
	 */
	function wcj_handle_deprecated_options() {
		foreach ( w_c_j()->modules as $module ) {
			$module->handle_deprecated_options();
		}
	}
}

if ( ! function_exists( 'wcj_plugin_url' ) ) {
	/**
	 * Wcj_plugin_url.
	 *
	 * @version 2.3.0
	 * @todo    (maybe) add `WCJ_PLUGIN_URL` constant instead
	 */
	function wcj_plugin_url() {
		return untrailingslashit( plugin_dir_url( realpath( __DIR__ . '/..' ) ) );
	}
}

if ( ! function_exists( 'wcj_free_plugin_path' ) ) {
	/**
	 * Get the plugin path.
	 *
	 * @return string
	 * @todo   use `wcj_free_plugin_path` constant instead
	 */
	function wcj_free_plugin_path() {
		return untrailingslashit( realpath( plugin_dir_path( __FILE__ ) . '/../..' ) );
	}
}

if ( ! function_exists( 'wcj_is_rest' ) ) {
	/**
	 * Checks if the current request is a WP REST API request.
	 *
	 * @version 6.0.0
	 * @since   4.3.0
	 *
	 * @author  matzeeable
	 * @see     https://wordpress.stackexchange.com/a/317041/25264
	 * @return  boolean
	 */
	function wcj_is_rest() {
		$prefix = rest_get_url_prefix();
		if (
			defined( 'REST_REQUEST' ) && REST_REQUEST || // phpcs:ignore
			isset( $_GET['rest_route'] ) && 0 === strpos( trim( wp_unslash( $_GET['rest_route'] ), '\\/' ), $prefix, 0 ) // phpcs:ignore
			// Support "plain" permalink settings.
		) {
			return true;
		}
		// URL Path begins with wp-json/ (your REST prefix).
		// Also supports WP installations in subfolders.
		$rest_url         = wp_parse_url( site_url( $prefix ) );
		$current_url      = wp_parse_url( add_query_arg( array() ) );
		$current_url_path = isset( $current_url['path'] ) ? $current_url['path'] : '';
		$rest_url_path    = isset( $rest_url['path'] ) ? $rest_url['path'] : '';
		return ( 0 === strpos( $current_url_path, $rest_url_path, 0 ) );
	}
}

if ( ! function_exists( 'wcj_check_modules_by_user_roles' ) ) {
	/**
	 * Wcj_check_modules_by_user_roles.
	 *
	 * @version 4.3.0
	 * @since   4.3.0
	 * @return  boolean
	 * @todo    [fix] re-implement `wcj_wp_get_current_user()` instead of requiring `pluggable.php`
	 * @param int $module_id Get Module id.
	 */
	function wcj_check_modules_by_user_roles( $module_id ) {
		global $wcj_modules_by_user_roles_data;
		if ( ! isset( $wcj_modules_by_user_roles_data ) ) {
			if ( ! function_exists( 'wp_get_current_user' ) ) {
				require_once ABSPATH . 'wp-includes/pluggable.php';
			}
			$current_user                                   = wp_get_current_user();
			$wcj_modules_by_user_roles_data['role']         = ( isset( $current_user->roles ) && is_array( $current_user->roles ) && ! empty( $current_user->roles ) ?
				reset( $current_user->roles ) : 'guest' );
			$wcj_modules_by_user_roles_data['role']         = ( '' !== $wcj_modules_by_user_roles_data['role'] ? $wcj_modules_by_user_roles_data['role'] : 'guest' );
			$wcj_modules_by_user_roles_data['modules_incl'] = wcj_get_option( 'wcj_modules_by_user_roles_incl_' . $wcj_modules_by_user_roles_data['role'], '' );
			$wcj_modules_by_user_roles_data['modules_excl'] = wcj_get_option( 'wcj_modules_by_user_roles_excl_' . $wcj_modules_by_user_roles_data['role'], '' );
		}
		return (
			( ! empty( $wcj_modules_by_user_roles_data['modules_incl'] ) && ! in_array( $module_id, $wcj_modules_by_user_roles_data['modules_incl'], true ) ) ||
			( ! empty( $wcj_modules_by_user_roles_data['modules_excl'] ) && in_array( $module_id, $wcj_modules_by_user_roles_data['modules_excl'], true ) )
		) ? false : true;
	}
}

if ( ! function_exists( 'wcj_reset_module_enabled_cache' ) ) {
	/**
	 * Reset request-level memoization cache for wcj_is_module_enabled().
	 *
	 * @since 10.2.0
	 * @param string|null $option_name Optional changed option name.
	 * @return void
	 */
	function wcj_reset_module_enabled_cache( $option_name = null ) {
		if ( null === $option_name || 0 === strpos( (string) $option_name, 'wcj_' ) ) {
			$GLOBALS['wcj_module_enabled_cache'] = array();
		}
	}
}

if ( ! function_exists( 'wcj_is_module_enabled' ) ) {
	/**
	 * Wcj_is_module_enabled.
	 *
	 * Memoizes module enablement per request (invalidated on wcj_* option changes, user switches, and blog switches).
	 *
	 * @version 10.2.0
	 * @since   2.4.0
	 * @return  boolean
	 * @param string $module_id Get Module id.
	 */
	function wcj_is_module_enabled( $module_id ) {
		static $hooks_registered = false;
		if ( ! $hooks_registered && function_exists( 'add_action' ) ) {
			$hooks_registered = true;
			add_action( 'updated_option', 'wcj_reset_module_enabled_cache', 10, 1 );
			add_action( 'added_option', 'wcj_reset_module_enabled_cache', 10, 1 );
			add_action( 'deleted_option', 'wcj_reset_module_enabled_cache', 10, 1 );
			add_action(
				'set_current_user',
				static function () {
					wcj_reset_module_enabled_cache( null );
				}
			);
			add_action(
				'switch_blog',
				static function () {
					wcj_reset_module_enabled_cache( null );
				}
			);
		}

		$module_id = sanitize_key( (string) $module_id );
		if ( '' === $module_id ) {
			return false;
		}

		$option_name = 'wcj_' . $module_id . '_enabled';
		$has_filter  = function_exists( 'has_filter' ) && has_filter( $option_name );

		$roles_enabled = false;
		if ( 'modules_by_user_roles' !== $module_id ) {
			$roles_enabled = wcj_is_module_enabled( 'modules_by_user_roles' );
		}

		$blog_id   = function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 0;
		$user_key  = $roles_enabled ? ( ( function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0 ) . '|' . ( wcj_is_rest() ? '1' : '0' ) ) : '0';
		$cache_key = $blog_id . '|' . $module_id . '|' . $user_key;

		if ( ! $has_filter && isset( $GLOBALS['wcj_module_enabled_cache'][ $cache_key ] ) ) {
			return $GLOBALS['wcj_module_enabled_cache'][ $cache_key ];
		}

		if ( 'modules_by_user_roles' !== $module_id && $roles_enabled && ! wcj_is_rest() && ! wcj_check_modules_by_user_roles( $module_id ) ) {
			$result = false;
		} else {
			$result = ( 'yes' === wcj_get_option( $option_name, 'no' ) );
		}

		if ( ! $has_filter ) {
			$GLOBALS['wcj_module_enabled_cache'][ $cache_key ] = $result;
		}

		return $result;
	}
}

if ( ! function_exists( 'wcj_is_store_api_request' ) ) {
	/**
	 * Detects WooCommerce Store API requests without relying on checkout globals.
	 *
	 * Never caches a negative result before REST_REQUEST / parse_request is determined.
	 *
	 * @version 10.2.0
	 * @since   8.3.0
	 * @return bool
	 */
	function wcj_is_store_api_request() {
		static $is_store_api = null;
		if ( true === $is_store_api ) {
			return true;
		}
		if ( false === $is_store_api && ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || did_action( 'parse_request' ) ) ) {
			return false;
		}

		$route = '';
		if ( isset( $GLOBALS['wp']->query_vars['rest_route'] ) ) {
			$route = sanitize_text_field( wp_unslash( $GLOBALS['wp']->query_vars['rest_route'] ) );
		} elseif ( isset( $_GET['rest_route'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$route = sanitize_text_field( wp_unslash( $_GET['rest_route'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		if ( 0 === strpos( ltrim( $route, '/' ), 'wc/store/' ) ) {
			$is_store_api = true;
			return true;
		}

		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		if ( false !== strpos( $path, '/wc/store/' ) ) {
			$is_store_api = true;
			return true;
		}

		if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || did_action( 'parse_request' ) ) {
			$is_store_api = false;
		}
		return false;
	}
}
