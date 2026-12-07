<?php
/**
 * "Your order is on the way" email (HTML). Copy to yourtheme/woocommerce/emails/ to change it.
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

do_action( 'woocommerce_email_header', $email_heading, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own email hook. ?>

<p>
	<?php
	/* translators: %s: customer first name. */
	printf( esc_html__( 'Hello %s,', 'tasdora' ), esc_html( $order->get_billing_first_name() ) );
	?>
</p>
<p><?php esc_html_e( 'Good news: your order is with the courier now.', 'tasdora' ); ?></p>

<?php if ( '' !== $tracking['number'] ) : ?>
	<p>
		<?php
		if ( '' !== $tracking['name'] ) {
			/* translators: %s: courier name. */
			printf( esc_html__( 'Courier: %s', 'tasdora' ), '<strong>' . esc_html( $tracking['name'] ) . '</strong>' );
			echo '<br>';
		}
		/* translators: %s: tracking number. */
		printf( esc_html__( 'Tracking number: %s', 'tasdora' ), '<strong>' . esc_html( $tracking['number'] ) . '</strong>' );
		?>
	</p>
	<?php if ( '' !== $tracking['url'] ) : ?>
		<p style="margin: 20px 0;">
			<a href="<?php echo esc_url( $tracking['url'] ); ?>" style="display:inline-block;padding:12px 24px;border-radius:4px;background:#1f7a3a;color:#ffffff;font-weight:bold;text-decoration:none;"><?php esc_html_e( 'Track the parcel', 'tasdora' ); ?></a>
		</p>
		<?php if ( ! $tracking['direct'] ) : ?>
			<p><?php esc_html_e( 'Enter the tracking number on the courier\'s page.', 'tasdora' ); ?></p>
		<?php endif; ?>
	<?php endif; ?>
<?php endif; ?>

<?php
do_action( 'woocommerce_email_order_details', $order, $sent_to_admin, $plain_text, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own email hook.

if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

do_action( 'woocommerce_email_footer', $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own email hook.
