( function () {
	document.addEventListener( 'click', function ( event ) {
		var target = event.target.closest( '[data-cfw-confirm]' );

		if ( target && ! window.confirm( target.dataset.cfwConfirm ) ) {
			event.preventDefault();
		}
	} );
} )();
