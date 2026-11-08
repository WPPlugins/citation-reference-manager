jQuery( function ( $ ) {

	var GAP        = 8;
	var HIDE_DELAY = 160;
	var MARKERS    = '.ck-footnote, .ck-tooltip';
	var FOCUSABLE  = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

	function isTouch() {
		return window.matchMedia && window.matchMedia( '(hover:none)' ).matches;
	}

	// The kind of pointer used last, so a touch screen on a laptop gets the touch behaviour
	// when tapped and the mouse behaviour when clicked.
	var lastPointer = '', lastPointerAt = 0;
	document.addEventListener( 'pointerdown', function ( e ) {
		lastPointer = e.pointerType || '';
		lastPointerAt = Date.now();
	}, true );
	function touchNow() {
		if ( lastPointer === 'touch' && Date.now() - lastPointerAt < 1500 ) return true;
		if ( lastPointer === 'mouse' || lastPointer === 'pen' ) return false;
		return isTouch();
	}

	function isFootnote( marker ) {
		return !! marker && marker.classList.contains( 'ck-footnote' );
	}
	// The element that takes focus and carries the ARIA state: a footnote's number link, or the
	// tooltip marker itself.
	function control( marker ) {
		if ( isFootnote( marker ) ) return marker.querySelector( '.ck-footnote-ref' ) || marker;
		return marker;
	}
	function footnoteNumber( marker ) {
		return ( control( marker ).textContent || '' ).trim();
	}
	function targetOf( marker ) {
		var href = control( marker ).getAttribute( 'href' ) || '';
		if ( href.charAt( 0 ) !== '#' || href.length < 2 ) return null;
		return document.getElementById( decodeURIComponent( href.slice( 1 ) ) );
	}

	// Focus moved by CiteKit itself (to a note, or back to its marker) opens no preview.
	var quietEl = null;
	function focusQuietly( el ) {
		if ( ! el || typeof el.focus !== 'function' ) return;
		quietEl = el;
		try { el.focus( { preventScroll: true } ); } catch ( err ) { el.focus(); }
		quietEl = null;
	}

	// A note inside a closed list opens with it, so a jump to it lands on something visible.
	function reveal( el ) {
		for ( var p = el; p; p = p.parentElement ) {
			if ( p.tagName === 'DETAILS' && ! p.open ) p.open = true;
		}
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
				if ( /^on/i.test( name ) || name === 'id' ||
				     ( URL_ATTR.test( name ) && /^(javascript|vbscript|data):/.test( val ) ) ) {
					el.removeAttribute( name );
				}
			}
		}
		remove.forEach( function ( n ) { n.parentNode && n.parentNode.removeChild( n ); } );
		return tpl.content;
	}
	function plainText( html ) {
		var d = document.createElement( 'div' );
		d.appendChild( safeFragment( html ) );
		return ( d.textContent || '' ).replace( /\s+/g, ' ' ).trim();
	}

	/* ---------------------------------------------------------------- Preview popup */

	var activeMarker = null;
	var hideTimer    = null;
	var interactive  = false; // the open popup contains links or other controls
	var pinned       = false; // opened by a click; stays until dismissed

	function focusables() {
		return popup ? Array.prototype.slice.call( popup.querySelectorAll( FOCUSABLE ) ) : [];
	}

	function positionPopup( marker ) {
		var p = getPopup();
		var m = control( marker ).getBoundingClientRect();
		var pw = p.offsetWidth, ph = p.offsetHeight;

		var left = m.left;
		var maxLeft = window.innerWidth - pw - GAP;
		if ( left > maxLeft ) left = maxLeft;
		if ( left < GAP )     left = GAP;

		var top = m.top - ph - GAP;
		if ( top < GAP ) top = m.bottom + GAP;
		// Taller than the room on either side: keep it on screen and let it scroll.
		var maxTop = window.innerHeight - ph - GAP;
		if ( top > maxTop ) top = Math.max( GAP, maxTop );

		p.style.left = Math.round( left ) + 'px';
		p.style.top  = Math.round( top ) + 'px';
	}

	// Removes the relationship attributes CiteKit set on a marker.
	function release( marker ) {
		if ( ! marker ) return;
		var c = control( marker );
		c.removeAttribute( 'aria-describedby' );
		if ( c.getAttribute( 'aria-controls' ) === 'ck-shared-popup' ) c.removeAttribute( 'aria-controls' );
		if ( c.hasAttribute( 'data-ck-expandable' ) ) c.setAttribute( 'aria-expanded', 'false' );
	}

	function showFor( marker ) {
		var content = marker.getAttribute( 'data-ck-popup' );
		if ( ! content ) return;
		cancelHide();
		var p = getPopup();
		if ( activeMarker && activeMarker !== marker ) release( activeMarker );
		activeMarker = marker;
		var c = control( marker );
		var frag = safeFragment( content );
		while ( p.firstChild ) p.removeChild( p.firstChild );
		p.appendChild( frag );

		// A note with links is a small non-modal dialog the marker opens and controls;
		// plain text stays a tooltip that describes the marker.
		interactive = focusables().length > 0;
		if ( interactive ) {
			p.setAttribute( 'role', 'dialog' );
			p.setAttribute( 'aria-label', isFootnote( marker ) ? 'Footnote ' + footnoteNumber( marker ) : 'More information' );
			c.setAttribute( 'data-ck-expandable', '' );
			c.setAttribute( 'aria-controls', 'ck-shared-popup' );
			c.setAttribute( 'aria-expanded', 'true' );
			c.removeAttribute( 'aria-describedby' );
		} else {
			p.setAttribute( 'role', 'tooltip' );
			p.removeAttribute( 'aria-label' );
			c.setAttribute( 'aria-describedby', 'ck-shared-popup' );
		}
		p.classList.add( 'is-open' );
		positionPopup( marker );
	}

	function hideNow() {
		cancelHide();
		pinned = false;
		if ( ! popup ) return;
		popup.classList.remove( 'is-open' );
		release( activeMarker );
		activeMarker = null;
		interactive = false;
	}
	function scheduleHide() {
		if ( pinned ) return;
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

	/* ---------------------------------------------------------------- Inline footnote (touch) */

	// On touch screens a footnote opens in the text, under the paragraph it belongs to,
	// instead of floating over it. One is open at a time.
	var BLOCKS = 'p, li, dd, dt, blockquote, td, th, figcaption, h1, h2, h3, h4, h5, h6, summary';
	var INSIDE = /^(LI|DD|DT|TD|TH)$/;
	var panel = null, panelMarker = null;

	function blockFor( marker ) {
		var b = marker.closest( BLOCKS );
		if ( b ) return b;
		var el = marker.parentElement;
		while ( el && el !== document.body && window.getComputedStyle( el ).display.indexOf( 'inline' ) === 0 ) el = el.parentElement;
		return el && el !== document.body ? el : marker.parentElement;
	}

	function openInline( marker ) {
		closeInline( false );
		hideNow();
		var content = marker.getAttribute( 'data-ck-popup' );
		if ( ! content ) return;
		var n = footnoteNumber( marker );
		var c = control( marker );

		panel = document.createElement( 'div' );
		panel.className = 'ck-fn-inline';
		panel.id = 'ck-fn-inline';
		panel.setAttribute( 'role', 'note' );
		panel.setAttribute( 'aria-label', 'Footnote ' + n );

		var num = document.createElement( 'span' );
		num.className = 'ck-fn-inline__num';
		num.setAttribute( 'aria-hidden', 'true' );
		num.textContent = n;
		var body = document.createElement( 'div' );
		body.className = 'ck-fn-inline__body';
		body.appendChild( safeFragment( content ) );
		var close = document.createElement( 'button' );
		close.type = 'button';
		close.className = 'ck-fn-inline__close';
		close.setAttribute( 'aria-label', 'Close footnote ' + n );
		close.innerHTML = '<svg viewBox="0 0 20 20" width="14" height="14" aria-hidden="true" focusable="false"><path d="M5 5l10 10M15 5L5 15" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" fill="none"/></svg>';
		panel.appendChild( num );
		panel.appendChild( body );
		panel.appendChild( close );

		var block = blockFor( marker );
		if ( block && INSIDE.test( block.tagName ) ) block.appendChild( panel );
		else if ( block && block.tagName === 'SUMMARY' ) block.insertAdjacentElement( 'afterend', panel );
		else if ( block ) block.insertAdjacentElement( 'afterend', panel );
		else marker.insertAdjacentElement( 'afterend', panel );

		panelMarker = marker;
		marker.classList.add( 'is-expanded' );
		c.setAttribute( 'aria-expanded', 'true' );
		c.setAttribute( 'aria-controls', 'ck-fn-inline' );
	}

	function closeInline( focusBack ) {
		if ( ! panel ) return;
		var m = panelMarker;
		if ( panel.parentNode ) panel.parentNode.removeChild( panel );
		panel = null;
		panelMarker = null;
		if ( m ) {
			var c = control( m );
			m.classList.remove( 'is-expanded' );
			c.setAttribute( 'aria-expanded', 'false' );
			if ( c.getAttribute( 'aria-controls' ) === 'ck-fn-inline' ) c.removeAttribute( 'aria-controls' );
			if ( focusBack ) focusQuietly( c );
		}
	}

	$( document ).on( 'click', '.ck-fn-inline__close', function ( e ) {
		e.preventDefault();
		closeInline( true );
	} );

	/* ---------------------------------------------------------------- Events */

	$( document ).on( 'mouseenter', MARKERS, function () {
		if ( isTouch() || touchNow() ) return;
		showFor( this );
	} );
	$( document ).on( 'mouseleave', MARKERS, function () {
		if ( isTouch() || touchNow() ) return;
		scheduleHide();
	} );
	$( document ).on( 'focusin', MARKERS, function () {
		if ( quietEl && this.contains( quietEl ) ) return;
		// A tap focuses the marker before its click arrives; let the click decide.
		if ( touchNow() ) return;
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
		if ( inPopup( e.target ) || activeMarker.contains( e.target ) ) { cancelHide(); return; }
		if ( ! $( e.target ).closest( MARKERS ).length ) hideNow();
	} );

	// The next element in the page's tab order after the marker (the popup itself excluded).
	function nextAfter( marker ) {
		var all = Array.prototype.slice.call( document.querySelectorAll( FOCUSABLE ) ).filter( function ( el ) {
			return ! inPopup( el ) && ( el.offsetWidth || el.offsetHeight || el.getClientRects().length );
		} );
		var i = all.indexOf( control( marker ) );
		if ( i < 0 ) return null;
		for ( var j = i + 1; j < all.length; j++ ) {
			if ( ! marker.contains( all[ j ] ) ) return all[ j ];
		}
		return null;
	}

	// Keyboard: Escape closes a preview or an open footnote and returns to its marker. Tab from
	// a marker with an interactive note moves into the note; Tab past its last control closes it
	// and continues to whatever follows the marker; Shift+Tab before its first control returns
	// to the marker.
	$( document ).on( 'keydown', function ( e ) {
		if ( e.key === 'Escape' || e.key === 'Esc' ) {
			if ( activeMarker && popup && popup.classList.contains( 'is-open' ) ) {
				var m = activeMarker;
				var back = inPopup( document.activeElement ) || m.contains( document.activeElement );
				hideNow();
				if ( back ) focusQuietly( control( m ) );
				return;
			}
			if ( panel && ( panel.contains( document.activeElement ) || ( panelMarker && panelMarker.contains( document.activeElement ) ) ) ) {
				closeInline( true );
			}
			return;
		}
		if ( e.key !== 'Tab' || ! interactive || ! activeMarker ) return;
		var items = focusables();
		if ( ! items.length ) return;
		var c = control( activeMarker );
		if ( e.target === c && ! e.shiftKey ) {
			e.preventDefault();
			cancelHide();
			items[ 0 ].focus();
		} else if ( inPopup( e.target ) ) {
			var last = items[ items.length - 1 ], first = items[ 0 ];
			if ( e.shiftKey && e.target === first ) {
				e.preventDefault();
				focusQuietly( c );
			} else if ( ! e.shiftKey && e.target === last ) {
				e.preventDefault();
				var marker = activeMarker, next = nextAfter( marker );
				hideNow();
				( next || c ).focus();
			}
		}
	} );

	// A footnote's number: on touch, opens or closes the note under its paragraph. Otherwise it
	// goes to the note in the list (opening the list if it is collapsed), or, on a page with no
	// list, keeps the preview open.
	$( document ).on( 'click', '.ck-footnote', function ( e ) {
		var marker = this;
		if ( touchNow() ) {
			e.preventDefault();
			if ( panelMarker === marker ) closeInline( false );
			else openInline( marker );
			return;
		}
		var target = targetOf( marker );
		if ( ! target ) {
			e.preventDefault();
			showFor( marker );
			pinned = true;
			return;
		}
		hideNow();
		reveal( target );
		window.setTimeout( function () { focusQuietly( target ); }, 0 );
	} );

	// Back from a note in the list to where it was written.
	// The browser would focus the marker itself and open its preview; move there quietly instead.
	$( document ).on( 'click', '.ck-footnote-back', function ( e ) {
		var href = this.getAttribute( 'href' ) || '';
		var el = href.charAt( 0 ) === '#' ? document.getElementById( decodeURIComponent( href.slice( 1 ) ) ) : null;
		if ( ! el ) return;
		e.preventDefault();
		if ( window.history && history.pushState ) history.pushState( null, '', href );
		var reduce = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
		el.scrollIntoView( { block: 'center', behavior: reduce ? 'auto' : 'smooth' } );
		focusQuietly( el );
	} );

	// A tooltip marker isn't a link: Enter or Space opens and closes its preview.
	$( document ).on( 'keydown', '.ck-tooltip', function ( e ) {
		if ( e.target !== this || ( e.key !== 'Enter' && e.key !== ' ' && e.key !== 'Spacebar' ) ) return;
		e.preventDefault();
		if ( isOpenFor( this ) ) hideNow();
		else showFor( this );
	} );

	// Tooltips on touch: a tap opens and closes the preview.
	$( document ).on( 'click', '.ck-tooltip', function ( e ) {
		if ( ! touchNow() ) return;
		var marker = this;
		if ( isOpenFor( marker ) ) { hideNow(); return; }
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
		if ( panel && panelMarker && ! panelMarker.isConnected ) closeInline( false );
		if ( ! popup || ! popup.classList.contains( 'is-open' ) || ! activeMarker ) return;
		if ( e && e.type === 'scroll' && inPopup( e.target ) ) return;
		if ( queued ) return;
		queued = true;
		window.requestAnimationFrame( function () {
			queued = false;
			if ( ! activeMarker ) return;
			if ( ! activeMarker.isConnected ) { hideNow(); return; }
			var r = control( activeMarker ).getBoundingClientRect();
			if ( r.bottom < 0 || r.top > window.innerHeight || r.right < 0 || r.left > window.innerWidth ) { hideNow(); return; }
			positionPopup( activeMarker );
		} );
	}
	window.addEventListener( 'scroll', onShift, true );
	window.addEventListener( 'resize', onShift );

	/* ---------------------------------------------------------------- Print */

	// Printed pages can't hover or tap, so for printing: lists open, tooltip text follows its
	// term, and footnotes on a page without a list get one. Everything is put back afterwards.
	var printed = null;
	function beforePrint() {
		if ( printed ) return;
		printed = { opened: [], added: [] };
		hideNow();
		closeInline( false );

		document.querySelectorAll( 'details.ck-bibliography__details:not([open])' ).forEach( function ( d ) {
			d.open = true;
			printed.opened.push( d );
		} );

		document.querySelectorAll( '.ck-tooltip[data-ck-popup]' ).forEach( function ( t ) {
			var text = plainText( t.getAttribute( 'data-ck-popup' ) );
			if ( ! text ) return;
			var s = document.createElement( 'span' );
			s.className = 'ck-print-note';
			s.textContent = ' (' + text + ')';
			t.insertAdjacentElement( 'afterend', s );
			printed.added.push( s );
		} );

		var lists = new Map();
		document.querySelectorAll( '.ck-footnote[data-ck-popup]' ).forEach( function ( m ) {
			if ( m.classList.contains( 'ck-footnote--repeat' ) || targetOf( m ) ) return;
			var box = m.closest( '.entry-content, .wp-block-post-content, article, main' ) || document.body;
			if ( ! lists.has( box ) ) lists.set( box, [] );
			lists.get( box ).push( m );
		} );
		lists.forEach( function ( markers, box ) {
			var ol = document.createElement( 'ol' );
			ol.className = 'ck-footnotes ck-print-notes';
			markers.forEach( function ( m ) {
				var li = document.createElement( 'li' );
				var n = parseInt( footnoteNumber( m ), 10 );
				if ( n ) li.value = n;
				li.appendChild( safeFragment( m.getAttribute( 'data-ck-popup' ) ) );
				ol.appendChild( li );
			} );
			box.appendChild( ol );
			printed.added.push( ol );
		} );
	}
	function afterPrint() {
		if ( ! printed ) return;
		printed.added.forEach( function ( n ) { n.parentNode && n.parentNode.removeChild( n ); } );
		printed.opened.forEach( function ( d ) { d.open = false; } );
		printed = null;
	}
	window.addEventListener( 'beforeprint', beforePrint );
	window.addEventListener( 'afterprint', afterPrint );
	if ( window.matchMedia ) {
		var mq = window.matchMedia( 'print' );
		var onPrint = function ( q ) { if ( q.matches ) beforePrint(); else afterPrint(); };
		if ( mq.addEventListener ) mq.addEventListener( 'change', onPrint );
		else if ( mq.addListener ) mq.addListener( onPrint );
	}

} );
