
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
		var visible = 0;

		$( '#ckBody .ck-li' ).each( function () {
			var $row   = $( this );
			var text   = $row.text().toLowerCase();
			var rowSt  = ( $row.data( 'status' ) || '' ).toLowerCase();
			var matchQ = ! q || text.includes( q );
			var matchS = ! status || rowSt === status;

			if ( matchQ && matchS ) { $row.removeClass( 'ck-row-hidden' ); visible++; }
			else                    { $row.addClass( 'ck-row-hidden' ); }
		} );

		var total = $( '#ckBody .ck-li' ).length;
		var $cnt  = $( '#ckFooterCount' );
		if ( ! q && ! status ) {
			$cnt.text( 'Showing ' + total + ' references' );
		} else {
			$cnt.text( visible + ' match' + ( visible !== 1 ? 'es' : '' ) + ' found' );
		}
	}

	$( '#ckSearch' ).on( 'input', applyFilters );
	$( '#ckFilterStatus' ).on( 'change', applyFilters );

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

	var currentModalUuid = '';

	$( document ).on( 'click', '.ck-used-in-btn', function () {
		currentModalUuid = $( this ).data( 'uuid' );
		openPostsModal( currentModalUuid, $( '#ckBody .ck-li' ).filter( function () { return $( this ).attr( 'data-uuid' ) === String( currentModalUuid ); } ).first() );
	} );

	function openPostsModal( uuid, $tableRow ) {
		var title = $tableRow && $tableRow.length ? ( $tableRow.attr( 'data-title' ) || 'Untitled reference' ) : '';
		$( '#ckPostsRefBar' ).html(
			'<svg width="12" height="12" viewBox="0 0 16 16" fill="none" style="flex-shrink:0"><rect x="2" y="2" width="12" height="12" rx="2" stroke="currentColor" stroke-width="1.3"/><path d="M5 6h6M5 8.5h4" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/></svg>' +
			'<span><strong>' + esc( title ) + '</strong>&ensp;&middot;&ensp;<code class="ck-ref-id-sm">' + esc( uuid ) + '</code></span>'
		);
		$( '#ckPostsList' ).html( '<p class="ck-modal-loading">Loading\u2026</p>' );
		$( '#ckPostsModalTitle' ).text( 'Posts using this reference' );
		openOverlay( 'ckPostsOverlay' );

		$.post( citekitAjax.ajax_url, { action: 'citekit_used_in', nonce: citekitAjax.nonce, uuid: currentModalUuid } )
		.done( function ( resp ) {
			if ( ! resp.success ) { $( '#ckPostsList' ).html( '<p class="ck-modal-error">Could not load posts.</p>' ); return; }
			var posts = resp.data;
			$( '#ckPostsModalTitle' ).text( posts.length + ' post' + ( posts.length !== 1 ? 's' : '' ) + ' using this reference' );
			if ( ! posts || posts.length === 0 ) {
				$( '#ckPostsList' ).html( '<div class="ck-posts-empty">This reference isn\'t cited in any posts yet.</div>' );
				return;
			}
			var items = posts.map( function ( p ) {
				var badge = ( p.label ? '<span class="ck-post-status">' + esc( p.label ) + '</span>' : '' )
					+ ( p.type ? '<span class="ck-post-status">' + esc( p.type ) + '</span>' : '' );
				if ( badge ) badge = '<span class="ck-post-badges">' + badge + '</span>';
				return '<div class="ck-post-row" data-post-id="' + p.id + '">' +
					'<div style="min-width:0"><span class="ck-post-title">' + esc( p.title ) + '</span>' + badge + '</div>' +
					'<div class="ck-post-row-actions">' +
					'<a href="' + esc( p.url ) + '" class="ck-post-edit" target="_blank">' +
					'<svg width="11" height="11" viewBox="0 0 16 16" fill="none"><path d="M11 2l3 3-9 9H2v-3l9-9z" stroke="currentColor" stroke-width="1.3" stroke-linejoin="round"/></svg>Edit</a>' +
					'<button class="ck-post-remove-btn" data-post-id="' + p.id + '" data-uuid="' + esc( currentModalUuid ) + '">' +
					'<svg width="11" height="11" viewBox="0 0 16 16" fill="none"><path d="M2 4h12M5 4V2h6v2M6 7v5M10 7v5M3 4l1 9h8l1-9" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/></svg>Remove</button>' +
					'</div></div>';
			} ).join( '' );
			$( '#ckPostsList' ).html( items );
		} )
		.fail( function () { $( '#ckPostsList' ).html( '<p class="ck-modal-error">Request failed.</p>' ); } );
	}

	$( document ).on( 'click', '.ck-delete-btn', function () {
		var $btn  = $( this );
		var uuid  = $btn.data( 'uuid' );
		var $row  = $btn.closest( '.ck-li' );
		var title = $row.data( 'title' ) || uuid;
		if ( ! confirm( 'Delete "' + title + '" from the reference library?\n\nThis cannot be undone.' ) ) return;
		$btn.prop( 'disabled', true );
		$.post( citekitAjax.ajax_url, { action: 'citekit_delete_reference', nonce: citekitAjax.nonce, uuid: uuid } )
		.done( function ( resp ) {
			if ( resp.success ) {
				$row.fadeOut( 200, function () { $( this ).remove(); if ( window.ckUpdateCards ) window.ckUpdateCards(); } );
			} else {
				alert( resp.data || 'Could not delete reference.' );
				$btn.prop( 'disabled', false );
			}
		} )
		.fail( function () { alert( 'Request failed.' ); $btn.prop( 'disabled', false ); } );
	} );

	$( document ).on( 'click', '.ck-post-remove-btn', function () {
		var $btn    = $( this );
		var uuid    = $btn.data( 'uuid' );
		var post_id = $btn.data( 'post-id' );
		var $row    = $btn.closest( '.ck-post-row' );
		if ( ! confirm( 'Remove this citation from the post?' ) ) return;
		$btn.prop( 'disabled', true );
		var remainingUses = $( '#ckPostsList .ck-post-row' ).length - 1;
		$.post( citekitAjax.ajax_url, { action: 'citekit_remove_from_post', nonce: citekitAjax.nonce, uuid: uuid, post_id: post_id, remaining_uses: remainingUses } )
		.done( function ( resp ) {
			if ( ! resp.success ) { alert( resp.data || 'Could not remove citation.' ); $btn.prop( 'disabled', false ); return; }
			$row.fadeOut( 150, function () { $( this ).remove(); } );
			if ( resp.data && resp.data.deleted ) {
				setTimeout( function () {
					closeOverlay( 'ckPostsOverlay' );
					$( '#ckBody .ck-li[data-uuid="' + uuid + '"]' ).fadeOut( 200, function () { $( this ).remove(); if ( window.ckUpdateCards ) window.ckUpdateCards(); } );
				}, 300 );
			} else {
				var remaining = $( '#ckPostsList .ck-post-row' ).length - 1;
				var $tableRow = $( '#ckBody .ck-li' ).filter( function () { return $( this ).attr( 'data-uuid' ) === String( uuid ); } );
				var count     = resp.data && typeof resp.data.count === 'number' ? resp.data.count : 0;
				$tableRow.attr( 'data-posts', count ).attr( 'data-unused', count ? '0' : '1' );
				if ( remaining > 0 ) {
					if ( ! count ) {
						$tableRow.attr( 'data-status', 'unused' );
						$tableRow.find( '.ck-status-cell' ).html( '<span class="ck-sc"><i class="ck-dot ck-dot--idle"></i>Not published</span>' );
					} else if ( $tableRow.attr( 'data-status' ) === 'live' ) {
						$tableRow.find( '.ck-status-cell' ).html( '<span class="ck-sc"><i class="ck-dot ck-dot--ok"></i>' + count + ( count === 1 ? ' post' : ' posts' ) + '</span>' );
					}
					$( '#ckPostsModalTitle' ).text( remaining + ' post' + ( remaining !== 1 ? 's' : '' ) + ' using this reference' );
					if ( window.ckUpdateCards ) window.ckUpdateCards();
				} else {
					$tableRow.attr( 'data-unused', '1' ).attr( 'data-posts', '0' ).attr( 'data-status', 'unused' ).attr( 'data-anywhere', '0' );
					$tableRow.find( '.ck-status-cell' ).html( '<span class="ck-sc"><i class="ck-dot ck-dot--idle"></i>Unused</span>' );
					$tableRow.find( '.ck-li-act' ).html(
						'<button type="button" class="ck-icn ck-trash ck-delete-btn" data-uuid="' + uuid + '" title="Delete reference"><svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M2.8 4.2h10.4M6.4 4.2V2.9h3.2v1.3M5 4.2l.6 8.4h4.8l.6-8.4M6.6 6.6v3.6M9.4 6.6v3.6"/></svg></button>'
					);
					closeOverlay( 'ckPostsOverlay' );
					if ( window.ckUpdateCards ) window.ckUpdateCards();
				}
			}
		} )
		.fail( function () { alert( 'Request failed.' ); $btn.prop( 'disabled', false ); } );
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
			if ( failed ) alert( failed + ( failed === 1 ? ' link was' : ' links were' ) + ' checked, but the result could not be saved. Run Check links again to retry.' );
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
			if ( ! resp.success ) { alert( 'Recalculation failed.' ); return; }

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
			$( '#ckFooterCount' ).text( 'Showing ' + remaining + ' references' );
		} )
		.fail( function () { alert( 'Request failed.' ); } )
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


	function tagged( url ) {
		if ( ! url ) { return ''; }
		try {
			var u = new URL( url, window.location.origin );
			if ( ! u.searchParams.has( 'utm_source' ) ) {
				u.searchParams.set( 'utm_source', 'citekit' );
				u.searchParams.set( 'utm_medium', 'referral' );
			}
			return u.toString();
		} catch ( e ) {
			return url + ( url.indexOf( '?' ) === -1 ? '?' : '&' ) + 'utm_source=citekit&utm_medium=referral';
		}
	}

	function row( label, value, raw ) {
		if ( ! value ) { return ''; }
		return '<div class="ck-fr"><span>' + esc( label ) + '</span><span>' + ( raw ? value : esc( value ) ) + '</span></div>';
	}

	function renderDetail( $li ) {
		var d      = $li.data();
		var uuid   = $li.attr( 'data-uuid' );
		var posts  = parseInt( $li.attr( 'data-posts' ) || '0', 10 );
		var cited  = posts > 0 || $li.attr( 'data-anywhere' ) === '1';
		var bare   = $li.attr( 'data-empty' ) === '1';
		var title  = $li.attr( 'data-title' ) || '';
		var url    = $li.attr( 'data-url' ) || '';

		var head = bare || ! title
			? '<h3 class="ck-dt-bare">Untitled reference</h3>'
			: '<h3>' + esc( title ) + '</h3>';

		var body = ''
			+ row( 'Author',    $li.attr( 'data-author' ) )
			+ row( 'Year',      $li.attr( 'data-year' ) )
			+ row( 'Type',      $li.attr( 'data-type' ) )
			+ row( 'Journal',   $li.attr( 'data-journal' ) )
			+ row( 'Publisher', $li.attr( 'data-publisher' ) )
			+ ( url ? row( 'URL', '<a class="ck-dt-url" href="' + esc( tagged( url ) ) + '" target="_blank" rel="noopener">' + esc( url.replace( /^https?:\/\//, '' ) ) + '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6.5 3.5H3.2v9.3h9.3V9.5"/><path d="M9.5 3.5h3.3v3.3M12.8 3.5 7.4 8.9"/></svg></a>', true ) : '' )
			+ row( 'ID', '<span class="ck-ref-id">' + esc( uuid ) + '</span>', true )
			+ row( 'Used in', posts ? posts + ( posts === 1 ? ' published post' : ' published posts' ) : ( cited ? 'Posts that are not published' : 'Not cited yet' ) );

		var note = posts
			? '<div class="ck-dt-note">This reference is cited by <b>' + posts + ( posts === 1 ? ' published post' : ' published posts' ) + '</b>. Open one of them to edit its details, or to stop citing it.</div>'
			: ( cited
				? '<div class="ck-dt-note">Only drafts, scheduled or other unpublished posts cite this reference, so it isn\'t counted as used yet. It stays in your library while they cite it.</div>'
				: '<div class="ck-dt-note">Nothing cites this reference yet.</div>' );

		var check = url
			? '<button type="button" class="ck-l2-btn ck-l2-btn--sm ck-check-one" data-uuid="' + esc( uuid ) + '" data-url="' + esc( url ) + '">Check this link</button>'
			: '';

		var acts = '<div class="ck-dt-foot">' + check
			+ ( cited
				? '<button type="button" class="ck-l2-btn ck-l2-btn--key ck-used-in-btn" data-uuid="' + esc( uuid ) + '">Open a post that cites it</button>'
				: '<button type="button" class="ck-l2-btn ck-l2-btn--danger ck-delete-btn" data-uuid="' + esc( uuid ) + '">Delete reference</button>' )
			+ '</div>';

		$( '#ckDetail' ).html( '<div class="ck-dt"><div class="ck-dt-k">Reference</div>' + head + body + note + acts + '</div>' );
	}

	$( document ).on( 'click keydown', '#ckBody .ck-li', function ( e ) {
		if ( e.type === 'keydown' && e.key !== 'Enter' && e.key !== ' ' ) { return; }
		if ( $( e.target ).closest( '.ck-li-act' ).length ) { return; }
		e.preventDefault();
		$( '#ckBody .ck-li' ).removeClass( 'is-on' );
		$( this ).addClass( 'is-on' );
		renderDetail( $( this ) );
	} );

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
			if ( ! resp.success ) { alert( 'Could not clean up the library.' ); return; }
			var gone = {};
			$.each( resp.data.removed || [], function ( i, u ) { gone[ u ] = true; } );
			$( '#ckBody .ck-li' ).each( function () { if ( gone[ $( this ).attr( 'data-uuid' ) ] ) $( this ).remove(); } );
			if ( $( '#ckDetail .ck-dt' ).length && ! $( '#ckBody .ck-li.is-on' ).length ) $( '#ckDetail' ).html( '' );
			if ( window.ckUpdateCards ) window.ckUpdateCards();
		} )
		.fail( function () { alert( 'Request failed.' ); } )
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


/* ---- check one reference's link ---- */
( function ( $ ) {
	$( document ).on( 'click', '.ck-check-one', function () {
		var $btn = $( this ), uuid = $btn.data( 'uuid' );
		if ( ! uuid ) { return; }
		$btn.prop( 'disabled', true ).text( 'Checking…' );
		$.post( citekitAjax.ajax_url, { action: 'citekit_check_links_batch', nonce: citekitAjax.nonce, uuid: uuid } )
			.done( function ( resp ) {
				if ( resp && resp.success ) {
					var status = resp.data.status;
					var $row   = $( '#ckBody .ck-li[data-uuid="' + uuid + '"]' );
					var $cell  = $row.find( '.ck-status-cell' );
					var pc     = parseInt( $row.attr( 'data-posts' ) || '0', 10 );
					if ( status === 'live' ) {
						$cell.html( '<span class="ck-sc"><i class="ck-dot ck-dot--ok"></i>' + ( pc ? pc + ( pc === 1 ? ' post' : ' posts' ) : 'Link live' ) + '</span>' );
						$row.attr( 'data-status', 'live' ).attr( 'data-link', 'live' );
						$btn.text( 'Link resolves' );
					} else {
						$cell.html( '<span class="ck-sc"><i class="ck-dot ck-dot--warn"></i>Link dead</span>' );
						$row.attr( 'data-status', 'broken' ).attr( 'data-link', status === 'blocked' ? 'blocked' : 'broken' );
						$btn.text( 'Link does not resolve' );
					}
					if ( resp.data.checked_at ) {
						var d = new Date( String( resp.data.checked_at ).replace( ' ', 'T' ) );
						$( '#ck-last-checked' ).text( 'Checked ' + d.toLocaleDateString( 'en-US', { month: 'short', day: 'numeric', year: 'numeric' } ) ).show();
					}
					if ( window.ckUpdateCards ) window.ckUpdateCards();
				} else {
					$btn.text( 'Check failed' );
				}
			} )
			.fail( function () { $btn.text( 'Check failed' ); } )
			.always( function () { setTimeout( function () { $btn.prop( 'disabled', false ).text( 'Check this link' ); }, 2600 ); } );
	} );
} )( jQuery );
