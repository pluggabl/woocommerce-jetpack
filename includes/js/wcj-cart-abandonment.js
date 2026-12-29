/**
 * Booster for WooCommerce - Cart Abandonment Checkout Capture (Classic + Checkout Block).
 *
 * @version 10.2.0
 */
jQuery( document ).ready( function ( $ ) {
	'use strict';

	var config = window.ajax_object || {};
	if ( ! config.ajax_url ) {
		return;
	}

	var debounceTimer = null;
	var lastPayloadHash = '';

	function isValidEmail( value ) {
		if ( typeof value !== 'string' ) {
			return false;
		}
		var trimmed = value.trim();
		if ( trimmed.length < 5 || trimmed.length > 100 ) {
			return false;
		}
		return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test( trimmed );
	}

	function readDomValue( selectors ) {
		for ( var i = 0; i < selectors.length; i++ ) {
			var el = document.querySelector( selectors[ i ] );
			if ( el && typeof el.value === 'string' && el.value.trim() !== '' ) {
				return el.value.trim();
			}
		}
		return '';
	}

	function readBlocksStoreData() {
		var out = {};
		try {
			if ( window.wp && window.wp.data && typeof window.wp.data.select === 'function' ) {
				var cartStore = window.wp.data.select( 'wc/store/cart' );
				if ( cartStore && typeof cartStore.getCustomerData === 'function' ) {
					var customer = cartStore.getCustomerData() || {};
					var billing = customer.billingAddress || {};
					var shipping = customer.shippingAddress || {};
					out.billing_email = billing.email || '';
					out.billing_first_name = billing.first_name || '';
					out.billing_last_name = billing.last_name || '';
					out.billing_phone = billing.phone || '';
					out.billing_company = billing.company || '';
					out.billing_address_1 = billing.address_1 || '';
					out.billing_address_2 = billing.address_2 || '';
					out.billing_city = billing.city || '';
					out.billing_state = billing.state || '';
					out.billing_postcode = billing.postcode || '';
					out.billing_country = billing.country || '';
					out.shipping_first_name = shipping.first_name || '';
					out.shipping_last_name = shipping.last_name || '';
					out.shipping_company = shipping.company || '';
					out.shipping_address_1 = shipping.address_1 || '';
					out.shipping_address_2 = shipping.address_2 || '';
					out.shipping_city = shipping.city || '';
					out.shipping_state = shipping.state || '';
					out.shipping_postcode = shipping.postcode || '';
					out.shipping_country = shipping.country || '';
				}
			}
		} catch ( err ) {
			// Fall back to DOM selectors.
		}
		return out;
	}

	function collectCheckoutData() {
		var blocks = readBlocksStoreData();
		var billingEmail =
			readDomValue( [ '#billing_email', '#email', 'input[type="email"]' ] ) ||
			blocks.billing_email ||
			'';

		if ( ! isValidEmail( billingEmail ) ) {
			return null;
		}

		var classicNonce = readDomValue( [ '#woocommerce-process-checkout-nonce' ] );
		return {
			action: 'wcj_save_cart_abandonment_data',
			post_id: config.post_id || 0,
			billing_email: billingEmail,
			billing_first_name: readDomValue( [ '#billing_first_name', '#billing-first_name' ] ) || blocks.billing_first_name || '',
			billing_last_name: readDomValue( [ '#billing_last_name', '#billing-last_name' ] ) || blocks.billing_last_name || '',
			billing_phone: readDomValue( [ '#billing_phone', '#billing-phone' ] ) || blocks.billing_phone || '',
			billing_country: readDomValue( [ '#billing_country', '#billing-country' ] ) || blocks.billing_country || '',
			billing_city: readDomValue( [ '#billing_city', '#billing-city' ] ) || blocks.billing_city || '',
			billing_company: readDomValue( [ '#billing_company', '#billing-company' ] ) || blocks.billing_company || '',
			billing_address_1: readDomValue( [ '#billing_address_1', '#billing-address_1' ] ) || blocks.billing_address_1 || '',
			billing_address_2: readDomValue( [ '#billing_address_2', '#billing-address_2' ] ) || blocks.billing_address_2 || '',
			billing_state: readDomValue( [ '#billing_state', '#billing-state' ] ) || blocks.billing_state || '',
			billing_postcode: readDomValue( [ '#billing_postcode', '#billing-postcode' ] ) || blocks.billing_postcode || '',
			shipping_first_name: readDomValue( [ '#shipping_first_name', '#shipping-first_name' ] ) || blocks.shipping_first_name || '',
			shipping_last_name: readDomValue( [ '#shipping_last_name', '#shipping-last_name' ] ) || blocks.shipping_last_name || '',
			shipping_company: readDomValue( [ '#shipping_company', '#shipping-company' ] ) || blocks.shipping_company || '',
			shipping_country: readDomValue( [ '#shipping_country', '#shipping-country' ] ) || blocks.shipping_country || '',
			shipping_address_1: readDomValue( [ '#shipping_address_1', '#shipping-address_1' ] ) || blocks.shipping_address_1 || '',
			shipping_address_2: readDomValue( [ '#shipping_address_2', '#shipping-address_2' ] ) || blocks.shipping_address_2 || '',
			shipping_city: readDomValue( [ '#shipping_city', '#shipping-city' ] ) || blocks.shipping_city || '',
			shipping_state: readDomValue( [ '#shipping_state', '#shipping-state' ] ) || blocks.shipping_state || '',
			shipping_postcode: readDomValue( [ '#shipping_postcode', '#shipping-postcode' ] ) || blocks.shipping_postcode || '',
			order_comments: readDomValue( [ '#order_comments', '.wc-block-checkout__add-note textarea' ] ),
			coupon_code: readDomValue( [ '#coupon_code', '#wc-block-components-totals-coupon__input-0' ] ),
			wpnonce: classicNonce || config.wcj_ca_nonce || '',
			wcj_ca_nonce: config.wcj_ca_nonce || '',
		};
	}

	function sendCapture() {
		var payload = collectCheckoutData();
		if ( ! payload ) {
			return;
		}
		var hash = JSON.stringify( [
			payload.billing_email,
			payload.billing_first_name,
			payload.billing_last_name,
			payload.billing_phone,
			payload.billing_country,
			payload.billing_postcode,
			payload.coupon_code,
		] );
		if ( hash === lastPayloadHash ) {
			return;
		}
		lastPayloadHash = hash;
		$.post( config.ajax_url, payload );
	}

	function scheduleCapture() {
		window.clearTimeout( debounceTimer );
		debounceTimer = window.setTimeout( sendCapture, 600 );
	}

	$( document ).on(
		'input change blur',
		'#billing_email, #billing_phone, #email, input[type="email"], input.input-text, textarea.input-text, select, .wc-block-checkout input, .wc-block-checkout select, .wc-block-checkout textarea',
		scheduleCapture
	);

	$( document ).on( 'updated_checkout', scheduleCapture );

	if ( window.wp && window.wp.data && typeof window.wp.data.subscribe === 'function' ) {
		window.wp.data.subscribe( function () {
			scheduleCapture();
		} );
	}

	window.setTimeout( sendCapture, 1000 );
} );
