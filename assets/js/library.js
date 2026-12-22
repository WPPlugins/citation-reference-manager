function ckLibraryError( message ) { if ( window.CiteKitAIHelp ) window.CiteKitAIHelp.notice( message, "library" ); else window.alert( message ); }

(function ( $ ) {

	$( '#ckInstrHeader' ).on( 'click', function () {
		var $body  = $( '#ckInstrBody' );
		var $caret = $( '#ckChevron' );
		var isOpen = $body.is( ':visible' );

		if ( isOpen ) {
			$body.slideUp( 220 );
			$caret.removeClass( 'ck-open' );
			$( this ).attr( 'aria-expanded', 'false' );
		} else {
			$body.slideDown( 220 );
			$caret.addClass( 'ck-open' );
			$( this ).attr( 'aria-expanded', 'true' );
		}
	} );

	function applyFilters() {
		var q       = $( '#ckSearch' ).val().toLowerCase();
		var status  = $( '#ckFilterStatus' ).val().toLowerCase();
		var tag     = $( '#ckFilterTag' ).val() || '';
		var visible = 0;

		$( '#ckBody .ck-li' ).each( function () {
			var $row   = $( this );
			var text   = $row.text().toLowerCase();
			var rowSt  = ( $row.data( 'status' ) || '' ).toLowerCase();
			var matchQ = ! q || text.includes( q );
			var matchS = ! status || rowSt === status;
			var matchT = ! tag || ( ',' + ( $row.attr( 'data-tags' ) || '' ) + ',' ).indexOf( ',' + tag + ',' ) !== -1;

			if ( matchQ && matchS && matchT ) { $row.removeClass( 'ck-row-hidden' ); visible++; }
			else                    { $row.addClass( 'ck-row-hidden' ); }
		} );

		var total = $( '#ckBody .ck-li' ).length;
		var $cnt  = $( '#ckFooterCount' );
		if ( ! q && ! status && ! tag ) {
			$cnt.text( 'Showing ' + total + ' reference' + ( total === 1 ? '' : 's' ) );
		} else {
			$cnt.text( visible + ' match' + ( visible !== 1 ? 'es' : '' ) + ' found' );
		}
	}

	$( '#ckSearch' ).on( 'input', applyFilters );
	$( '#ckFilterStatus' ).on( 'change', applyFilters );
	$( '#ckFilterTag' ).on( 'change', applyFilters );
	if ( $( '#ckFilterTag' ).val() ) { applyFilters(); }

	var sortDir = {};
	$( document ).on( 'click', '.ck-l2-sort', function () {
		var key = $( this ).data( 'sort' ) || 'title';
		sortDir[ key ] = ! sortDir[ key ];
		var box  = document.getElementById( 'ckBody' );
		var rows = Array.from( box.querySelectorAll( '.ck-li' ) );
		rows.sort( function ( a, b ) {
			var aT = ( a.getAttribute( 'data-' + key ) || '' ).toLowerCase();
			var bT = ( b.getAttribute( 'data-' + key ) || '' ).toLowerCase();
			var aV = isNaN( aT ) || aT === '' ? aT : +aT;
			var bV = isNaN( bT ) || bT === '' ? bT : +bT;
			if ( aV < bV ) return sortDir[ key ] ? -1 :  1;
			if ( aV > bV ) return sortDir[ key ] ?  1 : -1;
			return 0;
		} );
		rows.forEach( function ( r ) { box.appendChild( r ); } );
	} );

	function openOverlay( id )  { $( '#' + id ).addClass( 'ck-overlay-open' ); }
	function closeOverlay( id ) {
		$( '#' + id ).removeClass( 'ck-overlay-open' );
		if ( id === 'ckAddOverlay' ) resetAddForm();
	}

	$( document ).on( 'click', '[data-close]', function () { closeOverlay( $( this ).data( 'close' ) ); } );
	$( document ).on( 'click', '.ck-overlay', function ( e ) {
		if ( $( e.target ).hasClass( 'ck-overlay' ) ) closeOverlay( $( e.target ).attr( 'id' ) );
	} );
	$( document ).on( 'keydown', function ( e ) {
		if ( e.key === 'Escape' ) {
			$( '.ck-overlay-open' ).each( function () { closeOverlay( $( this ).attr( 'id' ) ); } );
		}
	} );

	// Shows a link-check result on its row.
	function showLinkStatus( uuid, status ) {
		var $row  = $( '#ckBody .ck-li' ).filter( function () { return $( this ).attr( 'data-uuid' ) === String( uuid ); } );
		var $cell = $row.find( '.ck-status-cell' );
		if ( ! $row.length ) return;
		if ( status === 'live' ) {
			var pc = parseInt( $row.attr( 'data-posts' ) || '0', 10 );
			$cell.html( '<span class="ck-sc"><i class="ck-dot ck-dot--ok"></i>' + ( pc ? pc + ( pc === 1 ? ' post' : ' posts' ) : 'Link live' ) + '</span>' );
			$row.attr( 'data-status', 'live' ).data( 'status', 'live' ).attr( 'data-link', 'live' );
		} else if ( status === 'blocked' ) {
			$cell.html( '<span class="ck-sc" title="The server refused an automated request. The link may still work in a browser."><i class="ck-dot ck-dot--warn"></i>Can\'t verify</span>' );
			$row.attr( 'data-status', 'blocked' ).data( 'status', 'blocked' ).attr( 'data-link', 'blocked' );
		} else {
			$cell.html( '<span class="ck-sc"><i class="ck-dot ck-dot--warn"></i>Link dead</span>' );
			$row.attr( 'data-status', 'broken' ).data( 'status', 'broken' ).attr( 'data-link', 'broken' );
		}
	}

	// "Check links": the server works through the library a few links per request and remembers
	// where it got to, so an interrupted check carries on from there next time.
	var CHECK_ICON = '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M6.6 9.4a2.6 2.6 0 0 0 3.9.3l2-2a2.6 2.6 0 0 0-3.7-3.7l-1.1 1.1"/><path d="M9.4 6.6a2.6 2.6 0 0 0-3.9-.3l-2 2a2.6 2.6 0 0 0 3.7 3.7l1.1-1.1"/></svg> ';
	$( '#ck-check-links' ).on( 'click', function () {
		var $btn = $( this );
		if ( $btn.data( 'running' ) ) return;
		$btn.data( 'running', true ).prop( 'disabled', true );
		var lastDate = '', busyWaits = 0;

		function label( text, spin ) {
			$btn.html( ( spin ? '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" class="ck-spin"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2" stroke-dasharray="56" stroke-dashoffset="14"/></svg> ' : CHECK_ICON ) + text );
		}
		function finish( text, failed ) {
			$btn.data( 'running', false ).prop( 'disabled', false );
			label( text, false );
			if ( lastDate ) {
				var d = new Date( lastDate.replace( ' ', 'T' ) );
				$( '#ck-last-checked' ).text( 'Checked ' + d.toLocaleDateString( 'en-US', { month: 'short', day: 'numeric', year: 'numeric' } ) ).show();
			}
			applyFilters();
			if ( window.ckUpdateCards ) window.ckUpdateCards();
			if ( failed ) ckLibraryError( failed + ( failed === 1 ? ' link was' : ' links were' ) + ' checked, but the result could not be saved. Run Check links again to retry.' );
		}
		label( 'Checking…', true );

		( function step() {
			$.post( citekitAjax.ajax_url, { action: 'citekit_check_links_run', nonce: citekitAjax.nonce } )
			.done( function ( resp ) {
				if ( ! resp || ! resp.success ) { finish( 'Resume checking', 0 ); return; }
				var d = resp.data || {};
				if ( d.busy ) {
					// Another tab is checking a batch: wait, then carry on together.
					if ( ++busyWaits > 60 ) { finish( 'Check links', 0 ); return; }
					window.setTimeout( step, 2000 );
					return;
				}
				busyWaits = 0;
				( d.results || [] ).forEach( function ( r ) {
					if ( r.saved ) showLinkStatus( r.uuid, r.status );
					lastDate = r.checked_at || lastDate;
				} );
				var checked = Math.max( 0, ( d.total || 0 ) - ( d.remaining || 0 ) );
				if ( d.done ) { finish( 'Check links', d.failed || 0 ); return; }
				label( 'Checking ' + checked + '\u202f/\u202f' + d.total + '\u2026', true );
				step();
			} )
			.fail( function () { finish( 'Resume checking', 0 ); } );
		} )();
	} );

	$( '#ck-recalculate' ).on( 'click', function () {
		var $btn = $( this );
		$btn.prop( 'disabled', true ).html(
			'<svg width="13" height="13" viewBox="0 0 24 24" fill="none" class="ck-spin"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2" stroke-dasharray="56" stroke-dashoffset="14"/></svg> Recalculating…'
		);

		$.post( citekitAjax.ajax_url, { action: 'citekit_recalculate_counts', nonce: citekitAjax.nonce } )
		.done( function ( resp ) {
			if ( ! resp.success ) { ckLibraryError( 'Recalculation failed.' ); return; }

			var counts = resp.data.counts;

			$( '#ck-metric-total'  ).text( resp.data.total );
			$( '#ck-metric-posts'  ).text( resp.data.posts_with_cites );
			$( '#ck-metric-unused' ).text( resp.data.unused );

			$( '#ckBody .ck-li' ).each( function () {
				var $row = $( this );
				var uuid = $row.data( 'uuid' );
				if ( uuid in counts ) {
					var n = counts[ uuid ];
					if ( n > 0 ) {
						$row.find( '.ck-used-in-btn' ).text( n + ' ' + ( n === 1 ? 'post' : 'posts' ) );
					} else {
						$row.attr( 'data-unused', '1' ).attr( 'data-posts', '0' );
						$row.find( '.ck-status-cell' ).html( '<span class="ck-sc"><i class="ck-dot ck-dot--idle"></i>Unused</span>' );
					}
				} else {

					$row.fadeOut( 200, function () { $( this ).remove(); } );
				}
			} );

			var remaining = $( '#ckBody .ck-li' ).length;
			$( '#ckFooterCount' ).text( 'Showing ' + remaining + ' reference' + ( remaining === 1 ? '' : 's' ) );
		} )
		.fail( function () { ckLibraryError( 'Request failed.' ); } )
		.always( function () {
			$btn.prop( 'disabled', false ).html(
				'<svg width="12" height="12" viewBox="0 0 16 16" fill="none"><path d="M13 3a6 6 0 0 0-10.4 3M3 13a6 6 0 0 0 10.4-3" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/><path d="M13 1v2H11M3 15v-2h2" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg> Recalculate counts'
			);
		} );
	} );

	var $activeTip = null;
	$( document )
		.on( 'mouseenter', '.ck-tooltip-wrapper', function ( e ) {
			$activeTip = $( this ).find( '.ck-tooltip' );
			if ( $activeTip.length ) $activeTip.css( { display: 'block', top: e.clientY + 12, left: e.clientX + 12 } );
		} )
		.on( 'mousemove', '.ck-tooltip-wrapper', function ( e ) {
			if ( $activeTip && $activeTip.length ) $activeTip.css( { top: e.clientY + 12, left: e.clientX + 12 } );
		} )
		.on( 'mouseleave', '.ck-tooltip-wrapper', function () {
			if ( $activeTip && $activeTip.length ) { $activeTip.hide(); $activeTip = null; }
		} );

	function esc( s ) { return $( '<div>' ).text( String( s || '' ) ).html(); }

})( jQuery );

