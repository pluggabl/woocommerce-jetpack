/**
 * Booster for WooCommerce - Left to Free Shipping Cart & Checkout Blocks Slot.
 *
 * Uses WooCommerce Blocks ExperimentalOrderMeta with context filtering to respect
 * separate Cart vs Checkout settings, Elite-only progress bars, accessible
 * role="progressbar" attributes, and high-contrast text positioned below the bar.
 *
 * @since 10.2.0
 */
( function ( window ) {
	'use strict';

	var wc = window.wc;
	var wp = window.wp;
	if (
		! wc ||
		! wc.blocksCheckout ||
		! wc.blocksCheckout.ExperimentalOrderMeta ||
		! wp ||
		! wp.element ||
		! wp.plugins ||
		typeof wp.plugins.registerPlugin !== 'function'
	) {
		return;
	}

	var createElement = wp.element.createElement;
	var ExperimentalOrderMeta = wc.blocksCheckout.ExperimentalOrderMeta;
	var NAMESPACE = 'booster-wcj-free-shipping';

	function FreeShippingBanner( props ) {
		var context = props && props.context ? String( props.context ) : '';
		var extensions = props && props.extensions ? props.extensions : {};
		var data = extensions[ NAMESPACE ];

		if ( ! data || ! data.has_threshold ) {
			return null;
		}

		var isCart = context === 'woocommerce/cart';
		var isCheckout = context === 'woocommerce/checkout';
		if ( ! isCart && ! isCheckout ) {
			return null;
		}

		if ( isCart && ! data.cart_enabled ) {
			return null;
		}
		if ( isCheckout && ! data.checkout_enabled ) {
			return null;
		}

		var message = isCart ? data.cart_message : data.checkout_message;
		if ( ! message || String( message ).trim() === '' ) {
			return null;
		}

		var showBar = isCart ? Boolean( data.progress_bar_cart ) : Boolean( data.progress_bar_checkout );
		var pct = Math.max( 0, Math.min( 100, Number( data.percentage || 0 ) ) );
		var fillColor = data.progress_color || '#6495ED';
		var trackColor = data.progress_bg || '#e5e5e5';

		var children = [];
		if ( showBar ) {
			children.push(
				createElement(
					'div',
					{
						key: 'bar',
						role: 'progressbar',
						'aria-valuenow': pct,
						'aria-valuemin': 0,
						'aria-valuemax': 100,
						'aria-label': message,
						style: {
							width: '100%',
							height: '10px',
							borderRadius: '999px',
							backgroundColor: trackColor,
							overflow: 'hidden',
							marginBottom: '8px',
						},
					},
					createElement( 'div', {
						style: {
							width: pct + '%',
							height: '100%',
							backgroundColor: fillColor,
							borderRadius: '999px',
							transition: 'width 0.25s ease',
						},
					} )
				)
			);
		}

		children.push(
			createElement(
				'div',
				{
					key: 'text',
					style: {
						fontSize: '0.9em',
						lineHeight: '1.4',
						wordBreak: 'break-word',
					},
				},
				String( message )
			)
		);

		return createElement(
			'div',
			{
				className: 'wcj-blocks-free-shipping-banner',
				style: {
					padding: '12px 16px',
					margin: '12px 0',
					border: '1px solid rgba(0, 0, 0, 0.1)',
					borderRadius: '6px',
					boxSizing: 'border-box',
					width: '100%',
				},
			},
			children
		);
	}

	function FreeShippingSlot() {
		return createElement(
			ExperimentalOrderMeta,
			null,
			createElement( FreeShippingBanner, null )
		);
	}

	wp.plugins.registerPlugin( 'wcj-left-to-free-shipping-blocks', {
		render: FreeShippingSlot,
		scope: 'woocommerce-checkout',
	} );
} )( window );
