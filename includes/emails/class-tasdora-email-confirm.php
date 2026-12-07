<?php
/**
 * "Please confirm your order" email.
 *
 * @package Tasdora
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sent to the customer when a cash on delivery order waits for confirmation. It can be edited or
 * switched off under WooCommerce → Settings → Emails like any WooCommerce email.
 */
class Tasdora_Email_Confirm extends WC_Email {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id             = 'tasdora_confirm';
		$this->customer_email = true;
		$this->title          = __( 'Confirm COD order (Tasdora)', 'tasdora' );
		$this->description    = __( 'Asks the customer to confirm a cash on delivery order with one tap.', 'tasdora' );
		$this->template_base  = TASDORA_DIR . 'templates/';
		$this->template_html  = 'emails/tasdora-confirm.php';
		$this->template_plain = 'emails/plain/tasdora-confirm.php';
		$this->placeholders   = array(
			'{order_date}'   => '',
			'{order_number}' => '',
		);
		parent::__construct();
	}

	/**
	 * Default subject.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( 'Please confirm your order #{order_number}', 'tasdora' );
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( 'Please confirm your order', 'tasdora' );
	}

	/**
	 * Default text above the button.
	 *
	 * @return string
	 */
	public function get_default_additional_content() {
		return __( 'If you did not place this order, you can ignore this email: unconfirmed orders are cancelled automatically.', 'tasdora' );
	}

	/**
	 * Sends the email.
	 *
	 * @param int           $order_id Order ID.
	 * @param WC_Order|bool $order    Order.
	 */
	public function trigger( $order_id, $order = false ) {
		$this->setup_locale();
		if ( $order_id && ! is_a( $order, 'WC_Order' ) ) {
			$order = wc_get_order( $order_id );
		}
		if ( is_a( $order, 'WC_Order' ) ) {
			$this->object                         = $order;
			$this->recipient                      = $order->get_billing_email();
			$this->placeholders['{order_date}']   = wc_format_datetime( $order->get_date_created() );
			$this->placeholders['{order_number}'] = $order->get_order_number();
		}
		if ( $this->is_enabled() && $this->get_recipient() ) {
			$this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		}
		$this->restore_locale();
	}

	/**
	 * HTML content.
	 *
	 * @return string
	 */
	public function get_content_html() {
		return wc_get_template_html(
			$this->template_html,
			array(
				'order'              => $this->object,
				'email_heading'      => $this->get_heading(),
				'additional_content' => $this->get_additional_content(),
				'confirm_url'        => Tasdora_Confirm::url( $this->object ),
				'sent_to_admin'      => false,
				'plain_text'         => false,
				'email'              => $this,
			),
			'',
			$this->template_base
		);
	}

	/**
	 * Plain text content.
	 *
	 * @return string
	 */
	public function get_content_plain() {
		return wc_get_template_html(
			$this->template_plain,
			array(
				'order'              => $this->object,
				'email_heading'      => $this->get_heading(),
				'additional_content' => $this->get_additional_content(),
				'confirm_url'        => Tasdora_Confirm::url( $this->object ),
				'sent_to_admin'      => false,
				'plain_text'         => true,
				'email'              => $this,
			),
			'',
			$this->template_base
		);
	}
}
