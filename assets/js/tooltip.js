
jQuery( function ( $ ) {

	var GAP        = 8;
	var HIDE_DELAY = 160;
	var MARKERS    = '.ck-footnote, .ck-tooltip';
	var FOCUSABLE  = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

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
	var interactive  = false; // the open popup contains links or other controls

	function focusables() {
		return popup ? Array.prototype.slice.call( popup.querySelectorAll( FOCUSABLE ) ) : [];
	}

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

	// Removes the relationship attributes CiteKit set on a marker.
	function release( marker ) {
		if ( ! marker ) return;
		marker.removeAttribute( 'aria-describedby' );
		marker.removeAttribute( 'aria-controls' );
		if ( marker.hasAttribute( 'data-ck-expandable' ) ) marker.setAttribute( 'aria-expanded', 'false' );
	}

	function showFor( marker ) {
		var content = marker.getAttribute( 'data-ck-popup' );
		if ( ! content ) return;
		cancelHide();
		var p = getPopup();
		if ( activeMarker && activeMarker !== marker ) release( activeMarker );
		activeMarker = marker;
		var frag = safeFragment( content );
		while ( p.firstChild ) p.removeChild( p.firstChild );
		p.appendChild( frag );

		// A note with links is a small non-modal dialog the marker opens and controls;
		// plain text stays a tooltip that describes the marker.
		interactive = focusables().length > 0;
		if ( interactive ) {
			p.setAttribute( 'role', 'dialog' );
			p.setAttribute( 'aria-label', marker.classList.contains( 'ck-footnote' ) ? 'Note' : 'More information' );
			marker.setAttribute( 'data-ck-expandable', '' );
			marker.setAttribute( 'aria-controls', 'ck-shared-popup' );
			marker.setAttribute( 'aria-expanded', 'true' );
			marker.removeAttribute( 'aria-describedby' );
		} else {
			p.setAttribute( 'role', 'tooltip' );
			p.removeAttribute( 'aria-label' );
			marker.setAttribute( 'aria-describedby', 'ck-shared-popup' );
		}
		p.classList.add( 'is-open' );
		positionPopup( marker );
	}

	function hideNow() {
		if ( ! popup ) return;
		popup.classList.remove( 'is-open' );
		release( activeMarker );
		activeMarker = null;
		interactive = false;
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
	function inPopup( node ) {
		return !! ( popup && node && popup.contains( node ) );
	}

	$( document ).on( 'mouseenter', MARKERS, function () {
		if ( isTouch() ) return;
		showFor( this );
	} );
	$( document ).on( 'mouseleave', MARKERS, function () {
		if ( isTouch() ) return;
		scheduleHide();
	} );
	// A tap focuses the marker before its click arrives; let the click decide, or the
	// popup would open on focus and close again on the same tap.
	var tapped = null, tappedAt = 0;
	$( document ).on( 'pointerdown', MARKERS, function ( e ) {
		if ( e.pointerType === 'touch' || isTouch() ) { tapped = this; tappedAt = Date.now(); }
	} );
	$( document ).on( 'focusin', MARKERS, function () {
		if ( tapped === this && Date.now() - tappedAt < 800 ) return;
		showFor( this );
	} );
	$( document ).on( 'focusout', MARKERS, function ( e ) {
		// Moving into the popup (to reach its links) keeps it open.
		if ( inPopup( e.relatedTarget ) ) return;
		scheduleHide();
	} );

	// Focus leaving the popup for somewhere other than its marker closes it.
	$( document ).on( 'focusin', function ( e ) {
		if ( ! activeMarker || ! popup || ! popup.classList.contains( 'is-open' ) ) return;
		if ( inPopup( e.target ) || e.target === activeMarker ) { cancelHide(); return; }
		if ( ! $( e.target ).closest( MARKERS ).length ) hideNow();
	} );

	// The next element in the page's tab order after the marker (the popup itself excluded).
	function nextAfter( marker ) {
		var all = Array.prototype.slice.call( document.querySelectorAll( FOCUSABLE ) ).filter( function ( el ) {
			return ! inPopup( el ) && ( el.offsetWidth || el.offsetHeight || el.getClientRects().length );
		} );
		var i = all.indexOf( marker );
		if ( i < 0 ) return null;
		// Skip the marker's own contents (a footnote marker wraps a link to its note).
		for ( var j = i + 1; j < all.length; j++ ) {
			if ( ! marker.contains( all[ j ] ) ) return all[ j ];
		}
		return null;
	}

	// Keyboard: Tab from a marker with an interactive note moves into the note. Tab past its
	// last control closes it and continues to whatever follows the marker in the page;
	// Shift+Tab before its first control returns to the marker.
	$( document ).on( 'keydown', function ( e ) {
		if ( e.key === 'Escape' && activeMarker ) {
			var m = activeMarker;
			hideNow();
			if ( m && typeof m.focus === 'function' ) m.focus();
			return;
		}
		if ( e.key !== 'Tab' || ! interactive || ! activeMarker ) return;
		var items = focusables();
		if ( ! items.length ) return;
		if ( e.target === activeMarker && ! e.shiftKey ) {
			e.preventDefault();
			cancelHide();
			items[ 0 ].focus();
		} else if ( inPopup( e.target ) ) {
			var last = items[ items.length - 1 ], first = items[ 0 ];
			if ( e.shiftKey && e.target === first ) {
				e.preventDefault();
				activeMarker.focus();
			} else if ( ! e.shiftKey && e.target === last ) {
				e.preventDefault();
				var marker = activeMarker, next = nextAfter( marker );
				hideNow();
				( next || marker ).focus();
			}
		}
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

	// The popup is fixed to the viewport: keep it beside its marker while the page scrolls or
	// resizes, and close it once the marker has left the screen. Scrolling inside the popup is ignored.
	var queued = false;
	function onShift( e ) {
		if ( ! popup || ! popup.classList.contains( 'is-open' ) || ! activeMarker ) return;
		if ( e && e.type === 'scroll' && inPopup( e.target ) ) return;
		if ( queued ) return;
		queued = true;
		window.requestAnimationFrame( function () {
			queued = false;
			if ( ! activeMarker ) return;
			var r = activeMarker.getBoundingClientRect();
			if ( r.bottom < 0 || r.top > window.innerHeight || r.right < 0 || r.left > window.innerWidth ) { hideNow(); return; }
			positionPopup( activeMarker );
		} );
	}
	window.addEventListener( 'scroll', onShift, true );
	window.addEventListener( 'resize', onShift );

} );
