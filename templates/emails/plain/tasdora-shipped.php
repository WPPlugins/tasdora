<?php
/**
 * "Your order is on the way" email (plain text).
 *
 * @package Tasdora
 *
 * @var WC_Order $order
 * @var array    $tracking
 * @var string   $email_heading
 * @var string   $additional_content
 * @var bool     $sent_to_admin
 * @var bool     $plain_text
 * @var WC_Email $email
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

echo '= ' . esc_html( wp_strip_all_tags( $email_heading ) ) . " =\n\n";

/* translators: %s: customer first name. */
echo esc_html( sprintf( __( 'Hello %s,', 'tasdora' ), $order->get_billing_first_name() ) ) . "\n\n";
echo esc_html__( 'Good news: your order is with the courier now.', 'tasdora' ) . "\n\n";

if ( '' !== $tracking['number'] ) {
	if ( '' !== $tracking['name'] ) {
		/* translators: %s: courier name. */
		echo esc_html( sprintf( __( 'Courier: %s', 'tasdora' ), $tracking['name'] ) ) . "\n";
	}
	/* translators: %s: tracking number. */
	echo esc_html( sprintf( __( 'Tracking number: %s', 'tasdora' ), $tracking['number'] ) ) . "\n";
	if ( '' !== $tracking['url'] ) {
		echo esc_url_raw( $tracking['url'] ) . "\n";
	}
	echo "\n";
}

do_action( 'woocommerce_email_order_details', $order, $sent_to_admin, $plain_text, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own email hook.

if ( $additional_content ) {
	echo esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) ) . "\n\n";
}

echo wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter.
