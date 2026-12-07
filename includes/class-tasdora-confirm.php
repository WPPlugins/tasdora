<?php
/**
 * COD order confirmation.
 *
 * @package Tasdora
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * New cash on delivery orders wait in "Awaiting confirmation" until the customer confirms them
 * with one tap (thank-you page, email or WhatsApp link) or the store confirms them after a call.
 * Unconfirmed orders are cancelled after a while, so no parcel goes out for a fake order.
 */
class Tasdora_Confirm {

	const KEY_META = '_tasdora_key';
	const BY_META  = '_tasdora_confirmed_by';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'woocommerce_cod_process_payment_order_status', array( __CLASS__, 'cod_status' ), 20, 2 );
		add_action( 'woocommerce_order_status_' . Tasdora_Statuses::UNCONFIRMED, array( __CLASS__, 'on_unconfirmed' ), 20, 2 );
		add_action( 'woocommerce_thankyou', array( __CLASS__, 'thankyou_box' ), 1 );
		add_action( 'template_redirect', array( __CLASS__, 'link_page' ), 1 );
		add_action( 'admin_post_nopriv_tasdora_respond', array( __CLASS__, 'handle_response' ) );
		add_action( 'admin_post_tasdora_respond', array( __CLASS__, 'handle_response' ) );
		add_action( 'tasdora_hourly', array( __CLASS__, 'auto_cancel' ) );
	}

	/**
	 * Whether an order needs the customer's confirmation.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	public static function needs_confirmation( $order ) {
		if ( ! Tasdora_Settings::get( 'confirm' ) || 'cod' !== $order->get_payment_method() ) {
			return false;
		}
		$needs = (float) $order->get_total() >= (float) Tasdora_Settings::get( 'confirm_min' );
		// High-risk orders always wait for the customer, whatever the amount.
		if ( ! $needs && Tasdora_Settings::get( 'risk_confirm' ) && 'high' === Tasdora_Risk::assess( $order )['level'] ) {
			$needs = true;
		}
		/**
		 * Filters whether a COD order waits for the customer's confirmation.
		 *
		 * @param bool     $needs Whether it does.
		 * @param WC_Order $order Order.
		 */
		return (bool) apply_filters( 'tasdora_needs_confirmation', $needs, $order );
	}

	/**
	 * The status a new COD order gets.
	 *
	 * @param string   $status Status chosen by WooCommerce (processing or on-hold).
	 * @param WC_Order $order  Order.
	 * @return string
	 */
	public static function cod_status( $status, $order ) {
		return $order instanceof WC_Order && self::needs_confirmation( $order ) ? Tasdora_Statuses::UNCONFIRMED : $status;
	}

	/**
	 * The secret key that lets the customer confirm or cancel without logging in.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public static function key( $order ) {
		$key = (string) $order->get_meta( self::KEY_META );
		if ( '' === $key ) {
			$key = wp_generate_password( 24, false, false );
			$order->update_meta_data( self::KEY_META, $key );
			$order->save_meta_data();
		}
		return $key;
	}

	/**
	 * The confirmation link sent to the customer.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public static function url( $order ) {
		return add_query_arg(
			array(
				'tasdora' => 'confirm',
				'order'   => $order->get_id(),
				'key'     => self::key( $order ),
			),
			home_url( '/' )
		);
	}

	/**
	 * A new order is waiting: tell the store and ask the customer to confirm. WooCommerce sends
	 * its own emails only for its own statuses, so they are sent here.
	 *
	 * @param int      $order_id Order ID.
	 * @param WC_Order $order    Order.
	 */
	public static function on_unconfirmed( $order_id, $order = null ) {
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
		if ( ! $order || $order->get_meta( '_tasdora_asked' ) ) {
			return;
		}
		self::key( $order );
		$order->update_meta_data( '_tasdora_asked', time() );
		$order->save_meta_data();
		$order->add_order_note( __( 'Waiting for the customer to confirm this cash on delivery order.', 'tasdora' ) );

		$mailer = WC()->mailer();
		$emails = $mailer->get_emails();
		if ( isset( $emails['WC_Email_New_Order'] ) ) {
			$emails['WC_Email_New_Order']->trigger( $order_id, $order );
		}
		if ( isset( $emails['Tasdora_Email_Confirm'] ) ) {
			$emails['Tasdora_Email_Confirm']->trigger( $order_id, $order );
		}
	}

	/**
	 * Confirms an order.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $by    "customer" or "store".
	 * @return bool Whether it changed.
	 */
	public static function confirm( $order, $by ) {
		if ( ! $order->has_status( Tasdora_Statuses::UNCONFIRMED ) ) {
			return false;
		}
		$order->update_meta_data( self::BY_META, $by );
		Tasdora_Stats::add( 'customer' === $by ? 'confirmed_customer' : 'confirmed_store' );
		$order->update_status(
			'processing',
			'customer' === $by ? __( 'Confirmed by the customer.', 'tasdora' ) : __( 'Confirmed by the store.', 'tasdora' )
		);
		// WooCommerce only sends "Processing order" when coming from its own statuses.
		$emails = WC()->mailer()->get_emails();
		if ( isset( $emails['WC_Email_Customer_Processing_Order'] ) ) {
			$emails['WC_Email_Customer_Processing_Order']->trigger( $order->get_id(), $order );
		}
		return true;
	}

	/**
	 * Cancels an order that was not confirmed.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $note  Order note.
	 * @param string   $by    Who cancelled: customer, store or auto.
	 * @return bool Whether it changed.
	 */
	public static function cancel( $order, $note, $by = 'store' ) {
		if ( ! $order->has_status( Tasdora_Statuses::UNCONFIRMED ) ) {
			return false;
		}
		Tasdora_Stats::add( 'cancelled_' . ( in_array( $by, array( 'customer', 'auto' ), true ) ? $by : 'store' ) );
		$order->update_status( 'cancelled', $note );
		return true;
	}

	/**
	 * The two buttons (confirm, cancel) as a form, plus the WhatsApp option.
	 *
	 * @param WC_Order $order Order.
	 * @return string HTML.
	 */
	private static function buttons( $order ) {
		$html  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="tasdora-actions">';
		$html .= '<input type="hidden" name="action" value="tasdora_respond">';
		$html .= '<input type="hidden" name="order" value="' . esc_attr( $order->get_id() ) . '">';
		$html .= '<input type="hidden" name="key" value="' . esc_attr( self::key( $order ) ) . '">';
		$html .= wp_nonce_field( 'tasdora_respond_' . $order->get_id(), 'tasdora_nonce', false, false );
		$html .= '<button type="submit" name="choice" value="confirm" class="button tasdora-confirm">' . esc_html__( 'Confirm my order', 'tasdora' ) . '</button> ';
		$store = (string) Tasdora_Settings::get( 'store_whatsapp' );
		if ( '' !== $store ) {
			/* translators: %s: order number. */
			$text  = sprintf( __( 'I confirm my order #%s.', 'tasdora' ), $order->get_order_number() );
			$html .= '<a class="button tasdora-whatsapp" href="' . esc_url( Tasdora_Phone::whatsapp_url( $store, $text ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Confirm on WhatsApp', 'tasdora' ) . '</a> ';
		}
		$html .= '<button type="submit" name="choice" value="cancel" class="button tasdora-cancel">' . esc_html__( 'Cancel the order', 'tasdora' ) . '</button>';
		$html .= '</form>';
		return $html;
	}

	/**
	 * The box on the thank-you page.
	 *
	 * @param int $order_id Order ID.
	 */
	public static function thankyou_box( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || ! $order->has_status( Tasdora_Statuses::UNCONFIRMED ) ) {
			return;
		}
		wp_enqueue_style( 'tasdora', TASDORA_URL . 'assets/css/tasdora.css', array(), TASDORA_VERSION );
		echo '<section class="tasdora-box" role="region" aria-labelledby="tasdora-box-title">';
		echo '<h2 id="tasdora-box-title">' . esc_html__( 'One more step: please confirm your order', 'tasdora' ) . '</h2>';
		echo '<p>' . esc_html__( 'We send cash on delivery orders only after you confirm them. It takes one tap.', 'tasdora' ) . '</p>';
		echo self::buttons( $order ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts.
		echo '</section>';
	}

	/**
	 * The page behind the link in the email and WhatsApp message. It only shows buttons, so
	 * link previews and email scanners that open the link confirm nothing.
	 */
	public static function link_page() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Shows a page; the change itself is a nonce-checked POST.
		if ( ! isset( $_GET['tasdora'], $_GET['order'], $_GET['key'] ) || ! is_scalar( $_GET['tasdora'] ) ) {
			return;
		}
		$view  = sanitize_key( wp_unslash( $_GET['tasdora'] ) );
		$order = wc_get_order( absint( $_GET['order'] ) );
		$key   = sanitize_text_field( wp_unslash( (string) $_GET['key'] ) );
		$done  = isset( $_GET['done'] ) ? sanitize_key( wp_unslash( $_GET['done'] ) ) : '';
		// phpcs:enable
		if ( 'confirm' !== $view ) {
			return;
		}
		nocache_headers();
		$title = __( 'Confirm your order', 'tasdora' );
		if ( ! $order || '' === (string) $order->get_meta( self::KEY_META ) || ! hash_equals( (string) $order->get_meta( self::KEY_META ), $key ) ) {
			wp_die( esc_html__( 'This link is not valid. Please contact the shop.', 'tasdora' ), esc_html( $title ), array( 'response' => 404 ) );
		}

		/* translators: 1: order number, 2: order total. */
		$summary = sprintf( __( 'Order #%1$s – %2$s, cash on delivery', 'tasdora' ), $order->get_order_number(), wp_strip_all_tags( wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) ) ) );
		$html    = '<h1>' . esc_html( $title ) . '</h1><p><strong>' . esc_html( $summary ) . '</strong></p><ul>';
		foreach ( $order->get_items() as $item ) {
			$html .= '<li>' . esc_html( $item->get_quantity() . ' × ' . $item->get_name() ) . '</li>';
		}
		$html .= '</ul>';

		if ( 'confirmed' === $done || ( $order->has_status( array( 'processing', Tasdora_Statuses::SHIPPED, 'completed' ) ) ) ) {
			$html .= '<p class="tasdora-ok">' . esc_html__( 'Thank you! Your order is confirmed and will be sent soon.', 'tasdora' ) . '</p>';
		} elseif ( 'cancelled' === $done || $order->has_status( 'cancelled' ) ) {
			$html .= '<p>' . esc_html__( 'This order is cancelled.', 'tasdora' ) . '</p>';
		} elseif ( $order->has_status( Tasdora_Statuses::UNCONFIRMED ) ) {
			$html .= '<p>' . esc_html__( 'Please confirm that you want this order delivered to you.', 'tasdora' ) . '</p>' . self::buttons( $order );
		} else {
			$html .= '<p>' . esc_html__( 'This order does not need a confirmation.', 'tasdora' ) . '</p>';
		}
		$html .= '<p><a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Back to the shop', 'tasdora' ) . '</a></p>';
		wp_die( $html, esc_html( $title ), array( 'response' => 200 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts.
	}

	/**
	 * Handles the confirm and cancel buttons.
	 */
	public static function handle_response() {
		$order_id = isset( $_POST['order'] ) ? absint( $_POST['order'] ) : 0;
		check_admin_referer( 'tasdora_respond_' . $order_id, 'tasdora_nonce' );
		$order  = wc_get_order( $order_id );
		$key    = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
		$choice = isset( $_POST['choice'] ) ? sanitize_key( wp_unslash( $_POST['choice'] ) ) : '';
		// The secret key from the email or thank-you page proves this is the customer.
		if ( ! $order || '' === (string) $order->get_meta( self::KEY_META ) || ! hash_equals( (string) $order->get_meta( self::KEY_META ), $key ) ) {
			wp_die( esc_html__( 'This link is not valid. Please contact the shop.', 'tasdora' ), '', array( 'response' => 403 ) );
		}
		$done = '';
		if ( 'confirm' === $choice && self::confirm( $order, 'customer' ) ) {
			$done = 'confirmed';
		} elseif ( 'cancel' === $choice && self::cancel( $order, __( 'Cancelled by the customer.', 'tasdora' ), 'customer' ) ) {
			$done = 'cancelled';
		}
		wp_safe_redirect(
			add_query_arg(
				array(
					'tasdora' => 'confirm',
					'order'   => $order->get_id(),
					'key'     => $key,
					'done'    => $done,
				),
				home_url( '/' )
			)
		);
		exit;
	}

	/**
	 * Cancels orders that stayed unconfirmed too long.
	 *
	 * @return int Number of cancelled orders.
	 */
	public static function auto_cancel() {
		$hours = (int) Tasdora_Settings::get( 'auto_cancel' );
		if ( $hours <= 0 ) {
			return 0;
		}
		$orders = wc_get_orders(
			array(
				'status'       => Tasdora_Statuses::UNCONFIRMED,
				'date_created' => '<' . ( time() - $hours * HOUR_IN_SECONDS ),
				'limit'        => 50,
			)
		);
		$count  = 0;
		foreach ( $orders as $order ) {
			/* translators: %d: number of hours. */
			if ( self::cancel( $order, sprintf( _n( 'Not confirmed within %d hour, cancelled automatically.', 'Not confirmed within %d hours, cancelled automatically.', $hours, 'tasdora' ), $hours ), 'auto' ) ) {
				++$count;
			}
		}
		return $count;
	}
}
