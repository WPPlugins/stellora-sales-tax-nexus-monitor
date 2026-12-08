( function () {
	'use strict';
	if ( 'undefined' === typeof window.nexusStrNotice ) {
		return;
	}
	var cfg = window.nexusStrNotice;
	document.addEventListener( 'click', function ( event ) {
		var target = event.target;
		if ( ! target || ! target.closest ) {
			return;
		}
		var button = target.closest( '.nexus-str-threshold-notice .notice-dismiss' );
		if ( ! button ) {
			return;
		}
		var notice = button.closest( '.nexus-str-threshold-notice' );
		var state = notice ? notice.getAttribute( 'data-state' ) : '';
		if ( ! state || ! window.fetch || ! window.FormData ) {
			return;
		}
		var body = new window.FormData();
		body.append( 'action', 'nexus_str_dismiss_notice' );
		body.append( 'state', state );
		body.append( 'nonce', cfg.nonce );
		window.fetch( cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: body
		} );
	} );
}() );
