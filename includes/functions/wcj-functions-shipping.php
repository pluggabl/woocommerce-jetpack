<?php
/**
 * Booster for WooCommerce - Functions - Shipping
 *
 * @version 6.0.6
 * @since   3.5.0
 * @author  Pluggabl LLC.
 * @package Booster_For_WooCommerce/functions
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wcj_get_shipping_time_table' ) ) {
	/**
	 * Wcj_get_shipping_time_table.
	 *
	 * @version 3.5.0
	 * @since   3.5.0
	 * @todo    customizable `$method_title` format
	 * @todo    predefined `$matching_zone_id` (i.e. `$atts['shipping_zone_id']`)
	 * @todo    all zones (i.e. no `$matching_zone_id`)
	 * @todo    customizable final message
	 * @todo    check for "Shipping Time" module to be enabled
	 * @todo    time in hours (i.e. not days)
	 * @todo    check for `WC()` etc. to exist
	 * @param bool $do_use_shipping_instances use shipping instances.
	 * @param int  $option_id_shipping_class shipping class option id.
	 */
	function wcj_get_shipping_time_table( $do_use_shipping_instances, $option_id_shipping_class ) {
		$shipping_methods = ( $do_use_shipping_instances ? wcj_get_shipping_methods_instances( true ) : WC()->shipping()->load_shipping_methods() );
		$matching_zone_id = wcj_get_customer_shipping_matching_zone_id();
		$table_data       = array();
		foreach ( $shipping_methods as $method ) {
			if ( $do_use_shipping_instances && $method['zone_id'] !== (int) $matching_zone_id ) {
				continue;
			}
			$option_id_shipping_method = ( $do_use_shipping_instances ? 'instance_' . $method['shipping_method_instance_id'] : $method->id );
			$option_id                 = 'wcj_shipping_time_' . $option_id_shipping_method . $option_id_shipping_class;
			$time                      = wcj_get_option( $option_id, '' );
			if ( '' !== ( $time ) ) {
				$method_title = ( $do_use_shipping_instances ? $method['zone_name'] . ': ' . $method['shipping_method_title'] : $method->get_method_title() );
				/* translators: %s: search term */
				$table_data[] = array( $method_title, sprintf( __( '%s day(s)' ), $time ) );
			}
		}
		return ( empty( $table_data ) ? '' : wcj_get_table_html( $table_data, array( 'table_heading_type' => 'vertical' ) ) );
	}
}

if ( ! function_exists( 'wcj_get_customer_shipping_matching_zone_id' ) ) {
	/**
	 * Wcj_get_customer_shipping_matching_zone_id.
	 *
	 * @version 6.0.1
	 * @since   3.5.0
	 * @todo    (maybe) move to `wcj-functions-users.php`
	 * @todo    (maybe) add `wcj_get_customer_shipping_destination()` function
	 */
	function wcj_get_customer_shipping_matching_zone_id() {
		$package = false;
		if ( is_user_logged_in() ) {
			$current_user = wp_get_current_user();
			$meta         = get_user_meta( $current_user->ID, 'shipping_country', true );
			if ( '' !== ( $meta ) ) {
				$package                            = array();
				$package['destination']['country']  = $meta;
				$package['destination']['state']    = get_user_meta( $current_user->ID, 'shipping_state', true );
				$package['destination']['postcode'] = '';
			}
		}
		if ( false === $package ) {
			$package                            = array();
			$package['destination']             = wc_get_customer_default_location();
			$package['destination']['postcode'] = '';
		}
		$data_store = WC_Data_Store::load( 'shipping-zone' );
		return $data_store->get_zone_id_from_package( $package );
	}
}

if ( ! function_exists( 'wcj_get_product_shipping_class_term_id' ) ) {
	/**
	 * Wcj_get_product_shipping_class_term_id.
	 *
	 * @version 3.5.0
	 * @since   3.5.0
	 * @todo    (maybe) move to `wcj-functions-products.php`
	 * @param Array $_product Get products.
	 */
	function wcj_get_product_shipping_class_term_id( $_product ) {
		$product_shipping_class = $_product->get_shipping_class();
		if ( '' !== $product_shipping_class ) {
			foreach ( WC()->shipping->get_shipping_classes() as $shipping_class ) {
				if ( $product_shipping_class === $shipping_class->slug ) {
					return $shipping_class->term_id;
				}
			}
		}
		return 0;
	}
}

