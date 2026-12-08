( function () {
	'use strict';
	var type = document.getElementById( 'nexus-str-period-type' );
	if ( ! type ) {
		return;
	}
	var form = type.form;
	function sync() {
		var month = form.querySelector( '.nexus-str-month' );
		var quarter = form.querySelector( '.nexus-str-quarter' );
		if ( month ) {
			month.style.display = 'month' === type.value ? '' : 'none';
		}
		if ( quarter ) {
			quarter.style.display = 'quarter' === type.value ? '' : 'none';
		}
	}
	type.addEventListener( 'change', sync );
	sync();
}() );
