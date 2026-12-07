<?php
/**
 * Uninstall. Order statuses, tracking numbers and notes stay with the orders; the settings are
 * removed only when "Also delete the settings" was switched on.
 *
 * @package Tasdora
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Removes Tasdora data from the current site.
 */
function tasdora_uninstall_site() {
	wp_clear_scheduled_hook( 'tasdora_hourly' );
	$tasdora_settings = get_option( 'tasdora_settings' );
	if ( is_array( $tasdora_settings ) && ! empty( $tasdora_settings['delete_on_remove'] ) ) {
		delete_option( 'tasdora_settings' );
		delete_option( 'tasdora_stats' );
		delete_option( 'woocommerce_tasdora_confirm_settings' );
		delete_option( 'woocommerce_tasdora_shipped_settings' );
	}
}

if ( is_multisite() ) {
	$tasdora_sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $tasdora_sites as $tasdora_site ) {
		switch_to_blog( (int) $tasdora_site );
		tasdora_uninstall_site();
		restore_current_blog();
	}
} else {
	tasdora_uninstall_site();
}
