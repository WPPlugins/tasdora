<?php
/**
 * Risk score.
 *
 * @package Tasdora
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A risk score from 0 to 100 for a cash on delivery order, with the reasons behind it: the
 * customer's earlier parcels, how the address and name look, a throwaway email address, many
 * orders in one day and a large first order. Nothing leaves the site.
 */
class Tasdora_Risk {

	const META = '_tasdora_risk';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'on_placed_classic' ), 20, 3 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'on_placed' ), 20 );
	}

	/**
	 * Classic checkout: an order was placed.
	 *
	 * @param int      $order_id Order ID.
	 * @param array    $posted   Posted data.
	 * @param WC_Order $order    Order.
	 */
	public static function on_placed_classic( $order_id, $posted = array(), $order = null ) {
		self::on_placed( $order instanceof WC_Order ? $order : wc_get_order( $order_id ) );
	}

	/**
	 * An order was placed: counts it and stores its risk score.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function on_placed( $order ) {
		if ( ! $order instanceof WC_Order || 'cod' !== $order->get_payment_method() || $order->get_meta( self::META, true ) !== '' ) {
			return;
		}
		$risk = self::assess( $order );
		$order->update_meta_data( self::META, $risk['score'] );
		$order->save_meta_data();
		Tasdora_Stats::add( 'cod' );
		if ( 'high' === $risk['level'] ) {
			Tasdora_Stats::add( 'high_risk' );
		}
	}

	/**
	 * Throwaway email services.
	 *
	 * @return string[]
	 */
	private static function disposable_domains() {
		return array( 'mailinator.com', 'yopmail.com', 'guerrillamail.com', 'sharklasers.com', '10minutemail.com', 'tempmail.com', 'temp-mail.org', 'trashmail.com', 'getnada.com', 'dispostable.com', 'maildrop.cc', 'throwawaymail.com', 'fakeinbox.com', 'mintemail.com', 'emailondeck.com' );
	}

	/**
	 * The risk score of an order.
	 *
	 * @param WC_Order $order Order.
	 * @return array score (0–100), level (low|medium|high), reasons (array of array( points, text )).
	 */
	public static function assess( $order ) {
		$reasons = array();
		$add     = function ( $points, $text ) use ( &$reasons ) {
			$reasons[] = array( (int) $points, $text );
		};
		$country = $order->get_billing_country();
		$phone   = Tasdora_Phone::normalize( $order->get_billing_phone(), $country );
		$email   = strtolower( trim( (string) $order->get_billing_email() ) );

		if ( ( '' !== $phone && in_array( $phone, Tasdora_Settings::lines( 'block_phones' ), true ) ) || ( '' !== $email && in_array( $email, Tasdora_Settings::lines( 'block_emails' ), true ) ) ) {
			return array(
				'score'   => 100,
				'level'   => 'high',
				'reasons' => array( array( 100, __( 'Phone number or email address is blocked', 'tasdora' ) ) ),
			);
		}

		if ( '' === $phone ) {
			$add( 20, __( 'No phone number', 'tasdora' ) );
		} else {
			if ( isset( Tasdora_Phone::countries()[ $country ] ) && ! Tasdora_Phone::is_mobile( $phone, $country ) ) {
				$add( 20, __( 'Not a mobile number', 'tasdora' ) );
			}
			$s = Tasdora_History::summary( $phone, $order->get_id() );
			if ( $s['returned'] ) {
				/* translators: %d: number of parcels. */
				$add( min( 60, 25 * $s['returned'] ), sprintf( _n( '%d parcel returned before', '%d parcels returned before', $s['returned'], 'tasdora' ), $s['returned'] ) );
			}
			if ( $s['cancelled'] ) {
				/* translators: %d: number of orders. */
				$add( min( 15, 5 * $s['cancelled'] ), sprintf( _n( '%d order cancelled before', '%d orders cancelled before', $s['cancelled'], 'tasdora' ), $s['cancelled'] ) );
			}
			if ( $s['delivered'] ) {
				/* translators: %d: number of orders. */
				$add( -min( 30, 10 * $s['delivered'] ), sprintf( _n( '%d order delivered before', '%d orders delivered before', $s['delivered'], 'tasdora' ), $s['delivered'] ) );
			}
			if ( 0 === $s['total'] ) {
				$add( 10, __( 'First order', 'tasdora' ) );
				$limit = (float) Tasdora_Settings::get( 'first_order_limit' );
				if ( $limit > 0 && (float) $order->get_total() > $limit ) {
					$add( 15, __( 'Large first order', 'tasdora' ) );
				}
			}
			$today = Tasdora_History::orders_today( $phone, $order->get_id() );
			if ( $today >= 1 ) {
				/* translators: %d: number of orders. */
				$add( min( 30, 15 * $today ), sprintf( _n( '%d more order today', '%d more orders today', $today, 'tasdora' ), $today ) );
			}
		}

		$address = trim( $order->get_billing_address_1() . ' ' . $order->get_billing_address_2() );
		if ( '' !== $order->get_shipping_address_1() ) {
			$address = trim( $order->get_shipping_address_1() . ' ' . $order->get_shipping_address_2() );
		}
		if ( self::looks_fake( $address ) ) {
			$add( 20, __( 'Address looks made up', 'tasdora' ) );
		} elseif ( mb_strlen( $address ) < 12 ) {
			$add( 15, __( 'Very short address', 'tasdora' ) );
		} elseif ( ! preg_match( '/\d/', $address ) ) {
			$add( 5, __( 'No house or street number', 'tasdora' ) );
		}

		$name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
		if ( mb_strlen( $name ) < 3 || preg_match( '/\d/', $name ) || self::looks_fake( $name ) ) {
			$add( 20, __( 'Name looks made up', 'tasdora' ) );
		}

		$domain = substr( (string) strrchr( $email, '@' ), 1 );
		if ( '' !== $domain && in_array( $domain, self::disposable_domains(), true ) ) {
			$add( 15, __( 'Throwaway email address', 'tasdora' ) );
		}

		$score = 0;
		foreach ( $reasons as $r ) {
			$score += $r[0];
		}
		$score = max( 0, min( 100, $score ) );
		$risk  = array(
			'score'   => $score,
			'level'   => self::level( $score ),
			'reasons' => $reasons,
		);
		/**
		 * Filters the risk score of an order.
		 *
		 * @param array    $risk  score, level, reasons.
		 * @param WC_Order $order Order.
		 */
		return apply_filters( 'tasdora_risk', $risk, $order );
	}

	/**
	 * Level for a score.
	 *
	 * @param int $score Score.
	 * @return string low, medium or high.
	 */
	public static function level( $score ) {
		return $score >= 60 ? 'high' : ( $score >= 30 ? 'medium' : 'low' );
	}

	/**
	 * Whether text looks typed at random: test words, keyboard runs or one letter repeated.
	 *
	 * @param string $text Text.
	 * @return bool
	 */
	public static function looks_fake( $text ) {
		$text = strtolower( (string) $text );
		return '' !== trim( $text ) && (bool) preg_match( '/\b(test|testing|asdf|qwer|qwerty|zxcv|abc|xyz|fake|dummy|none|null|na)\b|(.)\2{3,}/', $text );
	}

	/**
	 * The risk badge for the order list and the order screen.
	 *
	 * @param WC_Order $order   Order.
	 * @param bool     $details Whether to list the reasons.
	 * @return string HTML.
	 */
	public static function badge( $order, $details = false ) {
		$risk   = self::assess( $order );
		$labels = array(
			'low'    => __( 'Low risk', 'tasdora' ),
			'medium' => __( 'Medium risk', 'tasdora' ),
			'high'   => __( 'High risk', 'tasdora' ),
		);
		$top    = array_filter(
			$risk['reasons'],
			function ( $r ) {
				return $r[0] > 0;
			}
		);
		usort(
			$top,
			function ( $a, $b ) {
				return $b[0] - $a[0];
			}
		);
		$title = implode( ' · ', wp_list_pluck( $top, 1 ) );
		$html  = '<span class="tasdora-risk is-' . esc_attr( $risk['level'] ) . '" title="' . esc_attr( $title ) . '"><b>' . esc_html( (string) $risk['score'] ) . '</b> ' . esc_html( $labels[ $risk['level'] ] ) . '</span>';
		if ( $details && $risk['reasons'] ) {
			$html .= '<ul class="tasdora-reasons">';
			foreach ( $risk['reasons'] as $r ) {
				$html .= '<li class="' . ( $r[0] < 0 ? 'is-good' : 'is-bad' ) . '"><span>' . esc_html( ( $r[0] > 0 ? '+' : '' ) . $r[0] ) . '</span> ' . esc_html( $r[1] ) . '</li>';
			}
			$html .= '</ul>';
		}
		return $html;
	}
}
