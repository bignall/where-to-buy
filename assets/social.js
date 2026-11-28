/* Where to Buy: character counters on the item's social posts. */
( function () {
	document.querySelectorAll( '.wtb-count' ).forEach( function ( field ) {
		var out = field.parentNode.querySelector( '.wtb-count__out' );
		var max = parseInt( field.getAttribute( 'data-max' ), 10 ) || 0;
		var update = function () {
			if ( ! out || ! max ) {
				return;
			}
			var n = field.value.length;
			out.textContent = n + ' / ' + max;
			out.classList.toggle( 'wtb-count__out--over', n > max );
		};
		field.addEventListener( 'input', update );
		update();
	} );
} )();
