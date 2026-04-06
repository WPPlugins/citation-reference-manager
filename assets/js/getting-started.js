/**
 * CiteKit – Getting Started slideshow JS
 */
(function () {
	var current = 0;
	var total   = 5;

	function goTo( n ) {
		document.getElementById( 'ck-slide-' + current ).classList.remove( 'active' );
		document.querySelectorAll( '.ck-dot-btn' )[ current ].classList.remove( 'active' );
		current = n;
		document.getElementById( 'ck-slide-' + current ).classList.add( 'active' );
		document.querySelectorAll( '.ck-dot-btn' )[ current ].classList.add( 'active' );
		document.getElementById( 'ckSlidePrev' ).disabled = current === 0;

		var nextBtn = document.getElementById( 'ckSlideNext' );
		if ( current === total - 1 ) {
			nextBtn.textContent = 'Done ✓';
			nextBtn.classList.add( 'primary' );
		} else {
			nextBtn.innerHTML = 'Next <svg width="13" height="13" viewBox="0 0 16 16" fill="none"><path d="M6 3l5 5-5 5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>';
		}
	}

	document.getElementById( 'ckSlidePrev' ).addEventListener( 'click', function () {
		if ( current > 0 ) goTo( current - 1 );
	} );
	document.getElementById( 'ckSlideNext' ).addEventListener( 'click', function () {
		if ( current < total - 1 ) goTo( current + 1 );
	} );
	document.querySelectorAll( '.ck-dot-btn' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			goTo( parseInt( this.dataset.slide, 10 ) );
		} );
	} );
})();
