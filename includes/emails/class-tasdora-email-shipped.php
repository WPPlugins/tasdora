<?php
/**
 * "Your order is on the way" email.
 *
 * @package Tasdora
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sent to the customer when an order is marked as shipped, with the courier and tracking number.
 */
class Tasdora_Email_Shipped extends WC_Email {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id             = 'tasdora_shipped';
		$this->customer_email = true;
		$this->title          = __( 'Order shipped (Tasdora)', 'tasdora' );
		$this->description    = __( 'Tells the customer that the order is with the courier, with the tracking number.', 'tasdora' );
		$this->template_base  = TASDORA_DIR . 'templates/';
		$this->template_html  = 'emails/tasdora-shipped.php';
		$this->template_plain = 'emails/plain/tasdora-shipped.php';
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
		return __( 'Your order #{order_number} is on the way', 'tasdora' );
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( 'Your order is on the way', 'tasdora' );
	}

	/**
	 * Default text below the details.
	 *
	 * @return string
	 */
	public function get_default_additional_content() {
		return __( 'Please keep the cash ready when the courier arrives. Thank you for shopping with us!', 'tasdora' );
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
	 * Template arguments.
	 *
	 * @param bool $plain Plain text.
	 * @return array
	 */
	private function args( $plain ) {
		return array(
			'order'              => $this->object,
			'tracking'           => Tasdora_Tracking::get( $this->object ),
			'email_heading'      => $this->get_heading(),
			'additional_content' => $this->get_additional_content(),
			'sent_to_admin'      => false,
			'plain_text'         => $plain,
			'email'              => $this,
		);
	}

	/**
	 * HTML content.
	 *
	 * @return string
	 */
	public function get_content_html() {
		return wc_get_template_html( $this->template_html, $this->args( false ), '', $this->template_base );
	}

	/**
	 * Plain text content.
	 *
	 * @return string
	 */
	public function get_content_plain() {
		return wc_get_template_html( $this->template_plain, $this->args( true ), '', $this->template_base );
	}
}
