
( function () {
	'use strict';

	var tip = null, owner = null, hideTimer = null;

	function ensureTip() {
		if ( tip ) { return tip; }
		tip = document.createElement( 'div' );
		tip.className = 'ck-glossary__tip';
		tip.id = 'ck-glossary-tip';
		tip.setAttribute( 'role', 'tooltip' );
		tip.hidden = true;
		document.body.appendChild( tip );
		tip.addEventListener( 'mouseenter', function () { clearTimeout( hideTimer ); } );
		tip.addEventListener( 'mouseleave', hide );
		return tip;
	}

	function show( a ) {
		var def = a.getAttribute( 'data-ck-def' );
		if ( ! def ) { return; }
		clearTimeout( hideTimer );
		var t = ensureTip();
		// Moving straight to another term: the previous one no longer points at the tip.
		if ( owner && owner !== a ) { owner.removeAttribute( 'aria-describedby' ); }
		t.textContent = def;
		t.hidden = false;
		owner = a;
		a.setAttribute( 'aria-describedby', 'ck-glossary-tip' );
		place();
	}

	// Places the tip above the term (below it when there's no room), inside the viewport.
	function place() {
		if ( ! tip || tip.hidden || ! owner ) { return; }
		var a = owner, t = tip;
		if ( ! a.isConnected ) { hideNow(); return; }
		var r = a.getBoundingClientRect();
		var w = t.offsetWidth;
		var left = Math.min(
			Math.max( 8, r.left + window.scrollX + r.width / 2 - w / 2 ),
			window.scrollX + document.documentElement.clientWidth - w - 8
		);
		var above = r.top - t.offsetHeight - 8 >= 0;
		t.style.left = left + 'px';
		t.style.top = ( above ? r.top + window.scrollY - t.offsetHeight - 8 : r.bottom + window.scrollY + 8 ) + 'px';
	}

	function hideNow() {
		clearTimeout( hideTimer );
		if ( tip ) { tip.hidden = true; }
		if ( owner ) { owner.removeAttribute( 'aria-describedby' ); owner = null; }
	}

	function hide() {
		clearTimeout( hideTimer );
		hideTimer = setTimeout( hideNow, 120 );
	}

	function termFrom( e ) {
		return e.target && e.target.closest ? e.target.closest( 'a.ck-term[data-ck-def]' ) : null;
	}

	document.addEventListener( 'mouseover', function ( e ) { var a = termFrom( e ); if ( a ) { show( a ); } } );
	document.addEventListener( 'mouseout', function ( e ) { if ( termFrom( e ) ) { hide(); } } );
	document.addEventListener( 'focusin', function ( e ) { var a = termFrom( e ); if ( a ) { show( a ); } } );
	document.addEventListener( 'focusout', function ( e ) { if ( termFrom( e ) ) { hide(); } } );
	// Escape closes the tip and clears the term's description; the link keeps focus.
	document.addEventListener( 'keydown', function ( e ) { if ( 'Escape' === e.key && tip && ! tip.hidden ) { hideNow(); } } );
	// The tip sits in page coordinates: re-place it when the layout changes size.
	window.addEventListener( 'resize', function () { place(); } );

	function normalize( s ) {
		s = ( s || '' ).toLowerCase().replace( /\s+/g, ' ' ).trim();
		return s.normalize ? s.normalize( 'NFD' ).replace( /[̀-ͯ]/g, '' ) : s;
	}

	function firstLetter( el ) {
		var name = el.querySelector( '.ck-glossary__name' );
		var s = normalize( name ? name.textContent : '' ).toUpperCase();
		return /[A-Z]/.test( s.charAt( 0 ) ) ? s.charAt( 0 ) : '#';
	}

	function init( root ) {
		var box = root.querySelector( '[data-ck-search]' );
		var az = root.querySelector( '.ck-glossary__az' );
		var terms = Array.prototype.slice.call( root.querySelectorAll( '.ck-glossary__term' ) );
		var groups = Array.prototype.slice.call( root.querySelectorAll( '.ck-glossary__group' ) );
		if ( ! terms.length || ( ! box && ! az ) ) { return; }

		var input = box ? box.querySelector( '[data-ck-search-input]' ) : null;
		var concept = box ? box.querySelector( '[data-ck-search-concept]' ) : null;
		var count = box ? box.querySelector( '[data-ck-search-count]' ) : null;
		var letter = '';
		var timer = null;

		function apply() {
			var q = input ? normalize( input.value ) : '';
			var c = concept ? concept.value : '';
			var shown = 0;

			terms.forEach( function ( el ) {
				var hit = ( ! q || normalize( el.getAttribute( 'data-ck-match' ) ).indexOf( q ) !== -1 ) &&
					( ! c || el.getAttribute( 'data-ck-concept' ) === c ) &&
					( ! letter || firstLetter( el ) === letter );
				el.hidden = ! hit;
				if ( hit ) { shown++; }
			} );

			groups.forEach( function ( g ) {
				g.hidden = ! g.querySelector( '.ck-glossary__term:not([hidden])' );
			} );

			if ( count ) {
				count.textContent = ( q || c || letter ) ? ( shown === 1 ? '1 term' : shown + ' terms' ) : '';
			}
		}

		if ( input ) {
			input.addEventListener( 'input', function () {
				clearTimeout( timer );
				timer = setTimeout( apply, 120 );
			} );
			input.addEventListener( 'search', apply );
		}
		if ( concept ) { concept.addEventListener( 'change', apply ); }

		if ( az ) {
			az.addEventListener( 'click', function ( e ) {
				var a = e.target.closest ? e.target.closest( '[data-ck-letter]' ) : null;
				if ( ! a ) { return; }
				e.preventDefault();
				var picked = a.getAttribute( 'data-ck-letter' );
				letter = ( letter === picked ) ? '' : picked;
				Array.prototype.forEach.call( az.querySelectorAll( '[data-ck-letter]' ), function ( x ) {
					if ( x.getAttribute( 'data-ck-letter' ) === letter ) {
						x.setAttribute( 'aria-current', 'true' );
					} else {
						x.removeAttribute( 'aria-current' );
					}
				} );
				apply();
			} );
		}
	}

	function boot() {
		Array.prototype.forEach.call( document.querySelectorAll( '.ck-glossary' ), init );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
} )();
