<?php
/**
 * Booster for WooCommerce - Core - Loader
 *
 * @version 7.9.0
 * @since   3.2.4
 * @author  Pluggabl LLC.
 * @package Booster_For_WooCommerce/core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Debug Mode.
if ( 'yes' === wcj_get_option( 'wcj_debug_tools_enabled', 'no' ) && 'yes' === wcj_get_option( 'wcj_debuging_enabled', 'no' ) ) {
	error_reporting( E_ALL ); // phpcs:ignore WordPress.PHP
}

if ( ! defined( 'WCJ_FREE_PLUGIN_PATH' ) ) {
	/**
	 * WCJ_FREE_PLUGIN_PATH.
	 *
	 * @version 7.2.8
	 * @since   3.2.4
	 */
	define( 'WCJ_FREE_PLUGIN_PATH', untrailingslashit( realpath( plugin_dir_path( WCJ_FREE_PLUGIN_FILE ) ) ) );
}

// Set up localisation using WordPress catalog precedence and locale switching.
require_once 'class-wcj-localization.php';
new WCJ_Localization( WCJ_FREE_PLUGIN_FILE );

// Include required core files used in admin and on the frontend.

// Constants.
require_once 'wcj-constants.php';

// Functions.
require_once 'wcj-functions.php';

// Quick Start Presets.
require_once WCJ_FREE_PLUGIN_PATH . '/includes/wcj-quick-start-presets.php';

// Shared fee and payment diagnostics bind wcj_loaded now, before either module path.
require_once WCJ_FREE_PLUGIN_PATH . '/includes/class-wcj-rule-explanations.php';

// Shared Returns summary definitions do not construct or read the queue.
require_once WCJ_FREE_PLUGIN_PATH . '/includes/class-wcj-returns-summary.php';

// Quick Start Admin UI.
if ( is_admin() ) {
	require_once WCJ_FREE_PLUGIN_PATH . '/includes/admin/wcj-quick-start-admin.php';
	require_once WCJ_FREE_PLUGIN_PATH . '/includes/class-wcj-status-service.php';
	require_once WCJ_FREE_PLUGIN_PATH . '/includes/class-wcj-order-health-service.php';
	require_once WCJ_FREE_PLUGIN_PATH . '/includes/class-wcj-order-health-admin.php';
	require_once WCJ_FREE_PLUGIN_PATH . '/includes/class-wcj-rule-explanations-admin.php';
	require_once WCJ_FREE_PLUGIN_PATH . '/includes/class-wcj-returns-summary-admin.php';
	// Compatibility Status.
	require_once WCJ_FREE_PLUGIN_PATH . '/includes/class-wcj-compatibility-status.php';
	require_once WCJ_FREE_PLUGIN_PATH . '/includes/admin/class-wcj-welcome.php';
	require_once WCJ_FREE_PLUGIN_PATH . '/includes/class-wcj-upgrade-blocks.php';
	require_once WCJ_FREE_PLUGIN_PATH . '/includes/admin/class-wcj-tools.php';
	// Booster True V10 admin shell (zero frontend cost, zero WC submenus).
	require_once WCJ_FREE_PLUGIN_PATH . '/includes/admin/v10/class-wcj-v10-bootstrap.php';
	WCJ_V10_Bootstrap::init();
} else {
	add_action(
		'rest_api_init',
		static function () {
			if ( ! defined( 'REST_REQUEST' ) || ! REST_REQUEST ) {
				return;
			}
			$req_uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$rest_q  = isset( $_GET['rest_route'] ) ? (string) wp_unslash( $_GET['rest_route'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			if ( false === strpos( $req_uri, '/booster/v1' ) && false === strpos( $rest_q, '/booster/v1' ) ) {
				return;
			}
			require_once WCJ_FREE_PLUGIN_PATH . '/includes/admin/v10/class-wcj-v10-bootstrap.php';
			WCJ_V10_Bootstrap::register_rest();
		}
	);
}

// WordPress 6.9+ Abilities API. Older WordPress versions do not load these frontend classes.
if ( isset( $GLOBALS['wp_version'] ) && version_compare( $GLOBALS['wp_version'], '6.9', '>=' ) && function_exists( 'wp_register_ability' ) ) {
	require_once WCJ_FREE_PLUGIN_PATH . '/includes/class-wcj-status-service.php';
	require_once WCJ_FREE_PLUGIN_PATH . '/includes/class-wcj-order-health-service.php';
	require_once WCJ_FREE_PLUGIN_PATH . '/includes/class-wcj-abilities.php';
}

// Classes.
require_once WCJ_FREE_PLUGIN_PATH . '/includes/classes/class-wcj-module.php';
require_once WCJ_FREE_PLUGIN_PATH . '/includes/classes/class-wcj-module-product-by-condition.php';
require_once WCJ_FREE_PLUGIN_PATH . '/includes/classes/class-wcj-module-shipping-by-condition.php';
require_once WCJ_FREE_PLUGIN_PATH . '/includes/classes/class-wcj-invoice.php';
require_once WCJ_FREE_PLUGIN_PATH . '/includes/classes/class-wcj-pdf-invoice.php';
require_once WCJ_FREE_PLUGIN_PATH . '/includes/class-wcj-product-variation-swatches-term-meta.php';

// Mini Plugin.
require_once WCJ_FREE_PLUGIN_PATH . '/includes/mini-plugin/wcj-mini-plugin.php';

// Plus.
if ( 'booster-plus-for-woocommerce.php' === basename( WCJ_FREE_PLUGIN_FILE ) && apply_filters( 'wcj_full_pack', true ) ) {
	require_once WCJ_FREE_PLUGIN_PATH . '/includes/plus/class-wcj-plus.php';
}

// Shortcodes.
require_once 'wcj-shortcodes.php';

// Widgets.
require_once WCJ_FREE_PLUGIN_PATH . '/includes/classes/class-wcj-widget.php';
require_once WCJ_FREE_PLUGIN_PATH . '/includes/widgets/class-wcj-widget-multicurrency.php';
require_once WCJ_FREE_PLUGIN_PATH . '/includes/widgets/class-wcj-widget-country-switcher.php';
require_once WCJ_FREE_PLUGIN_PATH . '/includes/widgets/class-wcj-widget-left-to-free-shipping.php';
require_once WCJ_FREE_PLUGIN_PATH . '/includes/widgets/class-wcj-widget-selector.php';

// Scripts.
require_once 'class-wcj-scripts.php';

// Modules and Submodules.
if ( 'no' === wcj_get_option( 'wcj_load_modules_on_init', 'no' ) ) {
	require_once 'wcj-modules.php';

	// Add and Manage options.
	require_once 'wcj-options.php';

	if ( is_admin() ) {
		// Admin.
		require_once 'class-wcj-admin.php';

		// Settings manager.
		require_once WCJ_FREE_PLUGIN_PATH . '/includes/admin/class-wcj-settings-manager.php';
	}

	// Loaded action.
	do_action( 'wcj_loaded' );
} else {
	add_action(
		'plugins_loaded',
		function () {
			require_once 'wcj-modules.php';

			// Add and Manage options.
			require_once 'wcj-options.php';

			if ( is_admin() ) {
				// Admin.
				require_once 'class-wcj-admin.php';

				// Settings manager.
				require_once WCJ_FREE_PLUGIN_PATH . '/includes/admin/class-wcj-settings-manager.php';
			}

			// Loaded action.
			do_action( 'wcj_loaded' );
		},
		20
	);
}
