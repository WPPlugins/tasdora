/**
 * Tasdora: tells the cart which payment method is chosen in the block checkout, so the cash on
 * delivery fee is added or removed at once.
 */
( function () {
	'use strict';
	var data = window.wp && window.wp.data;
	var blocks = window.wc && window.wc.blocksCheckout;
	if ( ! data || ! blocks || ! blocks.extensionCartUpdate ) {
		return;
	}
	var last = null;
	data.subscribe( function () {
		var store = data.select( 'wc/store/payment' );
		if ( ! store || ! store.getActivePaymentMethod ) {
			return;
		}
		var method = store.getActivePaymentMethod();
		if ( method && method !== last ) {
			last = method;
			blocks.extensionCartUpdate( { namespace: 'tasdora', data: { payment_method: method } } );
		}
	} );
}() );
