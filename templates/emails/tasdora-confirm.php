<?php
/**
 * "Please confirm your order" email (HTML). Copy to yourtheme/woocommerce/emails/ to change it.
 *
 * @package Tasdora
 *
 * @var WC_Order $order
 * @var string   $email_heading
 * @var string   $additional_content
 * @var string   $confirm_url
 * @var bool     $sent_to_admin
 * @var bool     $plain_text
 * @var WC_Email $email
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

do_action( 'woocommerce_email_header', $email_heading, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own email hook. ?>

<p>
	<?php
	/* translators: %s: customer first name. */
	printf( esc_html__( 'Hello %s,', 'tasdora' ), esc_html( $order->get_billing_first_name() ) );
	?>
</p>
<p><?php esc_html_e( 'Thank you for your order. You chose cash on delivery, so we send it as soon as you confirm that the order is yours. It takes one tap:', 'tasdora' ); ?></p>
<p style="margin: 24px 0;">
	<a href="<?php echo esc_url( $confirm_url ); ?>" style="display:inline-block;padding:12px 24px;border-radius:4px;background:#1f7a3a;color:#ffffff;font-weight:bold;text-decoration:none;"><?php esc_html_e( 'Confirm my order', 'tasdora' ); ?></a>
</p>

<?php
do_action( 'woocommerce_email_order_details', $order, $sent_to_admin, $plain_text, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own email hook.
do_action( 'woocommerce_email_customer_details', $order, $sent_to_admin, $plain_text, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own email hook.

if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

do_action( 'woocommerce_email_footer', $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own email hook.
