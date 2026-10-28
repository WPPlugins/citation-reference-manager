
jQuery( function ( $ ) {

	var GAP        = 8;
	var HIDE_DELAY = 160;
	var MARKERS    = '.ck-footnote, .ck-tooltip';

	function isTouch() {
		return window.matchMedia && window.matchMedia( '(hover:none)' ).matches;
	}

	var popup = null;
	function getPopup() {
		if ( popup ) return popup;
		popup = document.createElement( 'div' );
		popup.className = 'ck-popup';
		popup.id = 'ck-shared-popup';
		popup.setAttribute( 'role', 'tooltip' );
		document.body.appendChild( popup );

		$( popup ).on( 'mouseenter', cancelHide );
		$( popup ).on( 'mouseleave', scheduleHide );
		return popup;
	}

	var BLOCKED = /^(script|style|iframe|frame|frameset|object|embed|link|meta|base|svg|math)$/i;
	var URL_ATTR = /^(href|src|xlink:href|action|formaction)$/i;
	function safeFragment( html ) {
		var tpl = document.createElement( 'template' );
		tpl.innerHTML = String( html );
		var walker = document.createTreeWalker( tpl.content, NodeFilter.SHOW_ELEMENT );
		var remove = [], el;
		while ( ( el = walker.nextNode() ) ) {
			if ( BLOCKED.test( el.tagName ) ) { remove.push( el ); continue; }
			for ( var i = el.attributes.length - 1; i >= 0; i-- ) {
				var name = el.attributes[ i ].name;
				var val  = el.attributes[ i ].value.replace( /[\s\u0000-\u001f]+/g, '' ).toLowerCase();
				if ( /^on/i.test( name ) ||
				     ( URL_ATTR.test( name ) && /^(javascript|vbscript|data):/.test( val ) ) ) {
					el.removeAttribute( name );
				}
			}
		}
		remove.forEach( function ( n ) { n.parentNode && n.parentNode.removeChild( n ); } );
		return tpl.content;
	}

	var activeMarker = null;
	var hideTimer    = null;

	function positionPopup( marker ) {
		var p = getPopup();
		var m = marker.getBoundingClientRect();
		var pw = p.offsetWidth, ph = p.offsetHeight;

		var left = m.left;
		var maxLeft = window.innerWidth - pw - GAP;
		if ( left > maxLeft ) left = maxLeft;
		if ( left < GAP )     left = GAP;

		var top = m.top - ph - GAP;
		if ( top < GAP ) top = m.bottom + GAP;

		p.style.left = Math.round( left ) + 'px';
		p.style.top  = Math.round( top ) + 'px';
	}

	function showFor( marker ) {
		var content = marker.getAttribute( 'data-ck-popup' );
		if ( ! content ) return;
		cancelHide();
		var p = getPopup();
		if ( activeMarker && activeMarker !== marker ) {
			activeMarker.removeAttribute( 'aria-describedby' );
		}
		activeMarker = marker;
		var frag = safeFragment( content );
		while ( p.firstChild ) p.removeChild( p.firstChild );
		p.appendChild( frag );
		p.classList.add( 'is-open' );
		positionPopup( marker );
		marker.setAttribute( 'aria-describedby', 'ck-shared-popup' );
	}

	function hideNow() {
		if ( ! popup ) return;
		popup.classList.remove( 'is-open' );
		if ( activeMarker ) {
			activeMarker.removeAttribute( 'aria-describedby' );
			activeMarker = null;
		}
	}
	function scheduleHide() {
		cancelHide();
		hideTimer = window.setTimeout( hideNow, HIDE_DELAY );
	}
	function cancelHide() {
		if ( hideTimer ) { window.clearTimeout( hideTimer ); hideTimer = null; }
	}

	function isOpenFor( marker ) {
		return activeMarker === marker && !! popup && popup.classList.contains( 'is-open' );
	}

	$( document ).on( 'mouseenter', MARKERS, function () {
		if ( isTouch() ) return;
		showFor( this );
	} );
	$( document ).on( 'mouseleave', MARKERS, function () {
		if ( isTouch() ) return;
		scheduleHide();
	} );
	$( document ).on( 'focusin', MARKERS, function () {
		showFor( this );
	} );
	$( document ).on( 'focusout', MARKERS, function () {
		scheduleHide();
	} );

	$( document ).on( 'click', MARKERS, function ( e ) {
		if ( ! isTouch() ) return;
		var marker = this;
		if ( isOpenFor( marker ) ) {
			if ( marker.classList.contains( 'ck-footnote' ) ) return;
			hideNow();
			return;
		}
		e.preventDefault();
		showFor( marker );
	} );

	$( document ).on( 'click', function ( e ) {
		if ( $( e.target ).closest( MARKERS + ', .ck-popup' ).length ) return;
		hideNow();
	} );
	$( document ).on( 'keydown', function ( e ) {
		if ( e.key === 'Escape' && activeMarker ) {
			var m = activeMarker;
			hideNow();
			if ( m && typeof m.focus === 'function' ) m.focus();
		}
	} );

	function onShift() { if ( popup && popup.classList.contains( 'is-open' ) ) hideNow(); }
	window.addEventListener( 'scroll', onShift, true );
	window.addEventListener( 'resize', onShift );

} );
