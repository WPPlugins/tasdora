<?php
/**
 * Plugin Name:       Tasdora – COD Order Confirmation, Fake Order Blocker & Courier Tracking for WooCommerce
 * Plugin URI:        https://wordpress.org/plugins/tasdora/
 * Description:       Cut fake cash on delivery orders: customers confirm COD orders with one tap or on WhatsApp, risky buyers are flagged or blocked, and every order gets courier tracking for TCS, Leopards, PostEx, Trax, M&P and more.
 * Version:           1.0.1
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Muhammad Mujahid Sarfraz
 * Author URI:        https://profiles.wordpress.org/mujahidwp/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       tasdora
 * WC requires at least: 9.0
 * WC tested up to:   11.3
 *
 * @package Tasdora
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TASDORA_VERSION', '1.0.1' );
define( 'TASDORA_FILE', __FILE__ );
define( 'TASDORA_DIR', plugin_dir_path( __FILE__ ) );
define( 'TASDORA_URL', plugin_dir_url( __FILE__ ) );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', TASDORA_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', TASDORA_FILE, true );
		}
	}
);

require_once TASDORA_DIR . 'includes/class-tasdora-settings.php';
require_once TASDORA_DIR . 'includes/class-tasdora-phone.php';
require_once TASDORA_DIR . 'includes/class-tasdora-couriers.php';
require_once TASDORA_DIR . 'includes/class-tasdora-statuses.php';
require_once TASDORA_DIR . 'includes/class-tasdora-history.php';
require_once TASDORA_DIR . 'includes/class-tasdora-stats.php';
require_once TASDORA_DIR . 'includes/class-tasdora-risk.php';
require_once TASDORA_DIR . 'includes/class-tasdora-cod-rules.php';
require_once TASDORA_DIR . 'includes/class-tasdora-confirm.php';
require_once TASDORA_DIR . 'includes/class-tasdora-guard.php';
require_once TASDORA_DIR . 'includes/class-tasdora-tracking.php';
require_once TASDORA_DIR . 'includes/class-tasdora-import.php';
require_once TASDORA_DIR . 'includes/class-tasdora-admin.php';
require_once TASDORA_DIR . 'includes/class-tasdora-plugin.php';

register_activation_hook( __FILE__, array( 'Tasdora_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Tasdora_Plugin', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'Tasdora_Plugin', 'init' ) );
