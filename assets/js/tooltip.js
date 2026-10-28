/**
 * CiteKit — front-end popup handler for tooltips and footnotes.
 *
 * A single shared popup element is rendered once at the end of <body>. On
 * hover / focus / tap of a marker (.ck-tooltip or .ck-footnote) we read that
 * marker's data-ck-popup attribute, drop the HTML into the shared popup, and
 * position it next to the marker. Because the popup lives at body level — not
 * inside the inline <sup>/<span> marker — it can safely hold block content such
 * as lists and paragraphs, on any theme.
 *
 * No-JS fallback: markers carry their content only in data-ck-popup, so with
 * scripting off, tooltips show just their term and footnotes fall back to the
 * bottom-of-post [footnotes] list via the marker's anchor.
 */
jQuery( function ( $ ) {

	var GAP        = 8;    // px between marker and popup, and viewport inset
	var HIDE_DELAY = 160;  // ms grace period to bridge marker -> popup
	var MARKERS    = '.ck-footnote, .ck-tooltip';

	function isTouch() {
		return window.matchMedia && window.matchMedia( '(hover:none)' ).matches;
	}

	// -- One shared popup, created on first use ------------------------------
	var popup = null;
	function getPopup() {
		if ( popup ) return popup;
		popup = document.createElement( 'div' );
		popup.className = 'ck-popup';
		popup.id = 'ck-shared-popup';
		popup.setAttribute( 'role', 'tooltip' );
		document.body.appendChild( popup );
		// Keep it open while the pointer bridges from the marker onto the popup.
		$( popup ).on( 'mouseenter', cancelHide );
		$( popup ).on( 'mouseleave', scheduleHide );
		return popup;
	}

	// -- Defence in depth -----------------------------------------------------
	// Popup HTML is sanitized with wp_kses_post() on the server. Before it is
	// inserted it is parsed inside an inert <template> (nothing loads or runs
	// there) and stripped of anything executable, so a server-side encoding
	// slip can never turn popup text into live script.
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

		// Horizontal: align the popup's left edge with the marker, then clamp
		// so it never spills past either edge of the viewport.
		var left = m.left;
		var maxLeft = window.innerWidth - pw - GAP;
		if ( left > maxLeft ) left = maxLeft;
		if ( left < GAP )     left = GAP;

		// Vertical: prefer above the marker; drop below if there isn't room.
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
		var frag = safeFragment( content );              // sanitized server-side; re-checked here
		while ( p.firstChild ) p.removeChild( p.firstChild );
		p.appendChild( frag );
		p.classList.add( 'is-open' );  // visible + measurable
		positionPopup( marker );       // same tick -> no flash at 0,0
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

	// -- Hover + keyboard focus (pointer devices) ---------------------------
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

	// -- Touch: tap to toggle -----------------------------------------------
	// Footnote: first tap opens the popup, second tap follows the anchor down
	// to the bottom-of-post entry. Tooltip: second tap just closes.
	$( document ).on( 'click', MARKERS, function ( e ) {
		if ( ! isTouch() ) return;
		var marker = this;
		if ( isOpenFor( marker ) ) {
			if ( marker.classList.contains( 'ck-footnote' ) ) return; // let anchor navigate
			hideNow();
			return;
		}
		e.preventDefault();
		showFor( marker );
	} );

	// -- Dismissal ----------------------------------------------------------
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

	// A fixed-position popup would drift away from its marker on scroll, so
	// dismiss it instead of chasing the marker around.
	function onShift() { if ( popup && popup.classList.contains( 'is-open' ) ) hideNow(); }
	window.addEventListener( 'scroll', onShift, true );
	window.addEventListener( 'resize', onShift );

} );
