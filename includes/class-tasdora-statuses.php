<?php
/**
 * Order statuses.
 *
 * @package Tasdora
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Three order statuses for cash on delivery stores: waiting for the customer to confirm,
 * handed to the courier, and returned (the customer refused the parcel).
 */
class Tasdora_Statuses {

	const UNCONFIRMED = 'cdv-unconfirmed';
	const SHIPPED     = 'cdv-shipped';
	const RETURNED    = 'cdv-returned';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_filter( 'wc_order_statuses', array( __CLASS__, 'add_to_list' ) );
		add_filter( 'bulk_actions-woocommerce_page_wc-orders', array( __CLASS__, 'bulk_actions' ) );
		add_filter( 'bulk_actions-edit-shop_order', array( __CLASS__, 'bulk_actions' ) );
		add_filter( 'woocommerce_valid_order_statuses_for_cancel', array( __CLASS__, 'customer_can_cancel' ) );

		// Stock is held while an order waits for confirmation, and comes back when a parcel returns.
		add_action( 'woocommerce_order_status_' . self::UNCONFIRMED, 'wc_maybe_reduce_stock_levels' );
		add_action( 'woocommerce_order_status_' . self::SHIPPED, 'wc_maybe_reduce_stock_levels' );
		add_action( 'woocommerce_order_status_' . self::RETURNED, 'wc_maybe_increase_stock_levels' );
	}

	/**
	 * Status labels.
	 *
	 * @return array Status (without "wc-") => label.
	 */
	public static function labels() {
		return array(
			self::UNCONFIRMED => _x( 'Awaiting confirmation', 'Order status', 'tasdora' ),
			self::SHIPPED     => _x( 'Shipped', 'Order status', 'tasdora' ),
			self::RETURNED    => _x( 'Returned', 'Order status', 'tasdora' ),
		);
	}

	/**
	 * Registers the statuses.
	 */
	public static function register() {
		$counts = array(
			/* translators: %s: number of orders. */
			self::UNCONFIRMED => _n_noop( 'Awaiting confirmation <span class="count">(%s)</span>', 'Awaiting confirmation <span class="count">(%s)</span>', 'tasdora' ),
			/* translators: %s: number of orders. */
			self::SHIPPED     => _n_noop( 'Shipped <span class="count">(%s)</span>', 'Shipped <span class="count">(%s)</span>', 'tasdora' ),
			/* translators: %s: number of orders. */
			self::RETURNED    => _n_noop( 'Returned <span class="count">(%s)</span>', 'Returned <span class="count">(%s)</span>', 'tasdora' ),
		);
		foreach ( self::labels() as $status => $label ) {
			register_post_status(
				'wc-' . $status,
				array(
					'label'                     => $label,
					'public'                    => false,
					'exclude_from_search'       => false,
					'show_in_admin_all_list'    => true,
					'show_in_admin_status_list' => true,
					'label_count'               => $counts[ $status ],
				)
			);
		}
	}

	/**
	 * Adds the statuses to WooCommerce's list, after "Processing".
	 *
	 * @param array $statuses Statuses.
	 * @return array
	 */
	public static function add_to_list( $statuses ) {
		$out = array();
		foreach ( $statuses as $key => $label ) {
			if ( 'wc-processing' === $key ) {
				$out[ 'wc-' . self::UNCONFIRMED ] = self::labels()[ self::UNCONFIRMED ];
			}
			$out[ $key ] = $label;
			if ( 'wc-processing' === $key ) {
				$out[ 'wc-' . self::SHIPPED ] = self::labels()[ self::SHIPPED ];
			}
			if ( 'wc-completed' === $key ) {
				$out[ 'wc-' . self::RETURNED ] = self::labels()[ self::RETURNED ];
			}
		}
		foreach ( self::labels() as $status => $label ) {
			if ( ! isset( $out[ 'wc-' . $status ] ) ) {
				$out[ 'wc-' . $status ] = $label;
			}
		}
		return $out;
	}

	/**
	 * "Change status to …" bulk actions. WooCommerce handles any "mark_{status}" action itself.
	 *
	 * @param array $actions Actions.
	 * @return array
	 */
	public static function bulk_actions( $actions ) {
		/* translators: %s: order status. */
		$format = __( 'Change status to %s', 'tasdora' );
		foreach ( self::labels() as $status => $label ) {
			$actions[ 'mark_' . $status ] = sprintf( $format, strtolower( $label ) );
		}
		return $actions;
	}

	/**
	 * Customers may cancel an order that still waits for their confirmation.
	 *
	 * @param string[] $statuses Statuses.
	 * @return string[]
	 */
	public static function customer_can_cancel( $statuses ) {
		$statuses[] = self::UNCONFIRMED;
		return $statuses;
	}
}
