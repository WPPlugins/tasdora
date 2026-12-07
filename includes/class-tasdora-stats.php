<?php
/**
 * Daily counts for the dashboard.
 *
 * @package Tasdora
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Counts what happens to cash on delivery orders, per day: placed, confirmed, cancelled,
 * blocked at checkout, shipped, returned and delivered. Only totals are kept, for 120 days, in
 * one option. Nothing about customers is stored.
 */
class Tasdora_Stats {

	const OPTION = 'tasdora_stats';
	const DAYS   = 120;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_order_status_' . Tasdora_Statuses::SHIPPED, array( __CLASS__, 'on_shipped' ), 30, 2 );
		add_action( 'woocommerce_order_status_' . Tasdora_Statuses::RETURNED, array( __CLASS__, 'on_returned' ), 30, 2 );
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'on_completed' ), 30, 2 );
	}

	/**
	 * Adds to today's count of an event.
	 *
	 * @param string $event Event.
	 * @param int    $n     Amount.
	 */
	public static function add( $event, $n = 1 ) {
		$data = get_option( self::OPTION, array() );
		$data = is_array( $data ) ? $data : array();
		$day  = current_time( 'Y-m-d' );
		if ( ! isset( $data[ $day ] ) ) {
			$data[ $day ] = array();
		}
		$data[ $day ][ $event ] = ( isset( $data[ $day ][ $event ] ) ? (int) $data[ $day ][ $event ] : 0 ) + (int) $n;
		$oldest                 = gmdate( 'Y-m-d', strtotime( $day ) - self::DAYS * DAY_IN_SECONDS );
		foreach ( array_keys( $data ) as $d ) {
			if ( $d < $oldest ) {
				unset( $data[ $d ] );
			}
		}
		update_option( self::OPTION, $data, false );
	}

	/**
	 * Counts a checkout that was refused because of a block or the daily limit (not typos).
	 *
	 * @param WP_Error $error Error from the checkout rules.
	 */
	public static function count_block( $error ) {
		if ( is_wp_error( $error ) && in_array( $error->get_error_code(), array( 'tasdora_blocked', 'tasdora_limit' ), true ) ) {
			self::add( 'blocked' );
		}
	}

	/**
	 * Whether an order is a cash on delivery order.
	 *
	 * @param int           $order_id Order ID.
	 * @param WC_Order|null $order    Order.
	 * @return bool
	 */
	private static function is_cod( $order_id, $order ) {
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
		return $order && 'cod' === $order->get_payment_method();
	}

	/**
	 * A COD order was shipped.
	 *
	 * @param int           $order_id Order ID.
	 * @param WC_Order|null $order    Order.
	 */
	public static function on_shipped( $order_id, $order = null ) {
		if ( self::is_cod( $order_id, $order ) ) {
			self::add( 'shipped' );
		}
	}

	/**
	 * A COD parcel came back.
	 *
	 * @param int           $order_id Order ID.
	 * @param WC_Order|null $order    Order.
	 */
	public static function on_returned( $order_id, $order = null ) {
		if ( self::is_cod( $order_id, $order ) ) {
			self::add( 'returned' );
		}
	}

	/**
	 * A COD order was delivered (completed).
	 *
	 * @param int           $order_id Order ID.
	 * @param WC_Order|null $order    Order.
	 */
	public static function on_completed( $order_id, $order = null ) {
		if ( self::is_cod( $order_id, $order ) ) {
			self::add( 'delivered' );
		}
	}

	/**
	 * Counts per day for the last days, oldest first.
	 *
	 * @param int $days Days.
	 * @return array Date => events.
	 */
	public static function daily( $days = 30 ) {
		$data = get_option( self::OPTION, array() );
		$data = is_array( $data ) ? $data : array();
		$out  = array();
		$now  = strtotime( current_time( 'Y-m-d' ) );
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$d         = gmdate( 'Y-m-d', $now - $i * DAY_IN_SECONDS );
			$out[ $d ] = isset( $data[ $d ] ) && is_array( $data[ $d ] ) ? $data[ $d ] : array();
		}
		return $out;
	}

	/**
	 * Totals over the last days.
	 *
	 * @param int $days Days.
	 * @return array Event => count, plus "confirmed" and "cancelled" sums.
	 */
	public static function totals( $days = 30 ) {
		$t = array_fill_keys( array( 'cod', 'confirmed_customer', 'confirmed_store', 'cancelled_customer', 'cancelled_store', 'cancelled_auto', 'blocked', 'high_risk', 'shipped', 'returned', 'delivered' ), 0 );
		foreach ( self::daily( $days ) as $events ) {
			foreach ( $events as $event => $n ) {
				$t[ $event ] = ( isset( $t[ $event ] ) ? $t[ $event ] : 0 ) + (int) $n;
			}
		}
		$t['confirmed'] = $t['confirmed_customer'] + $t['confirmed_store'];
		$t['cancelled'] = $t['cancelled_customer'] + $t['cancelled_store'] + $t['cancelled_auto'];
		return $t;
	}
}
