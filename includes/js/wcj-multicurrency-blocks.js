/**
 * Booster for WooCommerce - Multicurrency Blocks Page-Context Middleware & Checkout Notice.
 *
 * Attaches X-WCJ-Blocks-Page ('cart' or 'checkout') to WooCommerce Store API requests
 * so Cart-only / Checkout-only / Cart+Checkout currency revert works reliably in Blocks
 * without relying on HTTP_REFERER, and optionally displays a calm checkout currency notice.
 *
 * @since 10.2.0
 */
( function ( window, document ) {
	'use strict';

	var cfg = window.wcjMulticurrencyBlocks || {};
	var pageContext = cfg.pageContext || '';

	if ( pageContext && window.wp && window.wp.apiFetch && typeof window.wp.apiFetch.use === 'function' ) {
		window.wp.apiFetch.use( function ( options, next ) {
			var target = '';
			if ( options && typeof options.path === 'string' ) {
				target = options.path;
			} else if ( options && typeof options.url === 'string' ) {
				target = options.url;
			}
			if ( target.indexOf( '/wc/store/' ) !== -1 || target.indexOf( 'wc/store/' ) !== -1 ) {
				options.headers = Object.assign( {}, options.headers || {}, {
					'X-WCJ-Blocks-Page': pageContext,
				} );
			}
			return next( options );
		} );
	}

	if ( cfg.revertedNotice && pageContext === 'checkout' ) {
		var mountNotice = function () {
			if ( document.getElementById( 'wcj-mc-reverted-notice' ) ) {
				return;
			}
			var target =
				document.querySelector( '.wc-block-checkout__sidebar .wp-block-woocommerce-checkout-order-summary-block' ) ||
				document.querySelector( '.wp-block-woocommerce-checkout-totals-block' ) ||
				document.querySelector( '.wc-block-checkout__totals' ) ||
				document.querySelector( '.woocommerce-checkout-review-order' );
			if ( ! target ) {
				return;
			}
			var box = document.createElement( 'div' );
			box.id = 'wcj-mc-reverted-notice';
			box.className = 'wcj-mc-reverted-notice';
			box.setAttribute( 'role', 'status' );
			box.style.margin = '0 0 12px 0';
			box.style.padding = '10px 12px';
			box.style.borderRadius = '6px';
			box.style.backgroundColor = '#f4f7fb';
			box.style.border = '1px solid #d5e2f2';
			box.style.fontSize = '0.9em';
			box.textContent = String( cfg.revertedNotice );
			target.insertBefore( box, target.firstChild );
		};

		if ( document.readyState === 'loading' ) {
			document.addEventListener( 'DOMContentLoaded', function () {
				window.setTimeout( mountNotice, 500 );
			} );
		} else {
			window.setTimeout( mountNotice, 500 );
		}
	}
} )( window, document );
