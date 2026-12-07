<?php
/**
 * Plugin bootstrap.
 *
 * @package Tasdora
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Starts Tasdora when WooCommerce is active.
 */
class Tasdora_Plugin {

	/**
	 * Hooks, once WooCommerce is loaded.
	 */
	public static function init() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( __CLASS__, 'needs_woocommerce' ) );
			return;
		}
		Tasdora_Statuses::init();
		Tasdora_Confirm::init();
		Tasdora_Guard::init();
		Tasdora_Tracking::init();
		Tasdora_Cod_Rules::init();
		Tasdora_Risk::init();
		Tasdora_Stats::init();
		add_filter( 'woocommerce_email_classes', array( __CLASS__, 'emails' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		if ( is_admin() ) {
			Tasdora_Admin::init();
		}
		// The schedule may be missing after a site migration or a failed activation.
		if ( ! wp_next_scheduled( 'tasdora_hourly' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'tasdora_hourly' );
		}
	}

	/**
	 * The two Tasdora emails, listed under WooCommerce → Settings → Emails.
	 *
	 * @param array $emails Email classes.
	 * @return array
	 */
	public static function emails( $emails ) {
		require_once TASDORA_DIR . 'includes/emails/class-tasdora-email-confirm.php';
		require_once TASDORA_DIR . 'includes/emails/class-tasdora-email-shipped.php';
		$emails['Tasdora_Email_Confirm'] = new Tasdora_Email_Confirm();
		$emails['Tasdora_Email_Shipped'] = new Tasdora_Email_Shipped();
		return $emails;
	}

	/**
	 * Front-end style for the confirmation box and tracking page.
	 */
	public static function register_assets() {
		wp_register_style( 'tasdora', TASDORA_URL . 'assets/css/tasdora.css', array(), TASDORA_VERSION );
	}

	/**
	 * Notice when WooCommerce is missing.
	 */
	public static function needs_woocommerce() {
		// Only on the Plugins screen, and only for users who can fix it.
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && 'plugins' === $screen->id && current_user_can( 'activate_plugins' ) ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Tasdora needs WooCommerce. Please install and activate WooCommerce.', 'tasdora' ) . '</p></div>';
		}
	}

	/**
	 * Activation.
	 */
	public static function activate() {
		if ( false === get_option( Tasdora_Settings::OPTION ) ) {
			add_option( Tasdora_Settings::OPTION, Tasdora_Settings::defaults(), '', false );
		}
		if ( ! wp_next_scheduled( 'tasdora_hourly' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'tasdora_hourly' );
		}
	}

	/**
	 * Deactivation.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'tasdora_hourly' );
	}
}
