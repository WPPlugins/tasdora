<?php
/**
 * Customer history.
 *
 * @package Tasdora
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What happened to a customer's earlier orders, found by phone number. A buyer who refused
 * several parcels is a risk for cash on delivery.
 */
class Tasdora_History {

	const PHONE_META = '_tasdora_phone';

	/**
	 * Stores the normalized phone number on an order, so it can be found however it was typed.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function remember_phone( $order ) {
		$phone = Tasdora_Phone::normalize( $order->get_billing_phone(), $order->get_billing_country() );
		if ( '' !== $phone ) {
			$order->update_meta_data( self::PHONE_META, $phone );
		}
	}

	/**
	 * IDs of orders placed with a phone number.
	 *
	 * @param string $phone   Phone number.
	 * @param int    $exclude Order ID to leave out.
	 * @return int[]
	 */
	public static function order_ids( $phone, $exclude = 0 ) {
		$phone = Tasdora_Phone::normalize( $phone );
		if ( strlen( $phone ) < 7 ) {
			return array();
		}
		// Older orders have the phone as it was typed (0300-555 4444, +92 300 5554444 …). They are
		// found by their last four digits, and orders() then keeps only the exact number.
		$last4 = substr( $phone, -4 );
		$hpos  = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();

		if ( $hpos ) {
			$args = array(
				'limit'  => 100,
				'return' => 'ids',
				'type'   => 'shop_order',
				'status' => array_keys( wc_get_order_statuses() ),
			);
			// Tasdora's stored number, and for older orders the phone as it was typed.
			$ids = array_merge(
				wc_get_orders(
					array_merge(
						$args,
						array(
							'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- WooCommerce's indexed order meta table; one customer.
								array(
									'key'   => self::PHONE_META,
									'value' => $phone,
								),
							),
						)
					)
				),
				wc_get_orders(
					array_merge(
						$args,
						array(
							'field_query' => array(
								array(
									'field'   => 'billing_phone',
									'value'   => $last4,
									'compare' => 'LIKE',
								),
							),
						)
					)
				)
			);
		} else {
			// The classic order storage keeps orders as posts; wc_get_orders() has no meta queries there.
			$ids = get_posts(
				array(
					'post_type'      => 'shop_order',
					'post_status'    => array_keys( wc_get_order_statuses() ),
					'posts_per_page' => 100,
					'fields'         => 'ids',
					'no_found_rows'  => true,
					'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One customer's orders.
						'relation' => 'OR',
						array(
							'key'   => self::PHONE_META,
							'value' => $phone,
						),
						array(
							'key'     => '_billing_phone',
							'value'   => $last4,
							'compare' => 'LIKE',
						),
					),
				)
			);
		}
		$ids = array_unique( array_map( 'intval', $ids ) );
		return array_values( array_diff( $ids, array( (int) $exclude ) ) );
	}

	/**
	 * Status and creation time of each order with a phone number. Cached for an hour and cleared
	 * whenever one of the customer's orders is created or changes status.
	 *
	 * @param string $phone Phone number.
	 * @return array Order ID => array( status, created timestamp ).
	 */
	private static function orders( $phone ) {
		$phone = Tasdora_Phone::normalize( $phone );
		$key   = 'tasdora_h_' . md5( $phone );
		$list  = get_transient( $key );
		if ( is_array( $list ) ) {
			return $list;
		}
		$list = array();
		foreach ( self::order_ids( $phone ) as $id ) {
			$order = wc_get_order( $id );
			// Only orders whose phone really is this number, however the query was answered.
			if ( $order && Tasdora_Phone::normalize( $order->get_billing_phone(), $order->get_billing_country() ) === $phone ) {
				$list[ $id ] = array( $order->get_status(), $order->get_date_created() ? $order->get_date_created()->getTimestamp() : 0 );
			}
		}
		set_transient( $key, $list, HOUR_IN_SECONDS );
		return $list;
	}

	/**
	 * Clears the cached history of an order's customer.
	 *
	 * @param int|WC_Order $order Order or ID.
	 */
	public static function forget( $order ) {
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order );
		if ( $order ) {
			delete_transient( 'tasdora_h_' . md5( Tasdora_Phone::normalize( $order->get_billing_phone(), $order->get_billing_country() ) ) );
		}
	}

	/**
	 * Counts of a customer's orders by outcome.
	 *
	 * @param string $phone   Phone number.
	 * @param int    $exclude Order ID to leave out (the current one).
	 * @return array total, delivered, returned, cancelled, open.
	 */
	public static function summary( $phone, $exclude = 0 ) {
		$out = array(
			'total'     => 0,
			'delivered' => 0,
			'returned'  => 0,
			'cancelled' => 0,
			'open'      => 0,
		);
		foreach ( self::orders( $phone ) as $id => $row ) {
			// Block checkout drafts are not orders yet.
			if ( (int) $id === (int) $exclude || 'checkout-draft' === $row[0] ) {
				continue;
			}
			++$out['total'];
			$status = $row[0];
			if ( 'completed' === $status ) {
				++$out['delivered'];
			} elseif ( Tasdora_Statuses::RETURNED === $status ) {
				++$out['returned'];
			} elseif ( in_array( $status, array( 'cancelled', 'failed', 'refunded' ), true ) ) {
				++$out['cancelled'];
			} else {
				++$out['open'];
			}
		}
		return $out;
	}

	/**
	 * Whether a customer returned too many parcels.
	 *
	 * @param array $summary From summary().
	 * @return bool
	 */
	public static function is_risky( array $summary ) {
		$limit = (int) Tasdora_Settings::get( 'risky_returns' );
		return $limit > 0 && $summary['returned'] >= $limit;
	}

	/**
	 * Orders placed with a phone number in the last 24 hours.
	 *
	 * @param string $phone   Phone number.
	 * @param int    $exclude Order ID to leave out.
	 * @return int
	 */
	public static function orders_today( $phone, $exclude = 0 ) {
		$since = time() - DAY_IN_SECONDS;
		$count = 0;
		foreach ( self::orders( $phone ) as $id => $row ) {
			if ( (int) $id !== (int) $exclude && $row[1] >= $since && ! in_array( $row[0], array( 'failed', 'checkout-draft' ), true ) ) {
				++$count;
			}
		}
		return $count;
	}
}
