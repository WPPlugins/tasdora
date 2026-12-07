<?php
/**
 * Courier tracking.
 *
 * @package Tasdora
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Courier and tracking number per order, shown to the customer in their account, in emails, in
 * the "Shipped" email and on a tracking page ([tasdora_tracking]).
 */
class Tasdora_Tracking {

	const COURIER_META = '_tasdora_courier';
	const NUMBER_META  = '_tasdora_tracking';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_order_details_after_order_table', array( __CLASS__, 'customer_view' ) );
		add_action( 'woocommerce_email_order_meta', array( __CLASS__, 'email_block' ), 20, 4 );
		add_action( 'woocommerce_order_status_' . Tasdora_Statuses::SHIPPED, array( __CLASS__, 'send_shipped_email' ), 20, 2 );
		add_shortcode( 'tasdora_tracking', array( __CLASS__, 'shortcode' ) );
	}

	/**
	 * Courier and number of an order.
	 *
	 * @param WC_Order $order Order.
	 * @return array courier (key), name, number, url, direct (bool).
	 */
	public static function get( $order ) {
		$courier = (string) $order->get_meta( self::COURIER_META );
		$number  = (string) $order->get_meta( self::NUMBER_META );
		return array(
			'courier' => $courier,
			'name'    => '' !== $courier ? Tasdora_Couriers::name( $courier ) : '',
			'number'  => $number,
			'url'     => '' !== $courier && '' !== $number ? Tasdora_Couriers::tracking_url( $courier, $number ) : '',
			'direct'  => '' !== $courier && Tasdora_Couriers::links_directly( $courier ),
		);
	}

	/**
	 * Saves courier and number.
	 *
	 * @param WC_Order $order   Order.
	 * @param string   $courier Courier key.
	 * @param string   $number  Tracking number.
	 */
	public static function set( $order, $courier, $number ) {
		$courier = sanitize_title( $courier );
		$number  = strtoupper( preg_replace( '/[^A-Za-z0-9\-]/', '', (string) $number ) );
		if ( '' !== $courier && ! isset( Tasdora_Couriers::all()[ $courier ] ) ) {
			$courier = '';
		}
		$order->update_meta_data( self::COURIER_META, $courier );
		$order->update_meta_data( self::NUMBER_META, substr( $number, 0, 40 ) );
	}

	/**
	 * Tracking details as HTML.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public static function html( $order ) {
		$t = self::get( $order );
		if ( '' === $t['number'] ) {
			return '';
		}
		$html  = '<section class="tasdora-tracking"><h2>' . esc_html__( 'Delivery', 'tasdora' ) . '</h2><p>';
		$html .= $t['name'] ? esc_html( $t['name'] ) . ' – ' : '';
		/* translators: %s: tracking number. */
		$html .= sprintf( esc_html__( 'tracking number %s', 'tasdora' ), '<strong class="tasdora-number">' . esc_html( $t['number'] ) . '</strong>' ) . '</p>';
		if ( $t['url'] ) {
			$html .= '<p><a class="button" href="' . esc_url( $t['url'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'Track the parcel', 'tasdora' ) . '</a>';
			if ( ! $t['direct'] ) {
				$html .= ' <span class="tasdora-hint">' . esc_html__( 'Enter the tracking number on the courier\'s page.', 'tasdora' ) . '</span>';
			}
			$html .= '</p>';
		}
		return $html . '</section>';
	}

	/**
	 * Order page in "My account" and the thank-you page.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function customer_view( $order ) {
		echo self::html( $order ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts.
	}

	/**
	 * Tracking in WooCommerce emails (not in the "Shipped" email, which has its own block).
	 *
	 * @param WC_Order $order         Order.
	 * @param bool     $sent_to_admin Whether for the store.
	 * @param bool     $plain_text    Plain text email.
	 * @param WC_Email $email         Email.
	 */
	public static function email_block( $order, $sent_to_admin = false, $plain_text = false, $email = null ) {
		if ( ! $order instanceof WC_Order || ( $email && 'tasdora_shipped' === $email->id ) ) {
			return;
		}
		$t = self::get( $order );
		if ( '' === $t['number'] ) {
			return;
		}
		if ( $plain_text ) {
			/* translators: 1: courier, 2: tracking number. */
			echo "\n" . esc_html( sprintf( __( 'Courier: %1$s, tracking number %2$s', 'tasdora' ), $t['name'], $t['number'] ) ) . "\n" . ( $t['url'] ? esc_url_raw( $t['url'] ) . "\n" : '' );
			return;
		}
		echo self::html( $order ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts.
	}

	/**
	 * Sends the "Shipped" email.
	 *
	 * @param int      $order_id Order ID.
	 * @param WC_Order $order    Order.
	 */
	public static function send_shipped_email( $order_id, $order = null ) {
		$emails = WC()->mailer()->get_emails();
		if ( isset( $emails['Tasdora_Email_Shipped'] ) ) {
			$emails['Tasdora_Email_Shipped']->trigger( $order_id, $order );
		}
	}

	/**
	 * The tracking page: order number and phone number.
	 *
	 * @return string
	 */
	public static function shortcode() {
		wp_enqueue_style( 'tasdora', TASDORA_URL . 'assets/css/tasdora.css', array(), TASDORA_VERSION );
		$result = '';
		$number = '';
		$phone  = '';
		if ( isset( $_POST['tasdora_track_nonce'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_POST['tasdora_track_nonce'] ) ), 'tasdora_track' ) ) {
			$number = isset( $_POST['tasdora_order'] ) ? sanitize_text_field( wp_unslash( $_POST['tasdora_order'] ) ) : '';
			$phone  = isset( $_POST['tasdora_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['tasdora_phone'] ) ) : '';
			$result = self::lookup( $number, $phone );
		}

		$html  = '<div class="tasdora-track">';
		$html .= '<form method="post" class="tasdora-track-form">';
		$html .= wp_nonce_field( 'tasdora_track', 'tasdora_track_nonce', false, false );
		$html .= '<p><label for="tasdora-order">' . esc_html__( 'Order number', 'tasdora' ) . '</label><input type="text" id="tasdora-order" name="tasdora_order" value="' . esc_attr( $number ) . '" required inputmode="numeric" autocomplete="off"></p>';
		$html .= '<p><label for="tasdora-phone">' . esc_html__( 'Phone number used for the order', 'tasdora' ) . '</label><input type="tel" id="tasdora-phone" name="tasdora_phone" value="' . esc_attr( $phone ) . '" required autocomplete="tel"></p>';
		$html .= '<p><button type="submit" class="button">' . esc_html__( 'Track my order', 'tasdora' ) . '</button></p>';
		$html .= '</form>';
		if ( '' !== $result ) {
			$html .= '<div class="tasdora-track-result" role="status">' . $result . '</div>';
		}
		return $html . '</div>';
	}

	/**
	 * Finds an order by number and phone and describes it.
	 *
	 * @param string $number Order number.
	 * @param string $phone  Phone number.
	 * @return string HTML.
	 */
	private static function lookup( $number, $phone ) {
		$not_found = '<p>' . esc_html__( 'We could not find an order with this number and phone number.', 'tasdora' ) . '</p>';

		// At most 10 lookups per 10 minutes from one connection, so order numbers cannot be guessed.
		$ip   = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key  = 'tasdora_tr_' . md5( wp_salt( 'nonce' ) . $ip );
		$used = (int) get_transient( $key );
		if ( $used >= 10 ) {
			return '<p>' . esc_html__( 'Too many tries. Please wait a few minutes.', 'tasdora' ) . '</p>';
		}
		set_transient( $key, $used + 1, 10 * MINUTE_IN_SECONDS );

		$order = wc_get_order( absint( ltrim( trim( $number ), '#' ) ) );
		if ( ! $order || 'shop_order' !== $order->get_type() || (string) $order->get_order_number() !== ltrim( trim( $number ), '#' ) ) {
			return $not_found;
		}
		$given = Tasdora_Phone::normalize( $phone, $order->get_billing_country() );
		if ( '' === $given || Tasdora_Phone::normalize( $order->get_billing_phone(), $order->get_billing_country() ) !== $given ) {
			return $not_found;
		}

		$labels = wc_get_order_statuses();
		$status = isset( $labels[ 'wc-' . $order->get_status() ] ) ? $labels[ 'wc-' . $order->get_status() ] : $order->get_status();
		/* translators: 1: order number, 2: status. */
		$html  = '<p>' . sprintf( esc_html__( 'Order #%1$s: %2$s', 'tasdora' ), esc_html( $order->get_order_number() ), '<strong>' . esc_html( $status ) . '</strong>' ) . '</p>';
		$html .= self::html( $order );
		if ( $order->has_status( Tasdora_Statuses::UNCONFIRMED ) ) {
			$html .= '<p><a class="button" href="' . esc_url( Tasdora_Confirm::url( $order ) ) . '">' . esc_html__( 'Confirm this order', 'tasdora' ) . '</a></p>';
		}
		return $html;
	}
}
