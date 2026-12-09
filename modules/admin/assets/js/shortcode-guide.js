( function () {
	function fallbackCopy( text ) {
		var area = document.createElement( 'textarea' );
		area.value = text;
		area.setAttribute( 'readonly', '' );
		area.style.position = 'fixed';
		area.style.top = '0';
		area.style.left = '-9999px';
		area.style.opacity = '0';
		document.body.appendChild( area );
		area.focus();
		area.select();
		if ( typeof area.setSelectionRange === 'function' ) {
			area.setSelectionRange( 0, text.length );
		}
		var ok = false;
		try {
			ok = document.execCommand( 'copy' );
		} catch ( err ) {
			ok = false;
		}
		document.body.removeChild( area );
		return ok;
	}

	document.addEventListener( 'click', function ( event ) {
		var button = event.target && event.target.closest ? event.target.closest( '.gear-engine-guide__copy' ) : null;
		if ( ! button ) {
			return;
		}
		var text = button.getAttribute( 'data-copy' ) || '';
		if ( ! text ) {
			return;
		}
		var original = button.textContent;
		var showFeedback = function ( label ) {
			button.textContent = label;
			setTimeout( function () {
				button.textContent = original;
			}, 1400 );
		};

		if ( navigator.clipboard && typeof navigator.clipboard.writeText === 'function' && window.isSecureContext ) {
			navigator.clipboard.writeText( text ).then(
				function () {
					showFeedback( '✓' );
				},
				function () {
					showFeedback( fallbackCopy( text ) ? '✓' : 'Feilet' );
				}
			);
			return;
		}

		showFeedback( fallbackCopy( text ) ? '✓' : 'Feilet' );
	} );
}() );
