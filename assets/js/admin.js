/**
 * Tasdora admin: fills the courier list from a country's ready-made list.
 */
( function () {
	'use strict';

	var button = document.getElementById( 'tasdora-preset-apply' );
	var select = document.getElementById( 'tasdora-preset' );
	var list = document.getElementById( 'tasdora-couriers' );
	var presets = window.tasdoraPresets || {};

	if ( ! button || ! select || ! list ) {
		return;
	}

	button.addEventListener( 'click', function () {
		var value = presets[ select.value ];
		if ( ! value ) {
			return;
		}
		if ( list.value.trim() !== '' && list.value.trim() !== value.trim() && ! window.confirm( button.getAttribute( 'data-confirm' ) || 'Replace the current courier list?' ) ) {
			return;
		}
		list.value = value;
		list.focus();
	} );
}() );
