/* CiteBox: edit the sources cited in a post, below the editor.
 *
 * Only what is changed is sent: one hidden field holds { id: { field: value } } for the
 * fields that differ from what the page loaded with, so untouched details are never
 * written back over newer ones. */
( function () {
	'use strict';

	var ID_RE = /^[A-Za-z0-9][A-Za-z0-9._:-]{0,149}$/;
	var MSG = {
		format: 'Use letters, numbers, dots, dashes, underscores or colons, starting with a letter or number.',
		taken: 'Another source already uses this ID.',
		renames: 'Saving renames this source in every post that cites it.'
	};

	( function () {
		var h = document.querySelector( '#citekit_citations .ck-citebox-changes' );
		if ( ! h ) return;
		[ 'format', 'taken', 'renames' ].forEach( function ( k ) { var v = h.getAttribute( 'data-msg-' + k ); if ( v ) MSG[ k ] = v; } );
	} )();

	function norm( v ) { return String( v == null ? '' : v ).replace( /\r\n?/g, '\n' ); }
	function box() { return document.getElementById( 'citekit_citations' ); }
	function hidden() { var r = box(); return r && r.querySelector( '.ck-citebox-changes' ); }

	function collect() {
		var root = box();
		if ( ! root ) return;
		var out = {};
		root.querySelectorAll( '.ck-cb-item' ).forEach( function ( item ) {
			var uuid = item.getAttribute( 'data-uuid' );
			var edited = false;
			item.querySelectorAll( '[data-ck-field]' ).forEach( function ( el ) {
				var f = el.closest( '.ck-f' );
				var changed = ! el.disabled && ! el.readOnly && norm( el.value ) !== norm( el.getAttribute( 'data-orig' ) );
				if ( f ) f.classList.toggle( 'is-changed', changed );
				if ( ! changed ) return;
				edited = true;
				var name = el.getAttribute( 'data-ck-field' );
				if ( name === 'id' && el.getAttribute( 'data-invalid' ) ) return;
				out[ uuid ] = out[ uuid ] || {};
				out[ uuid ][ name ] = name === 'id' ? el.value.trim() : norm( el.value );
			} );
			item.classList.toggle( 'is-edited', edited );
		} );
		var h = hidden();
		if ( h ) h.value = Object.keys( out ).length ? JSON.stringify( out ) : '';
	}

	function setOpen( item, open ) {
		item.classList.toggle( 'is-open', open );
		var btn = item.querySelector( '.ck-cb-toggle' );
		btn.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		btn.querySelector( 'span' ).textContent = btn.getAttribute( open ? 'data-open' : 'data-closed' );
	}

	function applyType( item, type ) {
		item.setAttribute( 'data-type', type );
		item.querySelectorAll( '.ck-f[data-used-in]' ).forEach( function ( f ) {
			var input = f.querySelector( 'input[type="text"], textarea' );
			var filled = input && norm( input.value ).trim() !== '';
			var used = ( f.getAttribute( 'data-used-in' ) || '' ).split( ',' ).indexOf( type ) !== -1;
			if ( used || filled ) f.removeAttribute( 'hidden' ); else f.setAttribute( 'hidden', '' );
			var labels = {};
			try { labels = JSON.parse( f.getAttribute( 'data-labels' ) || '{}' ); } catch ( e ) {}
			var label = f.querySelector( 'label' );
			if ( label ) label.textContent = labels[ type ] || f.getAttribute( 'data-label' ) || label.textContent;
		} );
		item.querySelectorAll( '.ck-cb-section' ).forEach( function ( s ) {
			var any = s.querySelector( '.ck-f:not([hidden])' );
			if ( any ) s.removeAttribute( 'hidden' ); else s.setAttribute( 'hidden', '' );
		} );
	}

	var idTimer = null;
	function checkId( el ) {
		var item = el.closest( '.ck-cb-item' );
		var msg = el.parentNode.querySelector( '.ck-id-msg' );
		var chip = item.querySelector( '[data-id-chip]' );
		var orig = el.getAttribute( 'data-orig' );
		var v = el.value.trim();
		var show = function ( text, bad ) {
			msg.textContent = text || '';
			msg.hidden = ! text;
			msg.classList.toggle( 'is-bad', !! bad );
			if ( bad ) el.setAttribute( 'data-invalid', '1' ); else el.removeAttribute( 'data-invalid' );
			el.setAttribute( 'aria-invalid', bad ? 'true' : 'false' );
			collect();
		};
		chip.textContent = v || orig;
		clearTimeout( idTimer );
		if ( v === orig ) return show( '', false );
		if ( ! ID_RE.test( v ) ) return show( MSG.format, true );
		if ( v.toLowerCase() === orig.toLowerCase() ) return show( MSG.renames, false );
		show( MSG.renames, false );
		var h = hidden();
		idTimer = setTimeout( function () {
			var body = new URLSearchParams( { action: 'citekit_check_citation_id', nonce: h.getAttribute( 'data-nonce' ), id: v, current: orig } );
			fetch( h.getAttribute( 'data-ajax' ), { method: 'POST', credentials: 'same-origin', body: body } )
				.then( function ( r ) { return r.json(); } )
				.then( function ( r ) {
					if ( el.value.trim() !== v || ! r || ! r.success ) return;
					var st = r.data && r.data.status;
					if ( st === 'taken' ) show( MSG.taken, true );
					else if ( st === 'format' ) show( MSG.format, true );
					else show( MSG.renames, false );
				} )
				.catch( function () {} );
		}, 300 );
	}

	document.addEventListener( 'click', function ( e ) {
		var root = box();
		if ( ! root || ! root.contains( e.target ) ) return;

		var seg = e.target.closest( '.ck-seg button' );
		if ( seg ) {
			e.preventDefault();
			if ( seg.disabled ) return;
			var group = seg.parentNode;
			var input = group.previousElementSibling;
			group.querySelectorAll( 'button' ).forEach( function ( b ) { b.setAttribute( 'aria-pressed', b === seg ? 'true' : 'false' ); } );
			input.value = seg.getAttribute( 'data-value' );
			collect();
			return;
		}

		var row = e.target.closest( '.ck-cb-row' );
		if ( row ) {
			e.preventDefault();
			var item = row.closest( '.ck-cb-item' );
			setOpen( item, ! item.classList.contains( 'is-open' ) );
		}
	} );

	function onEdit( e ) {
		var root = box();
		if ( ! root || ! root.contains( e.target ) ) return;
		if ( e.target.matches( '.ck-source-type' ) ) applyType( e.target.closest( '.ck-cb-item' ), e.target.value );
		if ( e.target.matches( '[data-ck-field="id"]' ) ) return checkId( e.target );
		collect();
	}
	document.addEventListener( 'input', onEdit );
	document.addEventListener( 'change', onEdit );

	// Enter in a CiteBox field shouldn't submit the whole post.
	document.addEventListener( 'keydown', function ( e ) {
		var root = box();
		if ( e.key === 'Enter' && root && root.contains( e.target ) && e.target.tagName === 'INPUT' ) e.preventDefault();
	} );

	document.addEventListener( 'submit', function ( e ) {
		if ( e.target && e.target.id === 'post' ) collect();
	}, true );

	// Block editor: the box saves after the post. A renamed ID is rewritten in the saved post,
	// so the editor reloads to pick it up; otherwise what's on screen is now the saved state.
	if ( window.wp && wp.data && wp.data.select && wp.data.subscribe ) {
		var was = false, renamed = false;
		wp.data.subscribe( function () {
			var ed = wp.data.select( 'core/edit-post' );
			if ( ! ed || typeof ed.isSavingMetaBoxes !== 'function' ) return;
			var now = ed.isSavingMetaBoxes();
			if ( now && ! was ) {
				var h = hidden();
				renamed = !! ( h && h.value && /"id":/.test( h.value ) );
			}
			if ( was && ! now ) {
				if ( renamed ) { window.location.reload(); return; }
				var root = box();
				if ( root ) {
					root.querySelectorAll( '[data-ck-field]' ).forEach( function ( el ) { el.setAttribute( 'data-orig', el.value ); } );
					collect();
				}
			}
			was = now;
		} );
	}
} )();
