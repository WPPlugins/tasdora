<?php
/**
 * Fake order protection.
 *
 * @package Tasdora
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checkout rules against fake and risky cash on delivery orders: a valid mobile number, blocked
 * numbers and emails, a daily limit per number, a maximum COD amount, and no COD (or no order)
 * for customers who refused too many parcels. Works with the classic and the block checkout.
 */
class Tasdora_Guard {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'classic_checkout' ), 20, 2 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'block_checkout' ), 20, 2 );
		add_filter( 'woocommerce_available_payment_gateways', array( __CLASS__, 'payment_gateways' ), 20 );
		add_filter( 'woocommerce_billing_fields', array( __CLASS__, 'refresh_on_phone' ), 20 );
		add_action( 'woocommerce_checkout_update_order_review', array( __CLASS__, 'phone_from_review' ) );
		add_action( 'woocommerce_before_order_object_save', array( 'Tasdora_History', 'remember_phone' ) );
		add_action( 'woocommerce_new_order', array( 'Tasdora_History', 'forget' ) );
		add_action( 'woocommerce_order_status_changed', array( 'Tasdora_History', 'forget' ) );
	}

	/**
	 * Checks an order against the rules.
	 *
	 * @param array $data phone, email, country, method, total, order_id, context (for the COD rules).
	 * @return true|WP_Error
	 */
	public static function check( array $data ) {
		$settings = Tasdora_Settings::all();
		$phone    = Tasdora_Phone::normalize( $data['phone'], $data['country'] );
		$email    = strtolower( trim( (string) $data['email'] ) );
		$is_cod   = 'cod' === $data['method'];

		$country = '' !== (string) $data['country'] ? (string) $data['country'] : Tasdora_Phone::store_country();
		if ( $settings['phone_check'] && in_array( $country, (array) $settings['phone_countries'], true ) && ! Tasdora_Phone::is_mobile( $data['phone'], $country ) ) {
			$rules = Tasdora_Phone::countries();
			$name  = WC()->countries && isset( WC()->countries->countries[ $country ] ) ? WC()->countries->countries[ $country ] : $country;
			/* translators: 1: country name, 2: example number. */
			return new WP_Error( 'tasdora_phone', sprintf( __( 'Please enter a valid mobile number for %1$s, for example %2$s.', 'tasdora' ), $name, $rules[ $country ]['example'] ) );
		}

		// One message for every block, so a blocked buyer learns nothing about the rule.
		$blocked = new WP_Error( 'tasdora_blocked', __( 'Sorry, we cannot accept this order online. Please contact us to place it.', 'tasdora' ) );
		if ( '' !== $phone && in_array( $phone, Tasdora_Settings::lines( 'block_phones' ), true ) ) {
			return $blocked;
		}
		if ( '' !== $email && in_array( $email, Tasdora_Settings::lines( 'block_emails' ), true ) ) {
			return $blocked;
		}

		$limit = (int) $settings['daily_limit'];
		if ( $limit > 0 && '' !== $phone && Tasdora_History::orders_today( $phone, (int) $data['order_id'] ) >= $limit ) {
			return new WP_Error( 'tasdora_limit', __( 'You have already placed several orders today. Please contact us if you need another one.', 'tasdora' ) );
		}

		if ( '' !== $phone && ( 'block' === $settings['risky_action'] || ( $is_cod && 'no_cod' === $settings['risky_action'] ) ) ) {
			if ( Tasdora_History::is_risky( Tasdora_History::summary( $phone, (int) $data['order_id'] ) ) ) {
				return 'block' === $settings['risky_action'] ? $blocked : new WP_Error( 'tasdora_no_cod', __( 'Cash on delivery is not available for this order. Please choose another payment method.', 'tasdora' ) );
			}
		}

		if ( $is_cod && ! empty( $data['context'] ) ) {
			$reason = Tasdora_Cod_Rules::check( $data['context'] );
			if ( '' !== $reason ) {
				return new WP_Error( 'tasdora_cod_' . $reason, Tasdora_Cod_Rules::message( $reason ) );
			}
		}

		/**
		 * Filters the result of the checkout rules.
		 *
		 * @param true|WP_Error $result Result.
		 * @param array         $data   Order data.
		 */
		return apply_filters( 'tasdora_check_order', true, $data );
	}

	/**
	 * Classic checkout.
	 *
	 * @param array    $data   Posted data.
	 * @param WP_Error $errors Errors.
	 */
	public static function classic_checkout( $data, $errors ) {
		if ( $errors->has_errors() ) {
			return;
		}
		$result = self::check(
			array(
				'phone'    => isset( $data['billing_phone'] ) ? $data['billing_phone'] : '',
				'email'    => isset( $data['billing_email'] ) ? $data['billing_email'] : '',
				'country'  => isset( $data['billing_country'] ) ? $data['billing_country'] : '',
				'method'   => isset( $data['payment_method'] ) ? $data['payment_method'] : '',
				'total'    => WC()->cart ? WC()->cart->get_total( 'edit' ) : 0,
				'order_id' => 0,
				'context'  => Tasdora_Cod_Rules::context_from_cart(),
			)
		);
		if ( is_wp_error( $result ) ) {
			Tasdora_Stats::count_block( $result );
			$errors->add( $result->get_error_code(), $result->get_error_message() );
		}
	}

	/**
	 * Block checkout.
	 *
	 * @param WC_Order        $order   Order being placed.
	 * @param WP_REST_Request $request Request.
	 * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException When a rule fails.
	 */
	public static function block_checkout( $order, $request ) {
		$method = isset( $request['payment_method'] ) ? sanitize_key( $request['payment_method'] ) : $order->get_payment_method();
		Tasdora_Cod_Rules::sync_order_fee( $order, $method );
		$result = self::check(
			array(
				'phone'    => $order->get_billing_phone(),
				'email'    => $order->get_billing_email(),
				'country'  => $order->get_billing_country(),
				'method'   => $method,
				'total'    => $order->get_total(),
				'order_id' => $order->get_id(),
				'context'  => Tasdora_Cod_Rules::context_from_order( $order ),
			)
		);
		if ( is_wp_error( $result ) ) {
			Tasdora_Stats::count_block( $result );
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( esc_html( $result->get_error_code() ), esc_html( $result->get_error_message() ), 400 );
		}
	}

	/**
	 * Classic checkout: refreshes the payment methods when the phone number changes.
	 *
	 * @param array $fields Billing fields.
	 * @return array
	 */
	public static function refresh_on_phone( $fields ) {
		if ( isset( $fields['billing_phone'] ) && 'no_cod' === Tasdora_Settings::get( 'risky_action' ) ) {
			$classes                          = isset( $fields['billing_phone']['class'] ) ? (array) $fields['billing_phone']['class'] : array();
			$classes[]                        = 'update_totals_on_change';
			$fields['billing_phone']['class'] = array_unique( $classes );
		}
		return $fields;
	}

	/**
	 * Classic checkout: when the order review refreshes, uses the phone just typed, so the
	 * payment methods match the customer's history.
	 *
	 * @param string $post_data The checkout form, URL-encoded.
	 */
	public static function phone_from_review( $post_data ) {
		if ( ! WC()->customer || ! is_string( $post_data ) ) {
			return;
		}
		$data = array();
		wp_parse_str( $post_data, $data );
		if ( isset( $data['billing_phone'] ) ) {
			WC()->customer->set_billing_phone( wc_clean( wp_unslash( $data['billing_phone'] ) ) );
		}
	}

	/**
	 * Hides cash on delivery when the COD rules do not allow it (amount, area, shipping method,
	 * products, customer role), or for a customer with too many returned parcels. The checkout
	 * rules still check the order itself.
	 *
	 * @param array $gateways Gateways.
	 * @return array
	 */
	public static function payment_gateways( $gateways ) {
		if ( is_admin() || ! isset( $gateways['cod'] ) || ! WC()->cart ) {
			return $gateways;
		}
		$ctx = Tasdora_Cod_Rules::context_from_cart();
		if ( $ctx && '' !== Tasdora_Cod_Rules::check( $ctx ) ) {
			unset( $gateways['cod'] );
			return $gateways;
		}
		if ( 'no_cod' === Tasdora_Settings::get( 'risky_action' ) && WC()->customer ) {
			$phone = Tasdora_Phone::normalize( WC()->customer->get_billing_phone(), WC()->customer->get_billing_country() );
			if ( '' !== $phone && Tasdora_History::is_risky( Tasdora_History::summary( $phone ) ) ) {
				unset( $gateways['cod'] );
			}
		}
		return $gateways;
	}
}