/* ---- split view: segment filters + detail pane ---- */
( function ( $ ) {

	function esc( v ) {
		return $( '<div/>' ).text( v == null ? '' : String( v ) ).html();
	}


	function applyCardFilter( $btn ) {
		var f = $btn.data( 'filter' ) || '';
		$( '.ck-sg' ).removeClass( 'is-on' ).attr( 'aria-pressed', 'false' );
		$( '.ck-card' ).removeClass( 'is-on' );
		$btn.addClass( 'is-on' ).attr( 'aria-pressed', 'true' ).closest( '.ck-card' ).addClass( 'is-on' );

		var shown = 0;
		$( '#ckBody .ck-li' ).each( function () {
			var $r = $( this ), keep;
			var st = ( $r.attr( 'data-status' ) || '' ).toLowerCase();
			var lk = ( $r.attr( 'data-link' ) || '' ).toLowerCase();
			if ( f === '' )            { keep = true; }
			else if ( f === 'cited' )  { keep = $r.attr( 'data-unused' ) === '0'; }
			else if ( f === 'unused' ) { keep = $r.attr( 'data-unused' ) === '1'; }
			else if ( f === 'broken' ) { keep = lk === 'broken' || lk === 'blocked'; }
			else if ( f === 'empty' )  { keep = $r.attr( 'data-empty' ) === '1'; }
			else                       { keep = st === f; }
			$r.toggleClass( 'ck-row-hidden', ! keep );
			if ( keep ) { shown++; }
		} );
		$( '#ckListTitle' ).text( $btn.data( 'title' ) || '' );
		$( '#ckListCount' ).text( shown );
		$( '#ckShowAll' ).prop( 'hidden', f === '' );
		$( '#ckFooterCount' ).text( 'Showing ' + shown + ' reference' + ( shown === 1 ? '' : 's' ) );
	}

	$( document ).on( 'click', '.ck-sg', function () { applyCardFilter( $( this ) ); } );

	$( document ).on( 'click', '#ck-cleanup', function () {
		var $btn = $( this ), n = parseInt( $btn.attr( 'data-count' ) || '0', 10 );
		if ( ! n ) return;
		if ( ! confirm( 'Delete ' + n + ( n === 1 ? ' reference' : ' references' ) + ' that ' + ( n === 1 ? 'has' : 'have' ) + ' no details and ' + ( n === 1 ? 'isn\'t' : 'aren\'t' ) + ' cited in any post, including drafts and scheduled posts?\n\nThis cannot be undone.' ) ) return;
		$btn.prop( 'disabled', true );
		$.post( citekitAjax.ajax_url, { action: 'citekit_cleanup_unused', nonce: citekitAjax.nonce } )
		.done( function ( resp ) {
			if ( ! resp.success ) { ckLibraryError( 'Could not clean up the library.' ); return; }
			var gone = {};
			$.each( resp.data.removed || [], function ( i, u ) { gone[ u ] = true; } );
			$( '#ckBody .ck-li' ).each( function () { if ( gone[ $( this ).attr( 'data-uuid' ) ] ) $( this ).remove(); } );
			if ( ! $( '#ckBody .ck-li.is-on' ).length && window.ckPanel ) window.ckPanel.clear();
			if ( window.ckUpdateCards ) window.ckUpdateCards();
		} )
		.fail( function () { ckLibraryError( 'Request failed.' ); } )
		.always( function () { $btn.prop( 'disabled', false ); } );
	} );
	$( document ).on( 'click', '#ckShowAll', function () { applyCardFilter( $( '.ck-sg[data-filter=""]' ) ); } );

	// Keep the cards in step with the list after deletes, removals and link checks.
	window.ckUpdateCards = function () {
		var $rows = $( '#ckBody .ck-li' );
		var n = { total: $rows.length, cited: 0, unused: 0, links: 0, empty: 0 };
		$rows.each( function () {
			var $r = $( this ), lk = ( $r.attr( 'data-link' ) || '' ).toLowerCase();
			if ( $r.attr( 'data-unused' ) === '1' ) n.unused++; else n.cited++;
			if ( lk === 'broken' || lk === 'blocked' ) n.links++;
			if ( $r.attr( 'data-empty' ) === '1' ) n.empty++;
		} );
		var fmt = function ( v ) { return Number( v ).toLocaleString(); };
		$( '#ck-metric-total' ).text( fmt( n.total ) );
		$( '#ck-metric-cited' ).text( fmt( n.cited ) );
		$( '#ck-metric-unused' ).text( fmt( n.unused ) );
		$( '#ck-metric-links' ).text( fmt( n.links ) );
		$( '#ck-metric-empty' ).text( fmt( n.empty ) );
		var removable = $rows.filter( function () { return $( this ).attr( 'data-empty' ) === '1' && $( this ).attr( 'data-anywhere' ) !== '1'; } ).length;
		$( '#ck-cleanup' ).attr( 'data-count', removable ).prop( 'hidden', ! removable ).find( 'span' ).text( 'Clean up ' + fmt( removable ) );
		var $on = $( '.ck-sg.is-on' );
		if ( $on.length ) applyCardFilter( $on );
	};

} )( jQuery );