if ( ! function_exists( 'wcj_get_shipping_classes' ) ) {
	/**
	 * Wcj_get_shipping_classes.
	 *
	 * @version 3.5.0
	 * @since   3.5.0
	 * @param bool $include_empty_shipping_class empty shipping class.
	 */
	function wcj_get_shipping_classes( $include_empty_shipping_class = true ) {
		$shipping_classes      = WC()->shipping->get_shipping_classes();
		$shipping_classes_data = array();
		foreach ( $shipping_classes as $shipping_class ) {
			$shipping_classes_data[ $shipping_class->term_id ] = $shipping_class->name;
		}
		if ( $include_empty_shipping_class ) {
			$shipping_classes_data[0] = __( 'No shipping class', 'woocommerce' );
		}
		return $shipping_classes_data;
	}
}

if ( ! function_exists( 'wcj_get_shipping_methods' ) ) {
	/**
	 * Wcj_get_shipping_methods.
	 *
	 * @version 3.5.0
	 * @since   3.5.0
	 */
	function wcj_get_shipping_methods() {
		$shipping_methods = array();
		foreach ( WC()->shipping()->load_shipping_methods() as $method ) {
			$shipping_methods[ $method->id ] = $method->get_method_title();
		}
		return $shipping_methods;
	}
}

if ( ! function_exists( 'wcj_get_shipping_zones' ) ) {
	/**
	 * Wcj_get_shipping_zones.
	 *
	 * @version 3.5.0
	 * @since   3.5.0
	 * @param bool $include_empty_zone empty shipping zone.
	 */
	function wcj_get_shipping_zones( $include_empty_zone = true ) {
		$zones = WC_Shipping_Zones::get_zones();
		if ( $include_empty_zone ) {
			$zone                                = new WC_Shipping_Zone( 0 );
			$zones[ $zone->get_id() ]            = $zone->get_data();
			$zones[ $zone->get_id() ]['zone_id'] = $zone->get_id();
			$zones[ $zone->get_id() ]['formatted_zone_location'] = $zone->get_formatted_location();
			$zones[ $zone->get_id() ]['shipping_methods']        = $zone->get_shipping_methods();
		}
		return $zones;
	}
}

if ( ! function_exists( 'wcj_get_shipping_methods_instances' ) ) {
	/**
	 * Wcj_get_shipping_methods_instances.
	 *
	 * @version 3.5.0
	 * @since   3.5.0
	 * @param bool $full_data shipping method full data.
	 */
	function wcj_get_shipping_methods_instances( $full_data = false ) {
		$shipping_methods = array();
		foreach ( wcj_get_shipping_zones() as $zone_id => $zone_data ) {
			foreach ( $zone_data['shipping_methods'] as $shipping_method ) {
				if ( $full_data ) {
					$shipping_methods[ $shipping_method->instance_id ] = array(
						'zone_id'                     => $zone_id,
						'zone_name'                   => $zone_data['zone_name'],
						'formatted_zone_location'     => $zone_data['formatted_zone_location'],
						'shipping_method_title'       => $shipping_method->title,
						'shipping_method_id'          => $shipping_method->id,
						'shipping_method_instance_id' => $shipping_method->instance_id,
					);
				} else {
					$shipping_methods[ $shipping_method->instance_id ] = $zone_data['zone_name'] . ': ' . $shipping_method->title;
				}
			}
		}
		return $shipping_methods;
	}
}

if ( ! function_exists( 'wcj_get_woocommerce_package_rates_module_filter_priority' ) ) {
	/**
	 * Wcj_get_woocommerce_package_rates_module_filter_priority.
	 *
	 * @version 6.0.6
	 * @since   3.2.4
	 * @todo    add `shipping_by_order_amount` module
	 * @param int $module_id Get module id.
	 */
	function wcj_get_woocommerce_package_rates_module_filter_priority( $module_id ) {
		$modules_priorities = array(
			'shipping_options_hide_free_shipping' => PHP_INT_MAX,
			'shipping_by_products'                => PHP_INT_MAX - 100,
			'shipping_by_user_role'               => PHP_INT_MAX - 100,
			'shipping_by_cities'                  => PHP_INT_MAX - 100,
		);
		$priority           = wcj_get_option( 'wcj_' . $module_id . '_filter_priority', 0 );
		return ( '0' !== ( (string) $priority ) ?
			$priority :
			( isset( $modules_priorities[ $module_id ] ) ? $modules_priorities[ $module_id ] : PHP_INT_MAX )
		);
	}
}

