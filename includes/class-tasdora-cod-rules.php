<?php
/**
 * Cash on delivery fee and rules.
 *
 * @package Tasdora
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Decides where cash on delivery is offered (area, shipping method, products, customer role and
 * order amount) and adds an optional COD fee. Works with the classic and the block checkout.
 */
class Tasdora_Cod_Rules {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_cart_calculate_fees', array( __CLASS__, 'add_fee' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'scripts' ), 20 );
		add_action( 'woocommerce_blocks_loaded', array( __CLASS__, 'register_update_callback' ) );
		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			self::register_update_callback();
		}
	}

	// ---------------------------------------------------------------------
	// Choices for the settings page.
	// ---------------------------------------------------------------------

	/**
	 * States and provinces of the countries the store sells to.
	 *
	 * @return array "CC:STATE" => "Country – State".
	 */
	public static function state_choices() {
		if ( ! function_exists( 'WC' ) || ! WC()->countries ) {
			return array();
		}
		$countries = WC()->countries->get_allowed_countries();
		if ( count( $countries ) > 15 ) {
			$base      = WC()->countries->get_base_country();
			$countries = array( $base => WC()->countries->countries[ $base ] );
		}
		$out = array();
		foreach ( $countries as $code => $name ) {
			$states = WC()->countries->get_states( $code );
			if ( is_array( $states ) ) {
				foreach ( $states as $state => $state_name ) {
					$out[ $code . ':' . $state ] = $name . ' – ' . $state_name;
				}
			}
		}
		return $out;
	}

	/**
	 * Shipping methods.
	 *
	 * @return array Method ID => title.
	 */
	public static function shipping_choices() {
		if ( ! function_exists( 'WC' ) || ! WC()->shipping() ) {
			return array();
		}
		$out = array();
		foreach ( WC()->shipping()->get_shipping_methods() as $id => $method ) {
			$out[ $id ] = $method->get_method_title();
		}
		return $out;
	}

	/**
	 * Product categories.
	 *
	 * @return array Term ID => name.
	 */
	public static function category_choices() {
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'number'     => 300,
			)
		);
		$out   = array();
		if ( is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				$out[ $term->term_id ] = $term->name;
			}
		}
		return $out;
	}

	/**
	 * User roles, plus guests.
	 *
	 * @return array Role => name.
	 */
	public static function role_choices() {
		$out = array( 'guest' => __( 'Guests (not logged in)', 'tasdora' ) );
		foreach ( wp_roles()->get_names() as $role => $name ) {
			$out[ $role ] = translate_user_role( $name );
		}
		return $out;
	}

	// ---------------------------------------------------------------------
	// Rules.
	// ---------------------------------------------------------------------

	/**
	 * What the rules look at, from the cart and the customer.
	 *
	 * @return array|null Context, or null when there is no cart.
	 */
	public static function context_from_cart() {
		if ( ! function_exists( 'WC' ) || ! WC()->cart || ! WC()->customer ) {
			return null;
		}
		$c        = WC()->customer;
		$shipping = WC()->cart->needs_shipping() && '' !== $c->get_shipping_country();
		$methods  = array();
		foreach ( (array) ( WC()->session ? WC()->session->get( 'chosen_shipping_methods' ) : array() ) as $rate ) {
			$methods[] = strtok( (string) $rate, ':' );
		}
		$categories = array();
		foreach ( WC()->cart->get_cart() as $item ) {
			$product_id = ! empty( $item['product_id'] ) ? (int) $item['product_id'] : 0;
			$categories = array_merge( $categories, $product_id ? wc_get_product_cat_ids( $product_id ) : array() );
		}
		$user = wp_get_current_user();
		return array(
			'country'    => $shipping ? $c->get_shipping_country() : $c->get_billing_country(),
			'state'      => $shipping ? $c->get_shipping_state() : $c->get_billing_state(),
			'city'       => $shipping ? $c->get_shipping_city() : $c->get_billing_city(),
			'postcode'   => $shipping ? $c->get_shipping_postcode() : $c->get_billing_postcode(),
			'methods'    => array_filter( $methods ),
			'categories' => array_map( 'intval', array_unique( $categories ) ),
			'roles'      => $user->exists() ? (array) $user->roles : array( 'guest' ),
			'amount'     => (float) WC()->cart->get_cart_contents_total() + (float) WC()->cart->get_cart_contents_tax() + (float) WC()->cart->get_shipping_total() + (float) WC()->cart->get_shipping_tax(),
		);
	}

	/**
	 * What the rules look at, from an order.
	 *
	 * @param WC_Order $order Order.
	 * @return array
	 */
	public static function context_from_order( $order ) {
		$shipping   = '' !== $order->get_shipping_country();
		$methods    = array();
		$categories = array();
		foreach ( $order->get_shipping_methods() as $item ) {
			$methods[] = $item->get_method_id();
		}
		foreach ( $order->get_items() as $item ) {
			$product_id = (int) $item->get_product_id();
			$categories = array_merge( $categories, $product_id ? wc_get_product_cat_ids( $product_id ) : array() );
		}
		$user = $order->get_user();
		$fees = 0.0;
		foreach ( $order->get_fees() as $fee ) {
			if ( self::is_our_fee( $fee ) ) {
				$fees += (float) $fee->get_total() + (float) $fee->get_total_tax();
			}
		}
		return array(
			'country'    => $shipping ? $order->get_shipping_country() : $order->get_billing_country(),
			'state'      => $shipping ? $order->get_shipping_state() : $order->get_billing_state(),
			'city'       => $shipping ? $order->get_shipping_city() : $order->get_billing_city(),
			'postcode'   => $shipping ? $order->get_shipping_postcode() : $order->get_billing_postcode(),
			'methods'    => array_filter( $methods ),
			'categories' => array_map( 'intval', array_unique( $categories ) ),
			'roles'      => $user ? (array) $user->roles : array( 'guest' ),
			'amount'     => (float) $order->get_total() - $fees,
		);
	}

	/**
	 * Whether cash on delivery is allowed, and if not, why.
	 *
	 * @param array $ctx Context.
	 * @return string "" when allowed, otherwise a reason: min, max, area, shipping, category, role.
	 */
	public static function check( array $ctx ) {
		$s = Tasdora_Settings::all();
		if ( (float) $s['cod_min'] > 0 && $ctx['amount'] < (float) $s['cod_min'] ) {
			return 'min';
		}
		if ( (float) $s['cod_max'] > 0 && $ctx['amount'] > (float) $s['cod_max'] ) {
			return 'max';
		}
		if ( 'all' !== $s['area_mode'] && '' !== (string) $ctx['country'] ) {
			$in = self::in_area( $ctx, $s );
			if ( null !== $in && ( 'only' === $s['area_mode'] ) !== $in ) {
				return 'area';
			}
		}
		if ( 'all' !== $s['ship_mode'] && $s['ship_methods'] && $ctx['methods'] ) {
			$in = (bool) array_intersect( $ctx['methods'], (array) $s['ship_methods'] );
			if ( ( 'only' === $s['ship_mode'] ) !== $in ) {
				return 'shipping';
			}
		}
		if ( $s['no_categories'] && array_intersect( $ctx['categories'], array_map( 'intval', (array) $s['no_categories'] ) ) ) {
			return 'category';
		}
		if ( $s['no_roles'] && array_intersect( $ctx['roles'], (array) $s['no_roles'] ) ) {
			return 'role';
		}
		/**
		 * Filters whether cash on delivery is allowed.
		 *
		 * @param string $reason "" when allowed, otherwise a reason.
		 * @param array  $ctx    Cart or order details.
		 */
		return (string) apply_filters( 'tasdora_cod_rules', '', $ctx );
	}

	/**
	 * Whether the address is in the chosen area.
	 *
	 * @param array $ctx Context.
	 * @param array $s   Settings.
	 * @return bool|null Null when no area is set up.
	 */
	private static function in_area( array $ctx, array $s ) {
		$states    = (array) $s['area_states'];
		$cities    = array_filter( array_map( 'trim', explode( "\n", (string) $s['area_cities'] ) ) );
		$postcodes = array_filter( array_map( 'trim', explode( "\n", (string) $s['area_postcodes'] ) ) );
		if ( ! $states && ! $cities && ! $postcodes ) {
			return null;
		}
		if ( $states && in_array( $ctx['country'] . ':' . $ctx['state'], $states, true ) ) {
			return true;
		}
		$city = self::fold( $ctx['city'] );
		foreach ( $cities as $c ) {
			if ( '' !== $city && self::fold( $c ) === $city ) {
				return true;
			}
		}
		$postcode = strtoupper( str_replace( ' ', '', (string) $ctx['postcode'] ) );
		foreach ( $postcodes as $pattern ) {
			if ( '' !== $postcode && self::postcode_matches( $postcode, strtoupper( str_replace( ' ', '', $pattern ) ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * A city name for comparison: lowercase, without accents and extra spaces.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function fold( $text ) {
		return strtolower( trim( preg_replace( '/\s+/', ' ', remove_accents( (string) $text ) ) ) );
	}

	/**
	 * Whether a postcode matches a pattern: exact, with * wildcards, or a range "54000...54999".
	 *
	 * @param string $postcode Postcode.
	 * @param string $pattern  Pattern.
	 * @return bool
	 */
	public static function postcode_matches( $postcode, $pattern ) {
		if ( false !== strpos( $pattern, '...' ) ) {
			list( $from, $to ) = array_map( 'trim', explode( '...', $pattern, 2 ) );
			return is_numeric( $postcode ) && is_numeric( $from ) && is_numeric( $to ) && (float) $postcode >= (float) $from && (float) $postcode <= (float) $to;
		}
		if ( false !== strpos( $pattern, '*' ) ) {
			return (bool) preg_match( '/^' . str_replace( '\*', '.*', preg_quote( $pattern, '/' ) ) . '$/', $postcode );
		}
		return $postcode === $pattern;
	}

	/**
	 * The message shown when cash on delivery is not allowed.
	 *
	 * @param string $reason Reason from check().
	 * @return string
	 */
	public static function message( $reason ) {
		if ( 'min' === $reason ) {
			/* translators: %s: amount. */
			return sprintf( __( 'Cash on delivery is available for orders from %s. Please choose another payment method.', 'tasdora' ), wp_strip_all_tags( wc_price( (float) Tasdora_Settings::get( 'cod_min' ) ) ) );
		}
		if ( 'max' === $reason ) {
			/* translators: %s: amount. */
			return sprintf( __( 'Cash on delivery is available for orders up to %s. Please choose another payment method.', 'tasdora' ), wp_strip_all_tags( wc_price( (float) Tasdora_Settings::get( 'cod_max' ) ) ) );
		}
		if ( 'area' === $reason ) {
			return __( 'Cash on delivery is not available for this delivery address. Please choose another payment method.', 'tasdora' );
		}
		if ( 'shipping' === $reason ) {
			return __( 'Cash on delivery is not available with this delivery method. Please choose another payment method.', 'tasdora' );
		}
		return __( 'Cash on delivery is not available for this order. Please choose another payment method.', 'tasdora' );
	}

	// ---------------------------------------------------------------------
	// Fee.
	// ---------------------------------------------------------------------

	/**
	 * The name of the fee line.
	 *
	 * @return string
	 */
	public static function fee_label() {
		$label = trim( (string) Tasdora_Settings::get( 'fee_label' ) );
		return '' !== $label ? $label : __( 'Cash on delivery fee', 'tasdora' );
	}

	/**
	 * The fee for an amount.
	 *
	 * @param float $amount Order amount (products and shipping).
	 * @return float 0 when there is no fee.
	 */
	public static function fee_for( $amount ) {
		$s    = Tasdora_Settings::all();
		$free = (float) $s['fee_free_above'];
		if ( 'none' === $s['fee_type'] || (float) $s['fee_amount'] <= 0 || ( $free > 0 && $amount >= $free ) ) {
			return 0.0;
		}
		$fee = 'percent' === $s['fee_type'] ? $amount * (float) $s['fee_amount'] / 100 : (float) $s['fee_amount'];
		return round( $fee, wc_get_price_decimals() );
	}

	/**
	 * Adds the fee to the cart when cash on delivery is chosen.
	 *
	 * @param WC_Cart $cart Cart.
	 */
	public static function add_fee( $cart ) {
		static $busy = false;
		if ( $busy || ( is_admin() && ! wp_doing_ajax() ) || ! WC()->session ) {
			return;
		}
		$method = (string) WC()->session->get( 'chosen_payment_method' );
		if ( '' === $method && WC()->payment_gateways() ) {
			// Nothing chosen yet: the checkout preselects the first available method, so the
			// totals must already match it (otherwise the block checkout sees the total change).
			$busy     = true;
			$gateways = WC()->payment_gateways()->get_available_payment_gateways();
			$busy     = false;
			$method   = $gateways ? (string) key( $gateways ) : '';
		}
		if ( 'cod' !== $method ) {
			return;
		}
		$ctx = self::context_from_cart();
		if ( ! $ctx || '' !== self::check( $ctx ) ) {
			return;
		}
		$fee = self::fee_for( $ctx['amount'] );
		if ( $fee > 0 ) {
			$cart->add_fee( self::fee_label(), $fee, false );
		}
	}

	/**
	 * Whether an order fee line is the Tasdora fee.
	 *
	 * @param WC_Order_Item_Fee $fee Fee line.
	 * @return bool
	 */
	public static function is_our_fee( $fee ) {
		return (bool) $fee->get_meta( '_tasdora_fee' ) || $fee->get_name() === self::fee_label();
	}

	/**
	 * Makes the order's fee match the payment method (used by the block checkout, where the
	 * payment method is sent with the order).
	 *
	 * @param WC_Order $order  Order.
	 * @param string   $method Payment method.
	 */
	public static function sync_order_fee( $order, $method ) {
		$changed = false;
		// Worked out before the old fee is removed, because the total still includes it.
		$ctx = 'cod' === $method ? self::context_from_order( $order ) : null;
		foreach ( $order->get_fees() as $id => $fee ) {
			if ( self::is_our_fee( $fee ) ) {
				$order->remove_item( $id );
				$changed = true;
			}
		}
		if ( $ctx ) {
			$fee = '' === self::check( $ctx ) ? self::fee_for( $ctx['amount'] ) : 0;
			if ( $fee > 0 ) {
				$item = new WC_Order_Item_Fee();
				$item->set_name( self::fee_label() );
				$item->set_amount( $fee );
				$item->set_total( $fee );
				$item->set_tax_status( 'none' );
				$item->add_meta_data( '_tasdora_fee', 1, true );
				$order->add_item( $item );
				$changed = true;
			}
		}
		if ( $changed ) {
			$order->calculate_totals( false );
		}
	}

	/**
	 * Scripts that refresh the totals when the payment method changes, so the fee shows at once.
	 */
	public static function scripts() {
		if ( 'none' === Tasdora_Settings::get( 'fee_type' ) || ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return;
		}
		$post   = get_post();
		$blocks = $post && has_block( 'woocommerce/checkout', $post );
		// Each script only on its own checkout: the classic one would load WooCommerce's
		// checkout.js on a block checkout page, where it fails.
		if ( ! $blocks || ( $post && has_shortcode( $post->post_content, 'woocommerce_checkout' ) ) ) {
			wp_enqueue_script( 'tasdora-checkout-classic', TASDORA_URL . 'assets/js/checkout-classic.js', array( 'jquery', 'wc-checkout' ), TASDORA_VERSION, true );
		}
		if ( $blocks && wp_script_is( 'wc-blocks-checkout', 'registered' ) ) {
			wp_enqueue_script( 'tasdora-checkout-blocks', TASDORA_URL . 'assets/js/checkout-blocks.js', array( 'wc-blocks-checkout', 'wp-data' ), TASDORA_VERSION, true );
		}
	}

	/**
	 * Block checkout: lets the script tell the cart which payment method is chosen.
	 */
	public static function register_update_callback() {
		static $done = false;
		if ( $done || ! function_exists( 'woocommerce_store_api_register_update_callback' ) ) {
			return;
		}
		$done = true;
		woocommerce_store_api_register_update_callback(
			array(
				'namespace' => 'tasdora',
				'callback'  => function ( $data ) {
					if ( WC()->session && isset( $data['payment_method'] ) ) {
						WC()->session->set( 'chosen_payment_method', sanitize_key( $data['payment_method'] ) );
					}
				},
			)
		);
	}
}