/* ---- details panel: the selected reference's fields, editable by anyone who may change that reference ----
 *
 * Keys: Up/Down move through the list and open each reference; Right or Enter moves into
 * its fields, where Up/Down move between fields; Esc goes back to the list; Ctrl/Cmd+S
 * saves; / jumps to search. Only fields that differ from what was loaded are sent. */
( function ( $ ) {
	'use strict';

	var A = window.citekitAjax || {};
	var $detail = $( '#ckDetail' );
	if ( ! $detail.length ) { return; }

	var EMPTY = $detail.html();
	var ID_RE = /^[A-Za-z0-9][A-Za-z0-9._:-]{0,149}$/;

	function svg( d ) {
		return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + d + '</svg>';
	}
	var I = {
		ref:   svg( '<path d="M6 4h9l3 3v13H6z"/><path d="M9 11h6M9 15h6"/>' ),
		posts: svg( '<path d="M4 5h16v14H4z"/><path d="M8 9h8M8 13h5"/>' ),
		link:  svg( '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>' ),
		save:  svg( '<path d="M5 4h11l3 3v13H5z"/><path d="M8 4v5h7V4M8 20v-6h8v6"/>' ),
		lock:  svg( '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>' ),
		warn:  svg( '<path d="M12 8v5M12 16.5v.5"/><path d="M10.3 4.2 2.8 17.5A2 2 0 0 0 4.5 20.5h15a2 2 0 0 0 1.7-3L13.7 4.2a2 2 0 0 0-3.4 0z"/>' ),
		ok:    svg( '<path d="M5 12.5l4 4 10-10"/>' ),
		bad:   svg( '<path d="M6 6l12 12M18 6 6 18"/>' ),
		trash: svg( '<path d="M5 7h14M10 7V4h4v3M7 7l1 13h8l1-13M10 11v6M14 11v6"/>' ),
		go:    svg( '<path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/>' ),
		spin:  '<svg viewBox="0 0 24 24" fill="none" class="ck-spin" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2" stroke-dasharray="56" stroke-dashoffset="14"/></svg>'
	};

	var cur = null;      // panel data for the open reference
	var pending = null;  // reference to open once unsaved changes are dealt with
	var req = null;
	var resTimer = null;
	var idTimer = null;
	var cites = {};       // posts that cite each reference, once looked up
	var hidden = {};      // how many of those are someone else's unpublished posts
	var citesTimer = null;
	var confirmAt = -1;   // the post row asking to confirm a removal

	function esc( v ) { return $( '<div/>' ).text( v == null ? '' : String( v ) ).html(); }
	function norm( v ) { return String( v == null ? '' : v ).replace( /\r\n?/g, '\n' ); }
	function rowFor( uuid ) {
		return $( '#ckBody .ck-li' ).filter( function () { return this.getAttribute( 'data-uuid' ) === String( uuid ); } ).first();
	}
	function rows() { return $( '#ckBody .ck-li' ).not( '.ck-row-hidden' ); }
	function $form() { return $detail.find( '.ck-dp-body' ); }
	function editable() { return !! ( cur && cur.editable && cur.save ); }

	/* ---------- building the panel ---------- */

	function usageHtml( $row ) {
		var uuid  = $row.attr( 'data-uuid' );
		var list  = cites[ uuid ];
		var posts = parseInt( $row.attr( 'data-posts' ) || '0', 10 );
		if ( list ) {
			var others = hidden[ uuid ] || 0, total = list.length + others;
			if ( ! total ) { return I.posts + '<span>Not cited in any post</span>'; }
			var pub = list.filter( function ( p ) { return p.live; } ).length;
			return I.posts + '<span>Cited in <button type="button" class="ck-dp-link ck-dp-tocites">' + total + ( total === 1 ? ' post' : ' posts' ) + '</button>'
				+ ( pub !== total ? ' · ' + pub + ' published' : '' ) + '</span>';
		}
		if ( posts ) {
			return I.posts + '<span>Cited in <button type="button" class="ck-dp-link ck-dp-tocites">' + posts + ( posts === 1 ? ' published post' : ' published posts' ) + '</button></span>';
		}
		if ( $row.attr( 'data-anywhere' ) === '1' ) {
			return I.posts + '<span>Cited only in <button type="button" class="ck-dp-link ck-dp-tocites">posts that aren’t published</button></span>';
		}
		return I.posts + '<span>Not cited in any post</span>';
	}

	function uncited( $row ) {
		var uuid = $row.attr( 'data-uuid' ), list = cites[ uuid ];
		if ( list ) { return ! list.length && ! ( hidden[ uuid ] || 0 ); }
		return $row.attr( 'data-anywhere' ) !== '1' && parseInt( $row.attr( 'data-posts' ) || '0', 10 ) === 0;
	}

	// Deleting is for people who can change the reference, and only once nothing cites it.
	function deletable( $row ) {
		return !! ( cur && cur.can_delete && String( cur.uuid ) === $row.attr( 'data-uuid' ) ) && uncited( $row );
	}

	function shell( $row ) {
		var title = $row.attr( 'data-empty' ) === '1' ? '' : ( $row.attr( 'data-title' ) || '' );
		$detail.html(
			'<div class="ck-dp" aria-label="Reference details">'
			+ '<div class="ck-dp-head">'
			+   '<div class="ck-dp-k">' + I.ref + 'Reference</div>'
			+   '<h3 class="ck-dp-title' + ( title ? '' : ' is-bare' ) + '">' + esc( title || 'Untitled reference' ) + '</h3>'
			+   '<div class="ck-dp-meta">'
			+     '<div class="ck-dp-usage">' + usageHtml( $row ) + '</div>'
			+     '<span class="ck-dp-spacer"></span>'
			+     '<button type="button" class="ck-l2-btn ck-dp-check" hidden' + ( $row.attr( 'data-url' ) ? '' : ' disabled' ) + '>' + I.link + 'Check link</button>'
			+     '<button type="button" class="ck-l2-btn ck-l2-btn--danger ck-dp-icon ck-dp-delete" title="Delete reference" aria-label="Delete reference" hidden>' + I.trash + '</button>'
			+   '</div>'
			+ '</div>'
			+ '<div class="ck-dp-bar" hidden><span class="ck-dp-spacer"></span><span class="ck-dp-acts"></span></div>'
			+ '<div class="ck-dp-res" role="status" hidden></div>'
			+ '<div class="ck-dp-unsaved" role="alert" hidden>' + I.warn + '<span>Unsaved changes</span><span class="ck-dp-spacer"></span>'
			+   '<button type="button" class="ck-l2-btn ck-dp-discard">Discard</button>'
			+   '<button type="button" class="ck-l2-btn ck-l2-btn--key ck-dp-savego">Save and continue</button>'
			+ '</div>'
			+ '<form class="ck-dp-body" autocomplete="off" novalidate><p class="ck-dp-loading">' + I.spin + 'Loading…</p></form>'
			+ '</div>'
		);
	}

	function fill( d ) {
		cur = d;
		var $row = rowFor( d.uuid );
		$detail.find( '.ck-dp-title' ).text( d.empty || ! d.title ? 'Untitled reference' : d.title ).toggleClass( 'is-bare', d.empty || ! d.title );
		if ( $row.length ) {
			$detail.find( '.ck-dp-usage' ).html( usageHtml( $row ) );
			$detail.find( '.ck-dp-delete' ).prop( 'hidden', ! deletable( $row ) );
		}
		// Save and Undo have their own bar, shown only when the reference can be changed here.
		$detail.find( '.ck-dp-acts' ).html( d.editable
			? '<button type="button" class="ck-l2-btn ck-dp-quiet ck-dp-undo" disabled>Undo</button>'
			  + '<button type="button" class="ck-l2-btn ck-l2-btn--key ck-dp-save" disabled>' + I.save + 'Save changes</button>'
			: '' );
		$detail.find( '.ck-dp-bar' ).prop( 'hidden', ! d.editable );
		if ( d.locked ) {
			$detail.find( '.ck-dp-res' ).prop( 'hidden', false ).attr( 'class', 'ck-dp-res is-info' )
				.html( I.lock + '<span>Someone else added this reference, or it also appears in a post you can’t edit, so you can cite it but not change it.</span>' );
		}
		$form().html( d.html );
		var $type = $form().find( '.ck-source-type' );
		if ( $type.length ) { applyType( $type.val() ); }
		$form().find( 'input[type="text"]' ).attr( 'spellcheck', 'false' );
		$form().append( '<section class="ck-cb-section ck-dp-cites" hidden><h3>' + I.posts + 'Cited in</h3><ul class="ck-dp-cites-list"></ul></section>' );
		update();
		loadCites( d.uuid );
	}

	/* ---------- posts that cite the reference ---------- */

	function loadCites( uuid ) {
		var $row = rowFor( uuid );
		if ( ! cites[ uuid ] && $row.attr( 'data-anywhere' ) !== '1' && parseInt( $row.attr( 'data-posts' ) || '0', 10 ) === 0 ) { cites[ uuid ] = []; }
		if ( cites[ uuid ] ) { renderCites(); return; }
		var $sec = $form().find( '.ck-dp-cites' );
		$sec.prop( 'hidden', false ).find( '.ck-dp-cites-list' ).html( '<li class="ck-dp-loading">' + I.spin + 'Loading posts…</li>' );
		clearTimeout( citesTimer );
		// Wait until the selection settles, so moving through the list doesn't look up every reference passed.
		citesTimer = setTimeout( function () {
			$.post( A.ajax_url, { action: 'citekit_used_in', nonce: A.nonce, uuid: uuid } ).done( function ( r ) {
				if ( r && r.success ) {
					var all = r.data || [];
					hidden[ uuid ] = all.reduce( function ( n, p ) { return n + ( p.hidden || 0 ); }, 0 );
					cites[ uuid ] = all.filter( function ( p ) { return ! p.hidden; } );
				}
				if ( cur && cur.uuid === uuid ) { renderCites(); }
			} ).fail( function () {
				if ( cur && cur.uuid === uuid ) { $form().find( '.ck-dp-cites-list' ).html( '<li class="ck-dp-error">The posts could not be loaded.</li>' ); }
			} );
		}, 250 );
	}

	function renderCites() {
		if ( ! cur ) { return; }
		var list = cites[ cur.uuid ], $row = rowFor( cur.uuid );
		var $sec = $form().find( '.ck-dp-cites' );
		if ( $row.length ) {
			$detail.find( '.ck-dp-usage' ).html( usageHtml( $row ) );
			$detail.find( '.ck-dp-delete' ).prop( 'hidden', ! deletable( $row ) );
		}
		if ( ! list ) { return; }
		var others = hidden[ cur.uuid ] || 0;
		$sec.prop( 'hidden', ! list.length && ! others );
		$sec.find( '.ck-dp-cites-list' ).html( list.map( function ( p, i ) {
			if ( i === confirmAt ) {
				return '<li class="ck-dp-cite is-confirm" data-i="' + i + '"><div class="ck-dp-cite-main"><span class="ck-dp-q">Remove the citation from this post?</span><span class="ck-dp-cite-sub">' + esc( p.title ) + '</span></div>'
					+ '<div class="ck-dp-acts2"><button type="button" class="ck-l2-btn ck-l2-btn--sm ck-dp-cancel">Cancel</button>'
					+ '<button type="button" class="ck-l2-btn ck-l2-btn--sm ck-l2-btn--key ck-dp-remove">Remove</button></div></li>';
			}
			var badges = '<span class="ck-dp-badge' + ( p.live ? ' is-live' : '' ) + '">' + esc( p.status_label || p.label || '' ) + '</span>'
				+ ( p.type ? '<span class="ck-dp-badge">' + esc( p.type ) + '</span>' : '' );
			return '<li class="ck-dp-cite" data-i="' + i + '"><div class="ck-dp-cite-main"><span class="ck-dp-cite-t">' + esc( p.title ) + '</span><span class="ck-dp-badges">' + badges + '</span></div>'
				+ '<div class="ck-dp-acts2">'
				+ ( p.url ? '<a class="ck-l2-btn ck-l2-btn--sm ck-dp-go" href="' + esc( p.url ) + '" target="_blank" rel="noopener">' + I.go + 'Go to post</a>' : '' )
				+ ( p.can_remove === false ? '' : '<button type="button" class="ck-l2-btn ck-l2-btn--sm ck-l2-btn--danger ck-dp-icon ck-dp-ask" title="Remove the citation from this post" aria-label="Remove the citation from ' + esc( p.title ) + '">' + I.trash + '</button>' )
				+ '</div></li>';
		} ).join( '' ) + ( others
			? '<li class="ck-dp-cite is-others"><div class="ck-dp-cite-main"><span class="ck-dp-cite-t">' + others + ( others === 1 ? ' post by someone else that isn’t published' : ' posts by others that aren’t published' ) + '</span></div></li>'
			: '' ) );
	}

	function citeIndex( el ) { return parseInt( $( el ).closest( '.ck-dp-cite' ).attr( 'data-i' ), 10 ); }

	$detail.on( 'click', '.ck-dp-tocites', function () {
		var $sec = $form().find( '.ck-dp-cites' );
		if ( ! $sec.length || $sec.prop( 'hidden' ) ) { return; }
		$sec[ 0 ].scrollIntoView( { behavior: 'smooth', block: 'start' } );
		var $first = $sec.find( '.ck-dp-acts2 > :first-child' ).first();
		if ( $first.length ) { $first[ 0 ].focus( { preventScroll: true } ); }
	} );

	$detail.on( 'click', '.ck-dp-ask', function () {
		confirmAt = citeIndex( this );
		renderCites();
		$form().find( '.ck-dp-remove' ).trigger( 'focus' );
	} );

	$detail.on( 'click', '.ck-dp-cancel', function () {
		var i = confirmAt;
		confirmAt = -1;
		renderCites();
		$form().find( '.ck-dp-cite[data-i="' + i + '"] .ck-dp-ask' ).trigger( 'focus' );
	} );

	$detail.on( 'click', '.ck-dp-remove', function () {
		if ( ! cur ) { return; }
		var uuid = cur.uuid, list = cites[ uuid ] || [], i = confirmAt, p = list[ i ];
		if ( ! p ) { return; }
		var $btns = $( this ).closest( '.ck-dp-acts2' ).find( 'button' ).prop( 'disabled', true );
		$.post( A.ajax_url, { action: 'citekit_remove_from_post', nonce: A.nonce, uuid: uuid, post_id: p.id, remaining_uses: list.length - 1 + ( hidden[ uuid ] || 0 ) } )
			.done( function ( resp ) {
				if ( ! resp || ! resp.success ) {
					$btns.prop( 'disabled', false );
					result( 'bad', I.bad + '<span>' + esc( ( resp && typeof resp.data === 'string' && resp.data ) || 'The citation could not be removed.' ) + '</span>', true );
					return;
				}
				var $row = rowFor( uuid );
				list.splice( i, 1 );
				confirmAt = -1;
				if ( resp.data && resp.data.deleted ) {
					var $next = $row.nextAll( '.ck-li' ).not( '.ck-row-hidden' ).first();
					if ( ! $next.length ) { $next = $row.prevAll( '.ck-li' ).not( '.ck-row-hidden' ).first(); }
					$row.remove();
					cur = null;
					if ( window.ckUpdateCards ) { window.ckUpdateCards(); }
					if ( $next.length ) { load( $next.attr( 'data-uuid' ) ); $next.trigger( 'focus' ); } else { clear(); }
					return;
				}
				var count = resp.data && typeof resp.data.count === 'number' ? resp.data.count : 0;
				$row.attr( { 'data-posts': count, 'data-unused': count ? '0' : '1', 'data-anywhere': list.length || hidden[ uuid ] ? '1' : '0' } );
				if ( ! count ) {
					$row.attr( 'data-status', 'unused' );
					$row.find( '.ck-status-cell' ).html( '<span class="ck-sc"><i class="ck-dot ck-dot--idle"></i>' + ( list.length ? 'Not published' : 'Unused' ) + '</span>' );
				} else if ( $row.attr( 'data-status' ) === 'live' ) {
					$row.find( '.ck-status-cell' ).html( '<span class="ck-sc"><i class="ck-dot ck-dot--ok"></i>' + count + ( count === 1 ? ' post' : ' posts' ) + '</span>' );
				}
				if ( window.ckUpdateCards ) { window.ckUpdateCards(); }
				renderCites();
				result( 'ok', I.ok + '<span>Citation removed from “' + esc( p.title ) + '”.</span>' );
				var $focus = $form().find( '.ck-dp-cite[data-i="' + Math.min( i, list.length - 1 ) + '"] .ck-dp-acts2 > :first-child' );
				if ( $focus.length ) { $focus.trigger( 'focus' ); } else { $detail.find( '.ck-dp-delete:not([hidden])' ).trigger( 'focus' ); }
			} )
			.fail( function () {
				$btns.prop( 'disabled', false );
				result( 'bad', I.bad + '<span>The request failed. Please try again.</span>', true );
			} );
	} );

	function load( uuid, then ) {
		var $row = rowFor( uuid );
		if ( ! $row.length ) { return; }
		pending = null;
		confirmAt = -1;
		cur = { uuid: String( uuid ), editable: false, can_delete: false, can_check: false };
		$( '#ckBody .ck-li' ).removeClass( 'is-on' ).removeAttr( 'aria-current' );
		$row.addClass( 'is-on' ).attr( 'aria-current', 'true' );
		shell( $row );
		if ( req ) { req.abort(); }
		req = $.post( A.ajax_url, { action: 'citekit_lib_reference', nonce: A.nonce, uuid: uuid } )
			.done( function ( resp ) {
				if ( ! cur || cur.uuid !== String( uuid ) ) { return; }
				if ( ! resp || ! resp.success ) {
					$form().html( '<p class="ck-dp-error">' + esc( ( resp && resp.data && resp.data.message ) || 'This reference could not be loaded.' ) + '</p>' );
					return;
				}
				fill( resp.data );
				if ( then ) { then(); }
			} )
			.fail( function ( x, st ) {
				if ( st !== 'abort' ) { $form().html( '<p class="ck-dp-error">This reference could not be loaded. Reload the page and try again.</p>' ); }
			} );
	}

	/* ---------- fields ---------- */

	function applyType( type ) {
		$form().find( '.ck-f[data-used-in]' ).each( function () {
			var input  = this.querySelector( 'input[type="text"], textarea' );
			var filled = input && norm( input.value ).trim() !== '';
			var used   = ( this.getAttribute( 'data-used-in' ) || '' ).split( ',' ).indexOf( type ) !== -1;
			this.hidden = ! ( used || filled );
			var labels = {};
			try { labels = JSON.parse( this.getAttribute( 'data-labels' ) || '{}' ); } catch ( e ) {}
			var label = this.querySelector( 'label' );
			if ( label ) { label.textContent = labels[ type ] || this.getAttribute( 'data-label' ) || label.textContent; }
		} );
		$form().find( '.ck-cb-section' ).each( function () {
			this.hidden = ! this.querySelector( '.ck-f:not([hidden])' );
		} );
	}

	// The fields that differ from what was loaded, and whether any of them can't be saved.
	function changes() {
		var out = {}, bad = false;
		$form().find( '.ck-f' ).removeClass( 'is-changed' );
		$form().find( '[data-ck-field]' ).each( function () {
			var el = this;
			var changed = ! el.disabled && ! el.readOnly && norm( el.value ) !== norm( el.getAttribute( 'data-orig' ) );
			if ( ! changed ) { return; }
			$( el ).closest( '.ck-f' ).addClass( 'is-changed' );
			var name = el.getAttribute( 'data-ck-field' );
			if ( el.getAttribute( 'data-invalid' ) ) { bad = true; return; }
			out[ name ] = name === 'id' ? el.value.trim() : norm( el.value );
		} );
		return { fields: out, bad: bad, any: bad || Object.keys( out ).length > 0 };
	}

	function dirty() { return editable() && changes().any; }

	function update() {
		if ( ! cur ) { return; }
		var c = changes();
		$detail.find( '.ck-dp-save' ).prop( 'disabled', ! Object.keys( c.fields ).length || c.bad );
		$detail.find( '.ck-dp-undo' ).prop( 'disabled', ! c.any );
		var $t = $form().find( '[data-ck-field="title"]' );
		if ( $t.length ) {
			var t = $t.val().trim();
			$detail.find( '.ck-dp-title' ).text( t || 'Untitled reference' ).toggleClass( 'is-bare', ! t );
		}
		var $u = $form().find( '[data-ck-field="url"]' );
		var savedUrl = $u.length ? $u.attr( 'data-orig' ) : ( cur.url || '' );
		var urlEdited = $u.length && norm( $u.val() ) !== norm( savedUrl );
		$detail.find( '.ck-dp-check' ).prop( 'hidden', ! cur.can_check ).prop( 'disabled', ! savedUrl || urlEdited )
			.attr( 'title', urlEdited ? 'Save the new link first, then check it' : '' );
		var $row = rowFor( cur.uuid );
		var $m = $row.find( '.ck-li-m' );
		var $chip = $m.find( '.ck-li-edited' );
		if ( c.any && ! $chip.length ) { $m.append( '<span class="ck-li-edited">Edited</span>' ); }
		if ( ! c.any ) { $chip.remove(); }
		if ( ! c.any ) { $detail.find( '.ck-dp-unsaved' ).prop( 'hidden', true ); }
	}

	function checkId( el ) {
		var $el  = $( el );
		var $msg = $el.parent().find( '.ck-id-msg' );
		var orig = el.getAttribute( 'data-orig' );
		var v    = el.value.trim();
		function show( text, bad ) {
			$msg.text( text || '' ).prop( 'hidden', ! text ).toggleClass( 'is-bad', !! bad );
			if ( bad ) { el.setAttribute( 'data-invalid', '1' ); } else { el.removeAttribute( 'data-invalid' ); }
			el.setAttribute( 'aria-invalid', bad ? 'true' : 'false' );
			update();
		}
		clearTimeout( idTimer );
		var renames = 'Saving renames this reference in every post that cites it.';
		if ( v === orig ) { return show( '', false ); }
		if ( ! ID_RE.test( v ) ) { return show( 'Use letters, numbers, dots, dashes, underscores or colons, starting with a letter or number.', true ); }
		show( renames, false );
		if ( v.toLowerCase() === orig.toLowerCase() ) { return; }
		idTimer = setTimeout( function () {
			$.post( A.ajax_url, { action: 'citekit_check_citation_id', nonce: A.nonce_box, id: v, current: orig } ).done( function ( r ) {
				if ( el.value.trim() !== v || ! r || ! r.success ) { return; }
				var st = r.data && r.data.status;
				if ( st === 'taken' ) { show( 'Another reference already uses this ID.', true ); }
				else if ( st === 'format' ) { show( 'Use letters, numbers, dots, dashes, underscores or colons, starting with a letter or number.', true ); }
			} );
		}, 300 );
	}

	$detail.on( 'input change', '.ck-dp-body', function ( e ) {
		var t = e.target;
		if ( $( t ).is( '.ck-source-type' ) ) { applyType( t.value ); }
		if ( $( t ).is( '[data-ck-field="id"]' ) && ! t.readOnly ) { checkId( t ); return; }
		update();
	} );

	$detail.on( 'click', '.ck-dp-body .ck-seg button', function ( e ) {
		e.preventDefault();
		if ( this.disabled ) { return; }
		var group = this.parentNode;
		$( group ).find( 'button' ).attr( 'aria-pressed', 'false' );
		this.setAttribute( 'aria-pressed', 'true' );
		$( group ).prev( 'input[type="hidden"]' ).val( this.getAttribute( 'data-value' ) );
		update();
	} );

	$detail.on( 'submit', '.ck-dp-body', function ( e ) { e.preventDefault(); } );

	/* ---------- result strip ---------- */

	function result( tone, html, keep ) {
		var $r = $detail.find( '.ck-dp-res' );
		clearTimeout( resTimer );
		$r.attr( 'class', 'ck-dp-res is-' + tone ).html( html ).prop( 'hidden', false );
		if ( tone === 'bad' && window.CiteKitAIHelp ) window.CiteKitAIHelp.append( $r[0], 'library', $r.text() );
		if ( ! keep ) { resTimer = setTimeout( function () { $r.prop( 'hidden', true ); }, 6000 ); }
	}

	/* ---------- saving ---------- */

	function refreshRow( $row, d, oldUuid ) {
		var urlChanged = norm( $row.attr( 'data-url' ) ) !== norm( d.url );
		if ( oldUuid && oldUuid !== d.uuid ) {
			$row.attr( 'data-uuid', d.uuid );
			$row.find( '[data-uuid]' ).attr( 'data-uuid', d.uuid ).removeData( 'uuid' );
		}
		$row.removeData();
		$row.attr( {
			'data-title': d.title, 'data-author': d.author, 'data-year': d.year, 'data-url': d.url,
			'data-empty': d.empty ? '1' : '0'
		} );
		$row.toggleClass( 'is-bare', !! d.empty );
		$row.find( '.ck-li-t' ).text( d.empty || ! d.title ? 'Untitled reference' : d.title );
		var $m = $row.find( '.ck-li-m' );
		$m.find( '.ck-li-a, .ck-ref-id' ).remove();
		$m.prepend( ! d.empty && d.author
			? '<span class="ck-li-a">' + esc( d.author ) + ( d.year ? ' · ' + esc( d.year ) : '' ) + '</span>'
			: '<span class="ck-ref-id">' + esc( d.uuid ) + '</span>' );
		$m.find( '.ck-li-edited' ).remove();
		if ( urlChanged ) {
			$row.attr( 'data-link', '' );
			if ( $row.attr( 'data-unused' ) !== '1' ) {
				$row.attr( 'data-status', d.url ? 'unchecked' : 'no-url' );
				$row.find( '.ck-status-cell' ).html( '<span class="ck-sc"><i class="ck-dot ck-dot--idle"></i>' + ( d.url ? 'Unchecked' : 'No link' ) + '</span>' );
			}
		}
		if ( window.ckUpdateCards ) { window.ckUpdateCards(); }
	}

	function save( then ) {
		if ( ! editable() ) { if ( then ) { then(); } return; }
		var c = changes();
		if ( c.bad ) { result( 'bad', I.bad + '<span>Fix the Citation ID before saving.</span>' ); return; }
		if ( ! Object.keys( c.fields ).length ) { if ( then ) { then(); } return; }
		var uuid = cur.uuid;
		var $btn = $detail.find( '.ck-dp-save, .ck-dp-savego' ).prop( 'disabled', true );
		$detail.find( '.ck-dp-save' ).html( I.spin + 'Saving…' );
		$.post( A.ajax_url, { action: cur.save, nonce: A.nonce, uuid: uuid, fields: JSON.stringify( c.fields ) } )
			.done( function ( resp ) {
				if ( ! resp || ! resp.success ) {
					$detail.find( '.ck-dp-save' ).html( I.save + 'Save changes' );
					$btn.prop( 'disabled', false );
					result( 'bad', I.bad + '<span>' + esc( ( resp && resp.data && resp.data.message ) || 'The reference could not be saved. Please try again.' ) + '</span>', true );
					return;
				}
				var d = resp.data;
				var $row = rowFor( uuid );
				cur.uuid = d.uuid;
				refreshRow( $row, d, uuid );
				fill( d );
				if ( d.notice ) { result( 'warn', I.warn + '<span>' + esc( d.notice ) + '</span>', true ); }
				else { result( 'ok', I.ok + '<span>Saved. Every post that cites this reference uses the new details.</span>' ); }
				if ( then ) { then(); }
			} )
			.fail( function () {
				$detail.find( '.ck-dp-save' ).html( I.save + 'Save changes' );
				$btn.prop( 'disabled', false );
				result( 'bad', I.bad + '<span>The request failed. Your changes are still here; try saving again.</span>', true );
			} );
	}

	function revert() {
		$form().find( '[data-ck-field]' ).each( function () {
			this.value = this.getAttribute( 'data-orig' ) || '';
			this.removeAttribute( 'data-invalid' );
			this.removeAttribute( 'aria-invalid' );
		} );
		$form().find( '.ck-seg' ).each( function () {
			var v = $( this ).prev( 'input[type="hidden"]' ).val();
			$( this ).find( 'button' ).each( function () { this.setAttribute( 'aria-pressed', this.getAttribute( 'data-value' ) === v ? 'true' : 'false' ); } );
		} );
		$form().find( '.ck-id-msg' ).prop( 'hidden', true ).text( '' );
		$form().find( '[data-ck-tags]' ).trigger( 'ck-tags-reset' );
		var $type = $form().find( '.ck-source-type' );
		if ( $type.length ) { applyType( $type.val() ); }
		update();
	}

	/* ---------- moving between references ---------- */

	// Opens a reference unless the open one has unsaved changes; then asks first.
	function select( uuid, then ) {
		if ( cur && cur.uuid === String( uuid ) && $form().find( '[data-ck-field]' ).length ) { if ( then ) { then(); } return true; }
		if ( dirty() ) {
			pending = { uuid: String( uuid ), then: then };
			$detail.find( '.ck-dp-unsaved' ).prop( 'hidden', false );
			$detail.find( '.ck-dp-savego' ).trigger( 'focus' );
			return false;
		}
		load( uuid, then );
		return true;
	}

	function go( p ) {
		if ( ! p ) { return; }
		var $row = rowFor( p.uuid );
		load( p.uuid, p.then );
		$row.trigger( 'focus' );
	}

	$detail.on( 'click', '.ck-dp-discard', function () { var p = pending; pending = null; revert(); go( p ); } );
	$detail.on( 'click', '.ck-dp-savego', function () { var p = pending; save( function () { pending = null; go( p ); } ); } );
	$detail.on( 'click', '.ck-dp-save', function () { save(); } );
	$detail.on( 'click', '.ck-dp-undo', function () { revert(); } );

	$( document ).on( 'click', '#ckBody .ck-li', function ( e ) {
		if ( $( e.target ).closest( '.ck-li-act' ).length ) { return; }
		select( this.getAttribute( 'data-uuid' ) );
	} );

	function fieldList() {
		var out = [];
		$form().find( 'input, select, textarea, .ck-seg, .ck-dp-acts2 > :first-child' ).each( function () {
			if ( ! $( this ).is( ':visible' ) || this.disabled ) { return; }
			if ( this.classList.contains( 'ck-seg' ) ) {
				var $b = $( this ).find( 'button[aria-pressed="true"]:not(:disabled)' );
				if ( ! $b.length ) { $b = $( this ).find( 'button:not(:disabled)' ); }
				if ( ! $b.length ) { return; }
				out.push( $b[ 0 ] );
				return;
			}
			if ( this.type === 'hidden' || $( this ).closest( '.ck-seg' ).length ) { return; }
			if ( this.tagName === 'BUTTON' && ! $( this ).closest( '.ck-dp-acts2' ).length ) { return; }
			out.push( this );
		} );
		return out;
	}

	function focusField( n ) {
		var f = fieldList();
		if ( ! f.length ) { return; }
		var el = f[ Math.max( 0, Math.min( n, f.length - 1 ) ) ];
		el.focus();
		if ( el.tagName === 'INPUT' || el.tagName === 'TEXTAREA' ) {
			var len = el.value.length;
			try { el.setSelectionRange( len, len ); } catch ( e ) {}
		}
	}

	function backToList() {
		var $row = cur ? rowFor( cur.uuid ) : $();
		( $row.length ? $row : rows().first() ).trigger( 'focus' );
	}

	$( document ).on( 'keydown', '#ckBody .ck-li', function ( e ) {
		if ( $( e.target ).closest( '.ck-li-act' ).length ) { return; }
		var $all = rows(), i = $all.index( this ), $to = null;
		switch ( e.key ) {
			case 'ArrowDown': $to = $all.eq( Math.min( i + 1, $all.length - 1 ) ); break;
			case 'ArrowUp':   $to = $all.eq( Math.max( i - 1, 0 ) ); break;
			case 'Home':      $to = $all.first(); break;
			case 'End':       $to = $all.last(); break;
			case 'ArrowRight':
			case 'Enter':
				e.preventDefault();
				select( this.getAttribute( 'data-uuid' ), function () { focusField( 0 ); } );
				return;
			case ' ':
				e.preventDefault();
				select( this.getAttribute( 'data-uuid' ) );
				return;
			default: return;
		}
		e.preventDefault();
		if ( ! $to || ! $to.length || $to[ 0 ] === this ) { return; }
		if ( select( $to.attr( 'data-uuid' ) ) ) {
			$to.trigger( 'focus' );
			$to[ 0 ].scrollIntoView( { block: 'nearest' } );
		}
	} );

	$detail.on( 'keydown', '.ck-dp-body', function ( e ) {
		var active = document.activeElement;
		var row = $( active ).closest( '.ck-dp-cite' )[ 0 ];
		// In a post's row, Left and Right move between its buttons.
		if ( row && ( e.key === 'ArrowLeft' || e.key === 'ArrowRight' ) ) {
			var btns = $( row ).find( '.ck-dp-acts2 > *' ).toArray(), j = btns.indexOf( active );
			if ( e.key === 'ArrowRight' && j < btns.length - 1 ) { e.preventDefault(); btns[ j + 1 ].focus(); return; }
			if ( e.key === 'ArrowLeft' && j > 0 ) { e.preventDefault(); btns[ j - 1 ].focus(); return; }
		}
		var f = fieldList(), i = f.indexOf( active );
		if ( i < 0 && row ) { i = f.indexOf( $( row ).find( '.ck-dp-acts2 > :first-child' )[ 0 ] ); }
		if ( i < 0 ) { return; }
		var tag = active.tagName, ta = tag === 'TEXTAREA';
		var caretStart = ( tag === 'INPUT' || ta ) && active.selectionStart === 0 && active.selectionEnd === 0;
		if ( e.key === 'ArrowDown' && ! e.altKey && ! ( ta && active.selectionEnd < active.value.length ) ) {
			e.preventDefault(); focusField( i + 1 );
		} else if ( e.key === 'ArrowUp' && ! e.altKey && ! ( ta && active.selectionStart > 0 ) ) {
			e.preventDefault(); focusField( i - 1 );
		} else if ( e.key === 'Enter' && tag === 'INPUT' ) {
			e.preventDefault(); focusField( i + 1 );
		} else if ( e.key === 'Escape' || ( e.key === 'ArrowLeft' && ! row && ( tag === 'SELECT' || tag === 'BUTTON' || caretStart ) ) ) {
			e.preventDefault(); e.stopPropagation(); backToList();
		}
	} );

	$( document ).on( 'keydown', function ( e ) {
		if ( ( e.ctrlKey || e.metaKey ) && ! e.altKey && String( e.key ).toLowerCase() === 's' && cur && editable() ) {
			e.preventDefault();
			save();
			return;
		}
		if ( e.key === '/' && ! e.ctrlKey && ! e.metaKey && ! /^(INPUT|TEXTAREA|SELECT)$/.test( ( document.activeElement || {} ).tagName || '' )
			&& ! $( '.ck-overlay-open' ).length ) {
			e.preventDefault();
			$( '#ckSearch' ).trigger( 'focus' );
		}
	} );

	window.addEventListener( 'beforeunload', function ( e ) {
		if ( dirty() ) { e.preventDefault(); e.returnValue = ''; }
	} );

	/* ---------- link check and delete ---------- */

	$detail.on( 'click', '.ck-dp-check', function () {
		if ( ! cur ) { return; }
		var $btn = $( this ).prop( 'disabled', true ), uuid = cur.uuid;
		var $row = rowFor( uuid ), url = $row.attr( 'data-url' ) || '';
		$btn.html( I.spin + 'Checking…' );
		result( 'busy', I.spin + '<span>Checking ' + esc( url.replace( /^https?:\/\//, '' ) ) + '…</span>', true );
		$.post( A.ajax_url, { action: 'citekit_check_links_batch', nonce: A.nonce, uuid: uuid } )
			.done( function ( resp ) {
				if ( ! resp || ! resp.success ) {
					result( 'bad', I.bad + '<span>' + esc( ( resp && resp.data && resp.data.message ) || 'The link could not be checked. Please try again.' ) + '</span>', true );
					return;
				}
				var st = resp.data.status, pc = parseInt( $row.attr( 'data-posts' ) || '0', 10 ), $cell = $row.find( '.ck-status-cell' );
				$row.attr( 'data-link', st );
				if ( st === 'live' ) {
					result( 'ok', I.ok + '<span>Link works. Checked just now.</span>' );
					if ( pc ) { $row.attr( 'data-status', 'live' ); $cell.html( '<span class="ck-sc"><i class="ck-dot ck-dot--ok"></i>' + pc + ( pc === 1 ? ' post' : ' posts' ) + '</span>' ); }
				} else if ( st === 'blocked' ) {
					result( 'warn', I.warn + '<span>The site refused an automated check. The link may still work in a browser.</span>', true );
					if ( pc ) { $row.attr( 'data-status', 'blocked' ); $cell.html( '<span class="ck-sc"><i class="ck-dot ck-dot--warn"></i>Can\'t verify</span>' ); }
				} else {
					result( 'bad', I.bad + '<span>Link dead. The page didn’t load when checked just now.</span>', true );
					if ( pc ) { $row.attr( 'data-status', 'broken' ); $cell.html( '<span class="ck-sc"><i class="ck-dot ck-dot--warn"></i>Link dead</span>' ); }
				}
				if ( resp.data.checked_at ) {
					var d = new Date( String( resp.data.checked_at ).replace( ' ', 'T' ) );
					$( '#ck-last-checked' ).text( 'Checked ' + d.toLocaleDateString( 'en-US', { month: 'short', day: 'numeric', year: 'numeric' } ) ).show();
				}
				if ( window.ckUpdateCards ) { window.ckUpdateCards(); }
			} )
			.fail( function () { result( 'bad', I.bad + '<span>The request failed. Please try again.</span>', true ); } )
			.always( function () { $btn.html( I.link + 'Check link' ); update(); } );
	} );

	$detail.on( 'click', '.ck-dp-delete', function () {
		if ( ! cur ) { return; }
		var uuid = cur.uuid, $row = rowFor( uuid );
		var title = $row.attr( 'data-empty' ) === '1' ? uuid : ( $row.attr( 'data-title' ) || uuid );
		if ( ! window.confirm( 'Delete "' + title + '" from the reference library?\n\nThis cannot be undone.' ) ) { return; }
		var $btn = $( this ).prop( 'disabled', true );
		$.post( A.ajax_url, { action: 'citekit_delete_reference', nonce: A.nonce, uuid: uuid } )
			.done( function ( resp ) {
				if ( ! resp || ! resp.success ) {
					$btn.prop( 'disabled', false );
					result( 'bad', I.bad + '<span>' + esc( ( resp && typeof resp.data === 'string' && resp.data ) || 'The reference could not be deleted.' ) + '</span>', true );
					return;
				}
				var $next = $row.nextAll( '.ck-li' ).not( '.ck-row-hidden' ).first();
				if ( ! $next.length ) { $next = $row.prevAll( '.ck-li' ).not( '.ck-row-hidden' ).first(); }
				$row.remove();
				cur = null;
				if ( window.ckUpdateCards ) { window.ckUpdateCards(); }
				if ( $next.length ) { load( $next.attr( 'data-uuid' ) ); $next.trigger( 'focus' ); } else { clear(); }
			} )
			.fail( function () { $btn.prop( 'disabled', false ); result( 'bad', I.bad + '<span>The request failed. Please try again.</span>', true ); } );
	} );

	/* ---------- keeping in step with the list ---------- */

	function clear() {
		cur = null; pending = null;
		$detail.html( EMPTY );
	}

	var updateCards = window.ckUpdateCards;
	window.ckUpdateCards = function () {
		if ( updateCards ) { updateCards.apply( this, arguments ); }
		if ( ! cur ) { return; }
		var $row = rowFor( cur.uuid );
		if ( ! $row.length ) { clear(); return; }
		$detail.find( '.ck-dp-usage' ).html( usageHtml( $row ) );
		$detail.find( '.ck-dp-delete' ).prop( 'hidden', ! deletable( $row ) );
	};

	window.ckPanel = { clear: clear };

} )( jQuery );

/* ---- the Library fills the window down to its bottom edge; the list and details scroll inside it ---- */
( function () {
	var split = document.querySelector( '.ck-l2-split' );
	if ( ! split ) { return; }
	var wide = window.matchMedia( '(min-width: 961px)' );
	function fit() {
		if ( ! wide.matches ) { split.style.height = ''; split.classList.remove( 'is-fit' ); return; }
		// As tall as the window below the admin bar, so once it's scrolled into view the list and
		// details use the whole screen, however much sits above it on the page.
		var bar = document.getElementById( 'wpadminbar' );
		var off = bar && window.getComputedStyle( bar ).position === 'fixed' ? bar.offsetHeight : 0;
		var h = Math.max( 520, Math.floor( window.innerHeight - off - 24 ) ) + 'px';
		if ( split.style.height !== h ) { split.style.height = h; }
		split.classList.add( 'is-fit' );
	}
	fit();
	window.addEventListener( 'resize', fit );
	window.addEventListener( 'load', fit );
	if ( window.ResizeObserver ) {
		var head = split.parentNode;
		new ResizeObserver( fit ).observe( head );
	}
} )();
