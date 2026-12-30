/**
 * Booster for WooCommerce - EU VAT Number Checkout Block Companion Script.
 *
 * Handles billing-country EU visibility/clearing, debounced live VIES validation,
 * accessible role="status" inline feedback, and Checkout Block cart totals refresh.
 *
 * @since 10.2.0
 */
( function ( window, document ) {
	'use strict';

	var wc = window.wc;
	if ( ! wc || ! wc.wcSettings || typeof wc.wcSettings.getSetting !== 'function' ) {
		return;
	}

	var settings = wc.wcSettings.getSetting( 'wcj_eu_vat_number_data', {} ) || {};
	if ( ! settings.ajaxUrl || ! settings.fieldId ) {
		return;
	}

	var euCountries = Array.isArray( settings.euCountries ) ? settings.euCountries : [];
	var debounceTimer = null;
	var lastValidatedKey = '';
	var lastCountry = '';
	var activeRequest = null;

	function findVatInput() {
		return (
			document.getElementById( 'contact-booster-wcj-eu-vat-number' ) ||
			document.querySelector( 'input[id*="booster-wcj-eu-vat-number"]' ) ||
			document.querySelector( 'input[name*="eu-vat-number"]' )
		);
	}

	function findVatWrapper( input ) {
		if ( ! input ) {
			return null;
		}
		return input.closest( '.wc-block-components-text-input' ) || input.parentElement;
	}

	function ensureStatusEl( input ) {
		var wrapper = findVatWrapper( input );
		if ( ! wrapper ) {
			return null;
		}
		var el = document.getElementById( 'wcj-eu-vat-blocks-status' );
		if ( ! el ) {
			el = document.createElement( 'div' );
			el.id = 'wcj-eu-vat-blocks-status';
			el.setAttribute( 'role', 'status' );
			el.setAttribute( 'aria-live', 'polite' );
			el.style.marginTop = '6px';
			el.style.fontSize = '0.875em';
			wrapper.insertAdjacentElement( 'afterend', el );
		}
		return el;
	}

	function setStatusText( input, text, state ) {
		var el = ensureStatusEl( input );
		if ( ! el ) {
			return;
		}
		el.textContent = text || '';
		if ( state === 'error' ) {
			el.style.color = '#cc1818';
		} else if ( state === 'valid' ) {
			el.style.color = '#1e7e34';
		} else {
			el.style.color = '';
		}
	}

	function getBillingAndShippingCountry() {
		var billing = '';
		var shipping = '';
		try {
			if ( window.wp && window.wp.data && typeof window.wp.data.select === 'function' ) {
				var cartSelect = window.wp.data.select( 'wc/store/cart' );
				if ( cartSelect && typeof cartSelect.getCustomerData === 'function' ) {
					var customer = cartSelect.getCustomerData();
					if ( customer && customer.billingAddress && customer.billingAddress.country ) {
						billing = String( customer.billingAddress.country ).toUpperCase();
					}
					if ( customer && customer.shippingAddress && customer.shippingAddress.country ) {
						shipping = String( customer.shippingAddress.country ).toUpperCase();
					}
				}
			}
		} catch ( e ) {
			// Fall back to DOM selectors below.
		}
		if ( ! billing ) {
			var billingSelect = document.querySelector( '#billing-country, select[id*="billing-country"]' );
			if ( billingSelect && billingSelect.value ) {
				billing = String( billingSelect.value ).toUpperCase();
			}
		}
		if ( ! shipping ) {
			shipping = billing;
		}
		return { billing: billing, shipping: shipping };
	}

	function clearAdditionalFieldValue( input ) {
		if ( input && input.value !== '' ) {
			input.value = '';
		}
		try {
			if ( window.wp && window.wp.data && typeof window.wp.data.dispatch === 'function' ) {
				var checkoutDispatch = window.wp.data.dispatch( 'wc/store/checkout' );
				if ( checkoutDispatch && typeof checkoutDispatch.setAdditionalFields === 'function' ) {
					var patch = {};
					patch[ settings.fieldId ] = '';
					checkoutDispatch.setAdditionalFields( patch );
				}
			}
		} catch ( e ) {
			// Ignore if store API action is unavailable.
		}
	}

	function refreshBlocksCartTotals() {
		try {
			if ( wc.blocksCheckout && typeof wc.blocksCheckout.extensionCartUpdate === 'function' ) {
				wc.blocksCheckout.extensionCartUpdate( {
					namespace: 'wcj_eu_vat_number',
					data: { refresh: true },
				} ).catch( function () {} );
				return;
			}
			if ( window.wp && window.wp.data && typeof window.wp.data.dispatch === 'function' ) {
				var cartDispatch = window.wp.data.dispatch( 'wc/store/cart' );
				if ( cartDispatch && typeof cartDispatch.invalidateResolutionForStore === 'function' ) {
					cartDispatch.invalidateResolutionForStore();
				}
			}
		} catch ( e ) {
			// Ignore refresh errors.
		}
	}

	function runValidation( vatValue, billingCountry, shippingCountry, input ) {
		var cleanVat = String( vatValue || '' ).trim();
		var key = cleanVat + '|' + billingCountry + '|' + shippingCountry;
		if ( key === lastValidatedKey ) {
			return;
		}
		lastValidatedKey = key;

		if ( activeRequest && typeof activeRequest.abort === 'function' ) {
			activeRequest.abort();
		}

		if ( cleanVat === '' ) {
			setStatusText( input, '', 'neutral' );
		} else if ( settings.addProgressText ) {
			setStatusText( input, settings.progressTextValidating || 'Validating VAT. Please wait...', 'neutral' );
		}

		var body = new window.URLSearchParams();
		body.append( 'action', 'wcj_validate_eu_vat_number' );
		body.append( '_wpnonce', settings.nonce || '' );
		body.append( 'wcj_eu_vat_number_to_check', cleanVat );
		body.append( 'wcj_eu_country_to_check', billingCountry );
		body.append( 'wcj_eu_shipping_country_to_check', shippingCountry );

		var controller = typeof window.AbortController === 'function' ? new window.AbortController() : null;
		activeRequest = controller;

		window.fetch( settings.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString(),
			signal: controller ? controller.signal : undefined,
		} )
			.then( function ( res ) {
				return res.json();
			} )
			.then( function ( data ) {
				if ( ! data || typeof data.result === 'undefined' ) {
					return;
				}
				if ( cleanVat === '' ) {
					setStatusText( input, '', 'neutral' );
				} else if ( String( data.result ) === '1' ) {
					setStatusText(
						input,
						settings.addProgressText ? ( settings.progressTextValid || 'VAT is valid.' ) : '',
						'valid'
					);
				} else if ( String( data.result ) === '0' ) {
					setStatusText( input, settings.progressTextNotValid || 'VAT is not valid.', 'error' );
				} else if ( String( data.result ) === '2' ) {
					setStatusText(
						input,
						settings.progressTextValidationFailed || "We couldn't verify this VAT number right now. You can order with VAT included, or try again in a few minutes.",
						'neutral'
					);
				} else {
					setStatusText( input, settings.progressTextValidationFailed || 'Validation failed. Please try again.', 'error' );
				}
				refreshBlocksCartTotals();
			} )
			.catch( function () {
				// Ignore aborted requests.
			} );
	}

	var isSyncingVisibility = false;

	function syncVisibilityAndState() {
		if ( isSyncingVisibility ) {
			return;
		}
		var input = findVatInput();
		if ( ! input ) {
			return;
		}
		isSyncingVisibility = true;
		try {
			var wrapper = findVatWrapper( input );
			var countries = getBillingAndShippingCountry();
			var prevCountry = lastCountry;
			lastCountry = countries.billing;
			var isEu = countries.billing === '' || euCountries.indexOf( countries.billing ) !== -1;

			if ( settings.showForEuOnly && countries.billing !== '' && ! isEu ) {
				if ( wrapper ) {
					wrapper.style.display = 'none';
				}
				var statusEl = document.getElementById( 'wcj-eu-vat-blocks-status' );
				if ( statusEl ) {
					statusEl.style.display = 'none';
					statusEl.textContent = '';
				}
				var hadValue = input.value !== '';
				if ( hadValue ) {
					clearAdditionalFieldValue( input );
				}
				if ( hadValue || prevCountry !== countries.billing ) {
					runValidation( '', countries.billing, countries.shipping, input );
				}
			} else {
				if ( wrapper ) {
					wrapper.style.display = '';
				}
				var shownStatusEl = document.getElementById( 'wcj-eu-vat-blocks-status' );
				if ( shownStatusEl ) {
					shownStatusEl.style.display = '';
				}
				if ( settings.validate && prevCountry && prevCountry !== countries.billing && input.value.trim() !== '' ) {
					runValidation( input.value, countries.billing, countries.shipping, input );
				}
			}
		} finally {
			isSyncingVisibility = false;
		}
	}

	document.addEventListener( 'input', function ( event ) {
		var input = findVatInput();
		if ( ! input || event.target !== input || ! settings.validate ) {
			return;
		}
		window.clearTimeout( debounceTimer );
		debounceTimer = window.setTimeout( function () {
			var countries = getBillingAndShippingCountry();
			runValidation( input.value, countries.billing, countries.shipping, input );
		}, 800 );
	} );

	if ( window.wp && window.wp.data && typeof window.wp.data.subscribe === 'function' ) {
		window.wp.data.subscribe( function () {
			syncVisibilityAndState();
		} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', function () {
			window.setTimeout( syncVisibilityAndState, 400 );
		} );
	} else {
		window.setTimeout( syncVisibilityAndState, 400 );
	}
} )( window, document );
