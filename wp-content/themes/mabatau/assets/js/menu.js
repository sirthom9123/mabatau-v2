/* Phone menu: a button that opens a panel. Without JavaScript the links stay visible. */
( function () {
	document.querySelectorAll( '.mb-header' ).forEach( function ( header ) {
		var button = header.querySelector( '.mb-menu-button' );
		if ( ! button ) {
			return;
		}
		function set( open ) {
			header.classList.toggle( 'is-open', open );
			button.setAttribute( 'aria-expanded', String( open ) );
			button.textContent = open ? button.dataset.close : button.dataset.open;
		}
		header.classList.add( 'has-menu-button' );
		button.hidden = false;
		button.addEventListener( 'click', function () {
			set( ! header.classList.contains( 'is-open' ) );
		} );
		header.addEventListener( 'keydown', function ( event ) {
			if ( 'Escape' === event.key && header.classList.contains( 'is-open' ) ) {
				set( false );
				button.focus();
			}
		} );
	} );
}() );
