/**
 * CiteKit – Reference Library page JS
 *
 * Depends on: jquery
 * Localised via: citekitAjax  (ajax_url, nonce, nonce_box, post_id)
 */
(function ( $ ) {

	// ── INSTRUCTIONS ACCORDION ───────────────────────────────────────────────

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

	// ── SEARCH & FILTER ──────────────────────────────────────────────────────

	function applyFilters() {
		var q       = $( '#ckSearch' ).val().toLowerCase();
		var status  = $( '#ckFilterStatus' ).val().toLowerCase();
		var visible = 0;

		$( '#ckBody tr' ).each( function () {
			var $row   = $( this );
			var text   = $row.text().toLowerCase();
			var rowSt  = ( $row.data( 'status' ) || '' ).toLowerCase();
			var matchQ = ! q || text.includes( q );
			var matchS = ! status || rowSt === status;

			if ( matchQ && matchS ) { $row.removeClass( 'ck-row-hidden' ); visible++; }
			else                    { $row.addClass( 'ck-row-hidden' ); }
		} );

		var total = $( '#ckBody tr' ).length;
		var $cnt  = $( '#ckFooterCount' );
		if ( ! q && ! status ) {
			$cnt.text( 'Showing ' + total + ' references' );
		} else {
			$cnt.text( visible + ' match' + ( visible !== 1 ? 'es' : '' ) + ' found' );
		}
	}

	$( '#ckSearch' ).on( 'input', applyFilters );
	$( '#ckFilterStatus' ).on( 'change', applyFilters );

	// ── SORT ─────────────────────────────────────────────────────────────────

	var sortDir = {};
	$( document ).on( 'click', '.ck-th-sort', function () {
		var col  = parseInt( $( this ).data( 'col' ), 10 );
		sortDir[ col ] = ! sortDir[ col ];
		var tbody = document.getElementById( 'ckBody' );
		var rows  = Array.from( tbody.querySelectorAll( 'tr' ) );
		rows.sort( function ( a, b ) {
			var aT = a.cells[ col ] ? a.cells[ col ].textContent.trim() : '';
			var bT = b.cells[ col ] ? b.cells[ col ].textContent.trim() : '';
			var aV = isNaN( aT ) ? aT.toLowerCase() : +aT;
			var bV = isNaN( bT ) ? bT.toLowerCase() : +bT;
			if ( aV < bV ) return sortDir[ col ] ? -1 :  1;
			if ( aV > bV ) return sortDir[ col ] ?  1 : -1;
			return 0;
		} );
		rows.forEach( function ( r ) { tbody.appendChild( r ); } );
	} );

	// ── MODAL HELPERS ────────────────────────────────────────────────────────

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

	// ── USED-IN MODAL ────────────────────────────────────────────────────────

	var currentModalUuid = '';

	$( document ).on( 'click', '.ck-used-in-btn', function () {
		currentModalUuid = $( this ).data( 'uuid' );
		openPostsModal( currentModalUuid, $( this ).closest( 'tr' ) );
	} );

	function openPostsModal( uuid, $tableRow ) {
		var title = $tableRow ? ( $tableRow.data( 'title' ) || '' ) : '';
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
				var badge = p.status !== 'publish' ? ' <span class="ck-post-status">' + esc( p.status ) + '</span>' : '';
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

	// ── DELETE REFERENCE ─────────────────────────────────────────────────────

	$( document ).on( 'click', '.ck-delete-btn', function () {
		var $btn  = $( this );
		var uuid  = $btn.data( 'uuid' );
		var $row  = $btn.closest( 'tr' );
		var title = $row.data( 'title' ) || uuid;
		if ( ! confirm( 'Delete "' + title + '" from the reference library?\n\nThis cannot be undone.' ) ) return;
		$btn.prop( 'disabled', true );
		$.post( citekitAjax.ajax_url, { action: 'citekit_delete_reference', nonce: citekitAjax.nonce, uuid: uuid } )
		.done( function ( resp ) {
			if ( resp.success ) {
				$row.fadeOut( 200, function () { $( this ).remove(); } );
				var total = $( '#ckBody tr:visible' ).length;
				$( '#ckFooterCount' ).text( 'Showing ' + total + ' references' );
			} else {
				alert( resp.data || 'Could not delete reference.' );
				$btn.prop( 'disabled', false );
			}
		} )
		.fail( function () { alert( 'Request failed.' ); $btn.prop( 'disabled', false ); } );
	} );

	// ── REMOVE FROM POST ─────────────────────────────────────────────────────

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
					$( '#ckBody tr[data-uuid="' + uuid + '"]' ).fadeOut( 200, function () { $( this ).remove(); } );
					var total = $( '#ckBody tr:visible' ).length;
					$( '#ckFooterCount' ).text( 'Showing ' + total + ' references' );
				}, 300 );
			} else {
				var remaining = $( '#ckPostsList .ck-post-row' ).length - 1;
				var $tableRow = $( '#ckBody tr[data-uuid="' + uuid + '"]' );
				if ( remaining > 0 ) {
					$tableRow.find( '.ck-used-in-btn' ).text( remaining + ' ' + ( remaining === 1 ? 'post' : 'posts' ) );
					$( '#ckPostsModalTitle' ).text( remaining + ' post' + ( remaining !== 1 ? 's' : '' ) + ' using this reference' );
				} else {
					$tableRow.find( 'td:nth-child(5)' ).html( '<span class="ck-used-none">—</span>' );
					$tableRow.find( '.ck-actions-cell' ).html(
						'<button class="ck-delete-btn" data-uuid="' + uuid + '" title="Delete reference">' +
						'<svg width="13" height="13" viewBox="0 0 16 16" fill="none"><path d="M2 4h12M5 4V2h6v2M6 7v5M10 7v5M3 4l1 9h8l1-9" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/></svg>' +
						'</button>'
					);
					closeOverlay( 'ckPostsOverlay' );
				}
			}
		} )
		.fail( function () { alert( 'Request failed.' ); $btn.prop( 'disabled', false ); } );
	} );

	// ── CHECK LINK HEALTH ────────────────────────────────────────────────────

	$( '#ck-check-links' ).on( 'click', function () {
		var $btn  = $( this );
		var queue = [];
		$( '#ckBody tr' ).each( function () {
			var uuid = $( this ).data( 'uuid' );
			var url  = $( this ).data( 'url' );
			if ( url ) queue.push( { uuid: uuid, url: url } );
		} );
		if ( ! queue.length ) return;
		$btn.prop( 'disabled', true );
		var total = queue.length, done = 0, lastDate = '';

		function updateBtn() {
			$btn.html(
				'<svg width="13" height="13" viewBox="0 0 24 24" fill="none" class="ck-spin"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2" stroke-dasharray="56" stroke-dashoffset="14"/></svg> Checking ' +
				done + '\u202f/\u202f' + total + '\u2026'
			);
		}
		updateBtn();

		function checkNext() {
			if ( ! queue.length ) {
				$btn.prop( 'disabled', false ).html(
					'<svg width="12" height="12" viewBox="0 0 16 16" fill="none"><circle cx="8" cy="8" r="6" stroke="currentColor" stroke-width="1.5"/><path d="M8 5v3l2 2" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg> Check link health'
				);
				if ( lastDate ) {
					var d = new Date( lastDate.replace( ' ', 'T' ) );
					$( '#ck-last-checked' ).text( 'Last checked ' + d.toLocaleDateString( 'en-US', { month: 'short', day: 'numeric', year: 'numeric' } ) ).show();
				}
				applyFilters();
				return;
			}
			var item = queue.shift();
			$.post( citekitAjax.ajax_url, { action: 'citekit_check_links_batch', nonce: citekitAjax.nonce, uuid: item.uuid, url: item.url } )
			.done( function ( resp ) {
				if ( resp.success ) {
					var uuid   = resp.data.uuid;
					var status = resp.data.status;
					lastDate   = resp.data.checked_at || lastDate;
					var $cell  = $( '.ck-status-cell[data-uuid="' + uuid + '"]' );
					var $row   = $cell.closest( 'tr' );
					if ( status === 'live' ) {
						$cell.html( '<span class="ck-badge ck-badge--live"><span class="ck-dot"></span>Live</span>' );
						$row.data( 'status', 'live' );
					} else {
						$cell.html( '<span class="ck-badge ck-badge--broken"><span class="ck-dot"></span>Broken</span>' );
						$row.data( 'status', 'broken' );
					}
				}
			} )
			.always( function () { done++; updateBtn(); setTimeout( checkNext, 150 ); } );
		}
		checkNext();
	} );

	// ── RECALCULATE COUNTS ───────────────────────────────────────────────────

	$( '#ck-recalculate' ).on( 'click', function () {
		var $btn = $( this );
		$btn.prop( 'disabled', true ).html(
			'<svg width="13" height="13" viewBox="0 0 24 24" fill="none" class="ck-spin"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2" stroke-dasharray="56" stroke-dashoffset="14"/></svg> Recalculating…'
		);

		$.post( citekitAjax.ajax_url, { action: 'citekit_recalculate_counts', nonce: citekitAjax.nonce } )
		.done( function ( resp ) {
			if ( ! resp.success ) { alert( 'Recalculation failed.' ); return; }

			var counts = resp.data.counts;

			// Update metric cards
			$( '#ck-metric-total'  ).text( resp.data.total );
			$( '#ck-metric-posts'  ).text( resp.data.posts_with_cites );
			$( '#ck-metric-unused' ).text( resp.data.unused );

			// Update each row's used-in cell and remove rows that are now orphaned
			$( '#ckBody tr' ).each( function () {
				var $row = $( this );
				var uuid = $row.data( 'uuid' );
				if ( uuid in counts ) {
					var n = counts[ uuid ];
					if ( n > 0 ) {
						$row.find( '.ck-used-in-btn' ).text( n + ' ' + ( n === 1 ? 'post' : 'posts' ) );
					} else {
						$row.find( 'td:nth-child(5)' ).html( '<span class="ck-used-none">—</span>' );
					}
				} else {
					// Row was pruned server-side (orphaned) — remove it from the table
					$row.fadeOut( 200, function () { $( this ).remove(); } );
				}
			} );

			var remaining = $( '#ckBody tr' ).length;
			$( '#ckFooterCount' ).text( 'Showing ' + remaining + ' references' );
		} )
		.fail( function () { alert( 'Request failed.' ); } )
		.always( function () {
			$btn.prop( 'disabled', false ).html(
				'<svg width="12" height="12" viewBox="0 0 16 16" fill="none"><path d="M13 3a6 6 0 0 0-10.4 3M3 13a6 6 0 0 0 10.4-3" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/><path d="M13 1v2H11M3 15v-2h2" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg> Recalculate counts'
			);
		} );
	} );

	// ── METABOX: REMOVE CITATION ─────────────────────────────────────────────

	$( document ).on( 'click', '.ck-remove', function () {
		if ( ! confirm( 'Remove this citation from the post?' ) ) return;
		var $btn   = $( this );
		var uuid   = $btn.data( 'uuid' );
		var postID = $( '#post_ID' ).val() || citekitAjax.post_id || 0;
		$btn.prop( 'disabled', true );
		$.post( citekitAjax.ajax_url, { action: 'citekit_remove_cite', nonce: citekitAjax.nonce_box, uuid: uuid, post_id: postID } )
		.done( function ( resp ) {
			if ( resp.success ) { $btn.closest( 'tr' ).fadeOut( 200, function () { $( this ).remove(); } ); }
			else                { alert( resp.data || 'Could not remove citation.' ); $btn.prop( 'disabled', false ); }
		} );
	} );

	// ── TOOLTIP HOVER (admin) ────────────────────────────────────────────────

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

	// ── UTILS ────────────────────────────────────────────────────────────────

	function esc( s ) { return $( '<div>' ).text( String( s || '' ) ).html(); }

})( jQuery );
