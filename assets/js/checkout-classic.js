/**
 * Tasdora: refreshes the order totals when the payment method changes, so the cash on delivery
 * fee is added or removed at once.
 */
( function ( $ ) {
	'use strict';
	$( document.body ).on( 'change', 'form.checkout input[name="payment_method"]', function () {
		$( document.body ).trigger( 'update_checkout' );
	} );
}( jQuery ) );
