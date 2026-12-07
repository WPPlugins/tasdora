<?php
/**
 * Couriers.
 *
 * @package Tasdora
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The couriers a store can choose for an order, each with a tracking address. The list is
 * edited in the settings as "Name | address" lines; {number} in an address is replaced with the
 * tracking number. Without {number}, the customer opens the courier's site and pastes the number.
 */
class Tasdora_Couriers {

	/**
	 * Default list, one "Name | address" per line.
	 *
	 * @return string
	 */
	public static function default_list() {
		$presets = self::presets();
		$base    = Tasdora_Phone::store_country();
		return implode( "\n", isset( $presets[ $base ] ) ? $presets[ $base ]['list'] : $presets['PK']['list'] );
	}

	/**
	 * Ready-made courier lists for the countries where cash on delivery is common. Each entry
	 * links to the courier's own tracking page.
	 *
	 * @return array Country code => array( label, list ).
	 */
	public static function presets() {
		return array(
			'PK' => array(
				'label' => __( 'Pakistan', 'tasdora' ),
				'list'  => array(
					'TCS | https://www.tcsexpress.com/track',
					'Leopards | https://www.leopardscourier.com/',
					'PostEx | https://postex.pk/tracking',
					'Trax | https://trax.pk/',
					'M&P | https://www.mulphilog.com/',
					'Call Courier | https://callcourier.com.pk/',
					'BlueEX | https://www.blue-ex.com/',
					'Swyft | https://www.swyftlogistics.com/',
					'Pakistan Post | https://ep.gov.pk/',
				),
			),
			'BD' => array(
				'label' => __( 'Bangladesh', 'tasdora' ),
				'list'  => array(
					'Steadfast | https://steadfast.com.bd/',
					'Pathao | https://pathao.com/courier/',
					'RedX | https://redx.com.bd/',
					'Paperfly | https://paperfly.com.bd/',
					'Sundarban | https://sundarbancourierltd.com/',
					'eCourier | https://ecourier.com.bd/',
				),
			),
			'IN' => array(
				'label' => __( 'India', 'tasdora' ),
				'list'  => array(
					'Delhivery | https://www.delhivery.com/',
					'Blue Dart | https://www.bluedart.com/',
					'DTDC | https://www.dtdc.in/',
					'Ekart | https://ekartlogistics.com/',
					'Xpressbees | https://www.xpressbees.com/',
					'India Post | https://www.indiapost.gov.in/',
				),
			),
			'AE' => array(
				'label' => __( 'United Arab Emirates', 'tasdora' ),
				'list'  => array(
					'Aramex | https://www.aramex.com/',
					'Emirates Post | https://www.emiratespost.ae/',
					'DHL | https://www.dhl.com/',
					'iMile | https://www.imile.com/',
				),
			),
			'SA' => array(
				'label' => __( 'Saudi Arabia', 'tasdora' ),
				'list'  => array(
					'SMSA | https://www.smsaexpress.com/',
					'Aramex | https://www.aramex.com/',
					'SPL | https://splonline.com.sa/',
					'J&T Express | https://www.jtexpress.sa/',
				),
			),
			'EG' => array(
				'label' => __( 'Egypt', 'tasdora' ),
				'list'  => array(
					'Bosta | https://bosta.co/',
					'Aramex | https://www.aramex.com/',
					'Egypt Post | https://egyptpost.gov.eg/',
					'J&T Express | https://www.jtexpress-eg.com/',
				),
			),
		);
	}

	/**
	 * Parses a "Name | address" list.
	 *
	 * @param string $text List.
	 * @return array Key => array( name, url ).
	 */
	public static function parse( $text ) {
		$couriers = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
			$parts = array_map( 'trim', explode( '|', $line, 2 ) );
			$name  = sanitize_text_field( $parts[0] );
			if ( '' === $name ) {
				continue;
			}
			// esc_url_raw() drops curly braces, so the placeholder is swapped out while cleaning.
			$raw = isset( $parts[1] ) ? str_ireplace( '{number}', 'TASDORANUMBER', $parts[1] ) : '';
			$url = '' !== $raw ? str_replace( 'TASDORANUMBER', '{number}', esc_url_raw( $raw, array( 'http', 'https' ) ) ) : '';
			$key = sanitize_title( $name );
			if ( '' !== $key && ! isset( $couriers[ $key ] ) ) {
				$couriers[ $key ] = array(
					'name' => $name,
					'url'  => $url,
				);
			}
		}
		return $couriers;
	}

	/**
	 * The couriers from the settings.
	 *
	 * @return array Key => array( name, url ).
	 */
	public static function all() {
		$list = (string) Tasdora_Settings::get( 'couriers' );
		return self::parse( '' !== trim( $list ) ? $list : self::default_list() );
	}

	/**
	 * Display name of a courier key.
	 *
	 * @param string $key Courier key.
	 * @return string
	 */
	public static function name( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ]['name'] : (string) $key;
	}

	/**
	 * The tracking address for a parcel.
	 *
	 * @param string $key    Courier key.
	 * @param string $number Tracking number.
	 * @return string URL, or "".
	 */
	public static function tracking_url( $key, $number ) {
		$all = self::all();
		if ( ! isset( $all[ $key ] ) || '' === $all[ $key ]['url'] ) {
			return '';
		}
		return str_replace( '{number}', rawurlencode( (string) $number ), $all[ $key ]['url'] );
	}

	/**
	 * Whether the address already contains the number (no copy and paste needed).
	 *
	 * @param string $key Courier key.
	 * @return bool
	 */
	public static function links_directly( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) && false !== strpos( $all[ $key ]['url'], '{number}' );
	}
}
