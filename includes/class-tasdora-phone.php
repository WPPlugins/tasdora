<?php
/**
 * Phone numbers.
 *
 * @package Tasdora
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Mobile numbers are written in many ways: 0300 1234567, +92 300-1234567, 0092 3001234567 or
 * 923001234567. Tasdora stores them in international form without the plus (923001234567), so
 * one customer is recognized however they type it, and WhatsApp links work. Countries where cash
 * on delivery is common have their own mobile number rules.
 */
class Tasdora_Phone {

	/**
	 * Countries with mobile number rules: calling code, national mobile pattern (without the
	 * leading 0) and an example as people there write it.
	 *
	 * @return array Country code => array( cc, mobile, example, local ).
	 */
	public static function countries() {
		return array(
			'PK' => array(
				'cc'      => '92',
				'mobile'  => '/^3\d{9}$/',
				'example' => '0300 1234567',
				'local'   => true,
			),
			'BD' => array(
				'cc'      => '880',
				'mobile'  => '/^1[3-9]\d{8}$/',
				'example' => '01712 345678',
				'local'   => true,
			),
			'IN' => array(
				'cc'      => '91',
				'mobile'  => '/^[6-9]\d{9}$/',
				'example' => '98765 43210',
				'local'   => false,
			),
			'NP' => array(
				'cc'      => '977',
				'mobile'  => '/^9[678]\d{8}$/',
				'example' => '984 1234567',
				'local'   => false,
			),
			'LK' => array(
				'cc'      => '94',
				'mobile'  => '/^7\d{8}$/',
				'example' => '071 234 5678',
				'local'   => true,
			),
			'AE' => array(
				'cc'      => '971',
				'mobile'  => '/^5\d{8}$/',
				'example' => '050 123 4567',
				'local'   => true,
			),
			'SA' => array(
				'cc'      => '966',
				'mobile'  => '/^5\d{8}$/',
				'example' => '050 123 4567',
				'local'   => true,
			),
			'EG' => array(
				'cc'      => '20',
				'mobile'  => '/^1[0125]\d{8}$/',
				'example' => '010 1234 5678',
				'local'   => true,
			),
		);
	}

	/**
	 * A number with only digits, in international form when the country is known.
	 *
	 * @param string $phone   Phone number as typed.
	 * @param string $country Country code of the address (optional).
	 * @return string Digits, or "" when there are none.
	 */
	public static function normalize( $phone, $country = '' ) {
		$phone  = trim( (string) $phone );
		$digits = preg_replace( '/\D+/', '', $phone );
		if ( '' === $digits ) {
			return '';
		}
		$intl = 0 === strpos( $phone, '+' );
		if ( 0 === strpos( $digits, '00' ) ) {
			$digits = substr( $digits, 2 );
			$intl   = true;
		}
		$rules = self::countries();
		$c     = isset( $rules[ $country ] ) ? $rules[ $country ] : null;
		if ( ! $c ) {
			// Without a country, a Pakistani number in local form is still recognized (stored data
			// from earlier versions is Pakistani).
			if ( ! $intl && 11 === strlen( $digits ) && 0 === strpos( $digits, '03' ) ) {
				return '92' . substr( $digits, 1 );
			}
			if ( ! $intl && 10 === strlen( $digits ) && 0 === strpos( $digits, '3' ) ) {
				return '92' . $digits;
			}
			return $digits;
		}
		if ( $intl ) {
			return $digits;
		}
		$cc = $c['cc'];
		// Already international (923001234567), local with the trunk 0 (03001234567) or local
		// without it (3001234567).
		if ( 0 === strpos( $digits, $cc ) && preg_match( $c['mobile'], substr( $digits, strlen( $cc ) ) ) ) {
			return $digits;
		}
		$national = ltrim( $digits, '0' );
		if ( preg_match( $c['mobile'], $national ) ) {
			return $cc . $national;
		}
		return $digits;
	}

	/**
	 * Whether a number is a mobile number of the country.
	 *
	 * @param string $phone   Phone number as typed.
	 * @param string $country Country code.
	 * @return bool
	 */
	public static function is_mobile( $phone, $country ) {
		$rules = self::countries();
		if ( ! isset( $rules[ $country ] ) ) {
			return true;
		}
		$digits = self::normalize( $phone, $country );
		$cc     = $rules[ $country ]['cc'];
		return 0 === strpos( $digits, $cc ) && (bool) preg_match( $rules[ $country ]['mobile'], substr( $digits, strlen( $cc ) ) );
	}

	/**
	 * Whether a number is a Pakistani mobile number (3XX XXXXXXX).
	 *
	 * @param string $phone Phone number as typed.
	 * @return bool
	 */
	public static function is_pk_mobile( $phone ) {
		return self::is_mobile( $phone, 'PK' );
	}

	/**
	 * The country of an international number, from its calling code.
	 *
	 * @param string $digits Number in international form.
	 * @return string Country code, or "".
	 */
	public static function country_of( $digits ) {
		foreach ( self::countries() as $code => $c ) {
			if ( 0 === strpos( $digits, $c['cc'] ) && preg_match( $c['mobile'], substr( $digits, strlen( $c['cc'] ) ) ) ) {
				return $code;
			}
		}
		return '';
	}

	/**
	 * The number as people write it: 0300 1234567 in Pakistan, +880 1712345678 elsewhere.
	 * Unknown numbers stay as typed.
	 *
	 * @param string $phone   Phone number.
	 * @param string $country Country code (optional).
	 * @return string
	 */
	public static function display( $phone, $country = '' ) {
		$digits = self::normalize( $phone, $country );
		if ( preg_match( '/^92(3\d{2})(\d{7})$/', $digits, $m ) ) {
			return '0' . $m[1] . ' ' . $m[2];
		}
		$code = self::country_of( $digits );
		if ( '' !== $code ) {
			$cc = self::countries()[ $code ]['cc'];
			return '+' . $cc . ' ' . substr( $digits, strlen( $cc ) );
		}
		return (string) $phone;
	}

	/**
	 * A WhatsApp chat link with a prepared message. Opens WhatsApp on phones and WhatsApp Web
	 * on computers. Nothing is sent until the person presses send.
	 *
	 * @param string $phone   Phone number.
	 * @param string $message Message.
	 * @param string $country Country code (optional).
	 * @return string URL, or "" when there is no number.
	 */
	public static function whatsapp_url( $phone, $message = '', $country = '' ) {
		$digits = self::normalize( $phone, $country );
		if ( strlen( $digits ) < 8 ) {
			return '';
		}
		$url = 'https://wa.me/' . $digits;
		return '' !== $message ? $url . '?text=' . rawurlencode( $message ) : $url;
	}

	/**
	 * The store's own country, for its WhatsApp number.
	 *
	 * @return string
	 */
	public static function store_country() {
		return function_exists( 'WC' ) && WC()->countries ? (string) WC()->countries->get_base_country() : '';
	}
}
