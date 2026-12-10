( function () {
	'use strict';

	// Confirm before destructive forms.
	document.querySelectorAll( 'form[data-confirm]' ).forEach( function ( form ) {
		form.addEventListener( 'submit', function ( e ) {
			if ( ! window.confirm( form.getAttribute( 'data-confirm' ) ) ) {
				e.preventDefault();
			}
		} );
	} );

	// Ctrl/Cmd + Enter sends the reply; the status picker only matters for real replies.
	var composer = document.querySelector( '.wpd-composer' );
	if ( composer ) {
		var area = composer.querySelector( 'textarea' );
		var after = composer.querySelector( '.wpd-after' );

		if ( area ) {
			area.addEventListener( 'keydown', function ( e ) {
				if ( ( e.ctrlKey || e.metaKey ) && 'Enter' === e.key ) {
					e.preventDefault();
					if ( composer.reportValidity() ) {
						composer.submit();
					}
				}
			} );
		}

		composer.querySelectorAll( 'input[name="kind"]' ).forEach( function ( radio ) {
			radio.addEventListener( 'change', function () {
				if ( after ) {
					after.style.display = 'reply' === radio.value ? '' : 'none';
				}
			} );
		} );
	}
}() );