if ( ! function_exists( 'wcj_get_left_to_free_shipping_data' ) ) {
	/**
	 * Compute structured Left-to-Free-Shipping state for Classic and Blocks surfaces.
	 *
	 * @version 10.2.0
	 * @since   10.2.0
	 * @param float|int $multiply_by Optional currency/amount multiplier.
	 * @return array<string, mixed>
	 */
	function wcj_get_left_to_free_shipping_data( $multiply_by = 1 ) {
		$state = array(
			'has_threshold'    => false,
			'reached'          => false,
			'min_amount'       => 0.0,
			'cart_total'       => 0.0,
			'left_amount'      => 0.0,
			'percentage'       => 0,
			'left_percentage'  => 100,
			'free_method_open' => false,
		);

		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return $state;
		}

		// Check if free shipping is already available in calculated packages.
		if ( WC()->shipping ) {
			$packages = WC()->shipping->get_packages();
			if ( is_array( $packages ) && ! empty( $packages ) ) {
				foreach ( $packages as $package ) {
					$available_shipping_methods = isset( $package['rates'] ) ? $package['rates'] : array();
					if ( wcj_is_module_enabled( 'shipping_by_user_role' ) && isset( w_c_j()->all_modules['shipping_by_user_role'] ) ) {
						$available_shipping_methods = w_c_j()->all_modules['shipping_by_user_role']->available_shipping_methods( $available_shipping_methods, false );
					}
					if ( is_array( $available_shipping_methods ) ) {
						foreach ( $available_shipping_methods as $available_shipping_method ) {
							$method_id = ( WCJ_IS_WC_VERSION_BELOW_3_2_0 ? $available_shipping_method->method_id : $available_shipping_method->get_method_id() );
							if ( 'free_shipping' === $method_id ) {
								$state['has_threshold']    = true;
								$state['reached']          = true;
								$state['percentage']       = 100;
								$state['left_percentage']  = 0;
								$state['free_method_open'] = true;
								return $state;
							}
						}
					}
				}
			}
		}

		// Resolve minimum free shipping threshold.
		$min_free_shipping_amount = 0.0;
		if ( version_compare( WCJ_WC_VERSION, '2.6.0', '<' ) ) {
			$free_shipping = new WC_Shipping_Free_Shipping();
			if ( in_array( $free_shipping->requires, array( 'min_amount', 'either', 'both' ), true ) ) {
				$min_free_shipping_amount = (float) $free_shipping->min_amount;
			}
		} else {
			if ( class_exists( 'WC_Shipping_Legacy_Free_Shipping' ) ) {
				$legacy_free_shipping = new WC_Shipping_Legacy_Free_Shipping();
				if ( 'yes' === $legacy_free_shipping->enabled && in_array( $legacy_free_shipping->requires, array( 'min_amount', 'either', 'both' ), true ) ) {
					$min_free_shipping_amount = (float) $legacy_free_shipping->min_amount;
				}
			}
			if ( $min_free_shipping_amount <= 0.0 ) {
				$wc_shipping = WC()->shipping;
				$wc_cart     = WC()->cart;
				if ( $wc_shipping && $wc_cart && $wc_shipping->enabled ) {
					$packages = $wc_cart->get_shipping_packages();
					if ( is_array( $packages ) && ! empty( $packages ) ) {
						$shipping_methods = $wc_shipping->load_shipping_methods( $packages[0] );
						if ( wcj_is_module_enabled( 'shipping_by_user_role' ) && isset( w_c_j()->all_modules['shipping_by_user_role'] ) ) {
							$shipping_methods = w_c_j()->all_modules['shipping_by_user_role']->available_shipping_methods( $shipping_methods, false );
						}
						if ( is_array( $shipping_methods ) ) {
							foreach ( $shipping_methods as $shipping_method ) {
								if ( is_object( $shipping_method ) && 'yes' === $shipping_method->enabled && 0 !== (int) $shipping_method->instance_id ) {
									if ( 'WC_Shipping_Free_Shipping' === get_class( $shipping_method ) ) {
										if ( in_array( $shipping_method->requires, array( 'min_amount', 'either', 'both' ), true ) ) {
											$min_free_shipping_amount = (float) $shipping_method->min_amount;
											break;
										}
									}
								}
							}
						}
					}
				}
			}
		}

		$adv_raw = get_option( 'wcj_shipping_left_to_free_advanced_min_amount', '' );
		if ( is_scalar( $adv_raw ) && '' !== trim( (string) $adv_raw ) ) {
			$adv_decimal = function_exists( 'wc_format_decimal' ) ? wc_format_decimal( (string) $adv_raw ) : trim( (string) $adv_raw );
			if ( '' !== $adv_decimal && is_numeric( $adv_decimal ) && (float) $adv_decimal > 0.0 ) {
				$min_free_shipping_amount = (float) $adv_decimal;
			}
		}

		if ( $min_free_shipping_amount <= 0.0 ) {
			return $state;
		}

		$total                                = (float) WC()->cart->get_displayed_subtotal();
		$is_cart_display_prices_including_tax = ( WCJ_IS_WC_VERSION_BELOW_3_3_0 ?
			( 'incl' === WC()->cart->tax_display_cart ) : WC()->cart->display_prices_including_tax() );
		if ( $is_cart_display_prices_including_tax ) {
			$total = round( $total - ( (float) WC()->cart->get_discount_total() + (float) WC()->cart->get_discount_tax() ), wc_get_price_decimals() );
		} else {
			$total = round( $total - (float) WC()->cart->get_discount_total(), wc_get_price_decimals() );
		}
		$total = max( 0.0, (float) $total );

		$multiplier               = is_numeric( $multiply_by ) ? (float) $multiply_by : 1.0;
		$left_raw                 = max( 0.0, $min_free_shipping_amount - $total );
		$reached                  = ( $total >= $min_free_shipping_amount );
		$left_pct                 = $reached ? 0 : (int) round( min( 100, max( 0, ( $left_raw / $min_free_shipping_amount ) * 100 ) ) );
		$cart_pct                 = $reached ? 100 : ( 100 - $left_pct );
		$state['has_threshold']   = true;
		$state['reached']         = $reached;
		$state['min_amount']      = $min_free_shipping_amount * $multiplier;
		$state['cart_total']      = $total * $multiplier;
		$state['left_amount']     = $left_raw * $multiplier;
		$state['percentage']      = $cart_pct;
		$state['left_percentage'] = $left_pct;

		return $state;
	}
}

if ( ! function_exists( 'wcj_get_left_to_free_shipping' ) ) {
	/**
	 * Wcj_get_left_to_free_shipping.
	 *
	 * @version 10.2.0
	 * @since   2.4.4
	 * @return  string
	 * @todo    (maybe) go through all packages instead of only `$packages[0]`
	 * @param string $content Get content.
	 * @param int    $multiply_by shipping multiply by.
	 */
	function wcj_get_left_to_free_shipping( $content, $multiply_by = 1 ) {
		$state = wcj_get_left_to_free_shipping_data( $multiply_by );
		if ( ! $state['has_threshold'] ) {
			return '';
		}
		if ( $state['reached'] ) {
			return do_shortcode( wcj_get_option( 'wcj_shipping_left_to_free_info_content_reached', __( 'You have Free delivery', 'woocommerce-jetpack' ) ) );
		}
		return wcj_handle_replacements(
			array(
				'%left_to_free%'             => wc_price( $state['left_amount'] ),
				'%free_shipping_min_amount%' => wc_price( $state['min_amount'] ),
				'%cart_total%'               => wc_price( $state['cart_total'] ),
			),
			( '' === $content ? __( '%left_to_free% away from free shipping', 'woocommerce-jetpack' ) : $content )
		);
	}
}
