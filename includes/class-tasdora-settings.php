<?php
/**
 * Settings.
 *
 * @package Tasdora
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Site-wide settings, stored in one option. The settings page has tabs; each tab saves only
 * its own settings, so saving one tab never resets another.
 */
class Tasdora_Settings {

	const OPTION = 'tasdora_settings';

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		$base = Tasdora_Phone::store_country();
		return array(
			// Confirmation.
			'confirm'            => true,
			'confirm_min'        => 0,
			'risk_confirm'       => true,
			'auto_cancel'        => 48,
			'store_whatsapp'     => '',
			'wa_message'         => '',
			// Protection.
			'phone_check'        => true,
			'phone_countries'    => array( isset( Tasdora_Phone::countries()[ $base ] ) ? $base : 'PK' ),
			'daily_limit'        => 3,
			'risky_returns'      => 2,
			'risky_action'       => 'no_cod',
			'first_order_limit'  => 0,
			'block_phones'       => '',
			'block_emails'       => '',
			// COD fee and rules.
			'fee_type'           => 'none',
			'fee_amount'         => 0,
			'fee_label'          => '',
			'fee_free_above'     => 0,
			'cod_min'            => 0,
			'cod_max'            => 0,
			'area_mode'          => 'all',
			'area_states'        => array(),
			'area_cities'        => '',
			'area_postcodes'     => '',
			'ship_mode'          => 'all',
			'ship_methods'       => array(),
			'no_categories'      => array(),
			'no_roles'           => array(),
			// Couriers and tracking.
			'couriers'           => '',
			'wa_shipped_message' => '',
			// Advanced.
			'return_cost'        => 0,
			'delete_on_remove'   => false,
		);
	}

	/**
	 * Which settings each tab of the settings page holds.
	 *
	 * @return array Tab => keys.
	 */
	public static function tabs() {
		return array(
			'confirm'    => array( 'confirm', 'confirm_min', 'risk_confirm', 'auto_cancel', 'store_whatsapp', 'wa_message' ),
			'protection' => array( 'phone_check', 'phone_countries', 'daily_limit', 'risky_returns', 'risky_action', 'first_order_limit', 'block_phones', 'block_emails' ),
			'cod'        => array( 'fee_type', 'fee_amount', 'fee_label', 'fee_free_above', 'cod_min', 'cod_max', 'area_mode', 'area_states', 'area_cities', 'area_postcodes', 'ship_mode', 'ship_methods', 'no_categories', 'no_roles' ),
			'couriers'   => array( 'couriers', 'wa_shipped_message' ),
			'advanced'   => array( 'return_cost', 'delete_on_remove' ),
		);
	}

	/**
	 * All settings with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		// Version 1.0.0 had a Pakistan-only phone check.
		if ( isset( $saved['pk_phone'] ) && ! isset( $saved['phone_check'] ) ) {
			$saved['phone_check'] = (bool) $saved['pk_phone'];
		}
		unset( $saved['pk_phone'] );
		return array_merge( self::defaults(), $saved );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Fills the placeholders of a WhatsApp message.
	 *
	 * @param string   $template Message.
	 * @param WC_Order $order    Order.
	 * @return string
	 */
	private static function fill( $template, $order ) {
		$t = Tasdora_Tracking::get( $order );
		return strtr(
			$template,
			array(
				'{name}'     => $order->get_billing_first_name(),
				'{order}'    => '#' . $order->get_order_number(),
				'{total}'    => html_entity_decode( wp_strip_all_tags( wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) ) ), ENT_QUOTES, 'UTF-8' ),
				'{site}'     => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
				'{link}'     => Tasdora_Confirm::url( $order ),
				'{courier}'  => $t['name'],
				'{tracking}' => $t['number'],
				'{track}'    => '' !== $t['url'] ? $t['url'] : $order->get_view_order_url(),
			)
		);
	}

	/**
	 * The WhatsApp message the store sends to ask for confirmation, with placeholders filled in.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public static function whatsapp_message( $order ) {
		$template = trim( (string) self::get( 'wa_message' ) );
		if ( '' === $template ) {
			$template = self::default_wa_message();
		}
		return self::fill( $template, $order );
	}

	/**
	 * The WhatsApp message with the tracking details, for shipped orders.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public static function whatsapp_shipped_message( $order ) {
		$template = trim( (string) self::get( 'wa_shipped_message' ) );
		if ( '' === $template ) {
			$template = self::default_wa_shipped_message();
		}
		return self::fill( $template, $order );
	}

	/**
	 * Default confirmation message.
	 *
	 * @return string
	 */
	public static function default_wa_message() {
		return __( "Hello {name}, thank you for your order {order} at {site} ({total}, cash on delivery).\nPlease confirm it here so we can send it: {link}", 'tasdora' );
	}

	/**
	 * Default shipped message.
	 *
	 * @return string
	 */
	public static function default_wa_shipped_message() {
		return __( "Hello {name}, your order {order} is on its way with {courier}.\nTracking number: {tracking}\nTrack it here: {track}", 'tasdora' );
	}

	/**
	 * What happens to customers with too many returned orders.
	 *
	 * @return array
	 */
	public static function risky_actions() {
		return array(
			'flag'   => __( 'Only flag the order for me', 'tasdora' ),
			'no_cod' => __( 'Hide cash on delivery, so they must pay in advance', 'tasdora' ),
			'block'  => __( 'Block the order', 'tasdora' ),
		);
	}

	/**
	 * Sanitizes the settings form. Only the settings of the tab that was saved change.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$out   = self::all();
		$tabs  = self::tabs();
		$tab   = isset( $input['_tab'] ) ? sanitize_key( $input['_tab'] ) : '';
		// Without a tab (a full array, for example from code), every setting is taken from the input.
		$keys  = isset( $tabs[ $tab ] ) ? $tabs[ $tab ] : array_keys( self::defaults() );
		$clean = self::clean( $input );
		foreach ( $keys as $key ) {
			$out[ $key ] = $clean[ $key ];
		}
		return $out;
	}

	/**
	 * Cleans every setting from raw input. Missing checkboxes are off; missing lists are empty.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	private static function clean( array $input ) {
		$num    = function ( $key, $max = PHP_INT_MAX ) use ( $input ) {
			return isset( $input[ $key ] ) ? min( $max, max( 0, (float) wc_format_decimal( $input[ $key ] ) ) ) : 0;
		};
		$pick   = function ( $key, array $allowed, $fallback ) use ( $input ) {
			$value = isset( $input[ $key ] ) ? sanitize_key( $input[ $key ] ) : '';
			return in_array( $value, $allowed, true ) ? $value : $fallback;
		};
		$list   = function ( $key, array $allowed ) use ( $input ) {
			$values = isset( $input[ $key ] ) ? array_map( 'sanitize_text_field', array_map( 'strval', (array) $input[ $key ] ) ) : array();
			return array_values( array_unique( array_intersect( $values, $allowed ) ) );
		};
		$text   = function ( $key ) use ( $input ) {
			return isset( $input[ $key ] ) ? sanitize_textarea_field( $input[ $key ] ) : '';
		};
		$modes  = array( 'all', 'only', 'except' );
		$phones = array_keys( Tasdora_Phone::countries() );
		return array(
			'confirm'            => ! empty( $input['confirm'] ),
			'confirm_min'        => $num( 'confirm_min' ),
			'risk_confirm'       => ! empty( $input['risk_confirm'] ),
			'auto_cancel'        => (int) $num( 'auto_cancel', 720 ),
			'store_whatsapp'     => isset( $input['store_whatsapp'] ) ? Tasdora_Phone::normalize( $input['store_whatsapp'], Tasdora_Phone::store_country() ) : '',
			'wa_message'         => $text( 'wa_message' ),
			'phone_check'        => ! empty( $input['phone_check'] ),
			'phone_countries'    => $list( 'phone_countries', $phones ),
			'daily_limit'        => (int) $num( 'daily_limit', 100 ),
			'risky_returns'      => (int) $num( 'risky_returns', 50 ),
			'risky_action'       => $pick( 'risky_action', array_keys( self::risky_actions() ), 'no_cod' ),
			'first_order_limit'  => $num( 'first_order_limit' ),
			'block_phones'       => isset( $input['block_phones'] ) ? self::clean_lines( $input['block_phones'], 'phone' ) : '',
			'block_emails'       => isset( $input['block_emails'] ) ? self::clean_lines( $input['block_emails'], 'email' ) : '',
			'fee_type'           => $pick( 'fee_type', array( 'none', 'fixed', 'percent' ), 'none' ),
			'fee_amount'         => $num( 'fee_amount', 1000000 ),
			'fee_label'          => isset( $input['fee_label'] ) ? sanitize_text_field( $input['fee_label'] ) : '',
			'fee_free_above'     => $num( 'fee_free_above' ),
			'cod_min'            => $num( 'cod_min' ),
			'cod_max'            => $num( 'cod_max' ),
			'area_mode'          => $pick( 'area_mode', $modes, 'all' ),
			'area_states'        => $list( 'area_states', array_keys( Tasdora_Cod_Rules::state_choices() ) ),
			'area_cities'        => isset( $input['area_cities'] ) ? self::clean_plain_lines( $input['area_cities'] ) : '',
			'area_postcodes'     => isset( $input['area_postcodes'] ) ? self::clean_plain_lines( $input['area_postcodes'], true ) : '',
			'ship_mode'          => $pick( 'ship_mode', $modes, 'all' ),
			'ship_methods'       => $list( 'ship_methods', array_keys( Tasdora_Cod_Rules::shipping_choices() ) ),
			'no_categories'      => array_map( 'intval', $list( 'no_categories', array_map( 'strval', array_keys( Tasdora_Cod_Rules::category_choices() ) ) ) ),
			'no_roles'           => $list( 'no_roles', array_keys( Tasdora_Cod_Rules::role_choices() ) ),
			'couriers'           => isset( $input['couriers'] ) ? self::clean_couriers( $input['couriers'] ) : '',
			'wa_shipped_message' => $text( 'wa_shipped_message' ),
			'return_cost'        => $num( 'return_cost', 1000000 ),
			'delete_on_remove'   => ! empty( $input['delete_on_remove'] ),
		);
	}

	/**
	 * Cleans a list with one phone number or email address per line.
	 *
	 * @param string $text Text.
	 * @param string $kind "phone" or "email".
	 * @return string
	 */
	public static function clean_lines( $text, $kind ) {
		$out = array();
		foreach ( preg_split( '/[\r\n,;]+/', (string) $text ) as $line ) {
			$line  = trim( $line );
			$value = 'phone' === $kind ? Tasdora_Phone::normalize( $line, Tasdora_Phone::store_country() ) : sanitize_email( strtolower( $line ) );
			if ( '' !== $value && ! in_array( $value, $out, true ) ) {
				$out[] = $value;
			}
		}
		return implode( "\n", $out );
	}

	/**
	 * Cleans a list of plain values (cities, postcodes), one per line.
	 *
	 * @param string $text      Text.
	 * @param bool   $postcodes Whether these are postcodes (uppercase, * allowed).
	 * @return string
	 */
	public static function clean_plain_lines( $text, $postcodes = false ) {
		$out = array();
		foreach ( preg_split( '/[\r\n,;]+/', (string) $text ) as $line ) {
			$line = trim( sanitize_text_field( $line ) );
			if ( $postcodes ) {
				$line = strtoupper( preg_replace( '/[^A-Za-z0-9*\- ]/', '', $line ) );
			}
			if ( '' !== $line && ! in_array( $line, $out, true ) ) {
				$out[] = $line;
			}
		}
		return implode( "\n", $out );
	}

	/**
	 * Cleans the courier list, keeping the "Name | address" form.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function clean_couriers( $text ) {
		$lines = array();
		foreach ( Tasdora_Couriers::parse( $text ) as $courier ) {
			$lines[] = $courier['name'] . ( '' !== $courier['url'] ? ' | ' . $courier['url'] : '' );
		}
		return implode( "\n", $lines );
	}

	/**
	 * A list setting as an array.
	 *
	 * @param string $key Setting key.
	 * @return string[]
	 */
	public static function lines( $key ) {
		return array_values( array_filter( array_map( 'trim', explode( "\n", (string) self::get( $key ) ) ) ) );
	}
}
