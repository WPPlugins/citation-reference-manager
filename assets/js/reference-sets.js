( function () {
	'use strict';
	var cfg = window.citekitRefSets || {};

	// Copy a shortcode.
	document.addEventListener( 'click', function ( e ) {
		var b = e.target.closest( '.ck-copy' );
		if ( b ) {
			var text = b.getAttribute( 'data-copy' ) || '';
			var done = function () {
				b.classList.add( 'is-done' );
				var lbl = b.getAttribute( 'aria-label' );
				b.setAttribute( 'aria-label', 'Copied' );
				setTimeout( function () { b.classList.remove( 'is-done' ); b.setAttribute( 'aria-label', lbl ); }, 1500 );
			};
			if ( navigator.clipboard && navigator.clipboard.writeText ) navigator.clipboard.writeText( text ).then( done, function () {} );
			return;
		}
		var d = e.target.closest( '[data-confirm]' );
		if ( d && ! window.confirm( d.getAttribute( 'data-confirm' ) ) ) e.preventDefault();
	} );

	var list = document.querySelector( '[data-set-refs]' );
	if ( ! list ) return;

	var results = document.querySelector( '[data-set-results]' );
	var search  = document.querySelector( '[data-set-search]' );
	var sortSel = document.querySelector( '[data-set-sort]' );
	var tagSel  = document.querySelector( '[data-set-tag]' );
	var tpl     = document.querySelector( '[data-set-row-tpl]' );
	var countEl = document.querySelector( '[data-set-count]' );
	var emptyEl = document.querySelector( '[data-set-empty]' );
	var noteEl  = document.querySelector( '[data-order-note]' );
	var last    = [];

	function ids() {
		return Array.prototype.map.call( list.querySelectorAll( '.ck-set-ref' ), function ( li ) { return li.getAttribute( 'data-id' ); } );
	}
	function custom() { return ! sortSel || sortSel.value === 'custom'; }

	function refresh() {
		var n = list.children.length;
		if ( countEl ) countEl.textContent = n;
		if ( emptyEl ) emptyEl.hidden = n > 0;
		list.classList.toggle( 'is-sorted', ! custom() );
		Array.prototype.forEach.call( list.children, function ( li ) { li.setAttribute( 'draggable', custom() ? 'true' : 'false' ); } );
		if ( noteEl ) {
			noteEl.hidden = custom() || n < 2;
			var name = noteEl.querySelector( '[data-order-name]' );
			if ( name && sortSel ) name.textContent = sortSel.options[ sortSel.selectedIndex ].text;
		}
		paint( last );
	}

	function meta( it ) { return [ it.author, it.year, it.type ].filter( Boolean ).join( ' · ' ); }

	function addRow( it ) {
		var li = tpl.content.firstElementChild.cloneNode( true );
		li.setAttribute( 'data-id', it.id );
		li.querySelector( 'input' ).value = it.id;
		li.querySelector( '[data-f="title"]' ).textContent = it.title || 'Untitled reference';
		li.querySelector( '[data-f="meta"]' ).textContent = meta( it );
		li.querySelector( '[data-f="id"]' ).textContent = it.id;
		list.appendChild( li );
		refresh();
	}

	function paint( items ) {
		last = items || [];
		var have = {};
		ids().forEach( function ( id ) { have[ id ] = true; } );
		results.textContent = '';
		if ( ! last.length ) {
			var none = document.createElement( 'li' );
			none.className = 'ck-set-noresult';
			none.textContent = ( search.value.trim() || ( tagSel && tagSel.value ) ) ? 'Nothing in your library matches that.' : 'Your library has no references yet.';
			results.appendChild( none );
			return;
		}
		var missing = last.filter( function ( it ) { return ! have[ it.id ]; } );
		if ( tagSel && tagSel.value && missing.length > 1 ) {
			var all = document.createElement( 'li' );
			all.className = 'ck-set-result ck-set-addall';
			var lbl = document.createElement( 'span' );
			lbl.className = 'ck-set-ref__title';
			lbl.textContent = missing.length + ' references tagged ' + tagSel.options[ tagSel.selectedIndex ].text + ' aren’t in this set';
			var ab = document.createElement( 'button' );
			ab.type = 'button';
			ab.className = 'ck-button ck-button--small ck-button--primary';
			ab.textContent = 'Add all ' + missing.length;
			ab.addEventListener( 'click', function () { missing.forEach( function ( it ) { addRow( it ); } ); } );
			all.appendChild( lbl ); all.appendChild( ab );
			results.appendChild( all );
		}
		last.forEach( function ( it ) {
			var li = document.createElement( 'li' );
			li.className = 'ck-set-result';
			var txt = document.createElement( 'span' );
			txt.className = 'ck-set-ref__text';
			var t = document.createElement( 'span' );
			t.className = 'ck-set-ref__title';
			t.textContent = it.title || 'Untitled reference';
			var m = document.createElement( 'span' );
			m.className = 'ck-set-ref__meta';
			m.textContent = meta( it ) + ( it.doi ? ' · ' + it.doi : '' );
			var code = document.createElement( 'code' );
			code.textContent = it.id;
			m.appendChild( document.createTextNode( ' ' ) );
			m.appendChild( code );
			txt.appendChild( t ); txt.appendChild( m );
			var b = document.createElement( 'button' );
			b.type = 'button';
			b.className = 'ck-button ck-button--small';
			if ( have[ it.id ] ) {
				b.disabled = true;
				b.textContent = 'Added';
			} else {
				b.textContent = 'Add';
				b.setAttribute( 'aria-label', 'Add ' + ( it.title || it.id ) + ' to the set' );
				b.addEventListener( 'click', function () { addRow( it ); } );
			}
			li.appendChild( txt ); li.appendChild( b );
			results.appendChild( li );
		} );
	}

	var timer = null, seq = 0;
	function find() {
		var my = ++seq;
		var body = new URLSearchParams();
		body.set( 'action', 'citekit_refset_search' );
		body.set( 'nonce', cfg.nonce || '' );
		body.set( 'q', search.value.trim() );
		if ( tagSel ) body.set( 'tag', tagSel.value );
		window.fetch( cfg.ajax, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: body.toString() } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( j ) { if ( my === seq && j && j.success ) paint( j.data.items || [] ); } )
			.catch( function () {} );
	}
	search.addEventListener( 'input', function () { clearTimeout( timer ); timer = setTimeout( find, 220 ); } );
	search.addEventListener( 'keydown', function ( e ) { if ( e.key === 'Enter' ) { e.preventDefault(); clearTimeout( timer ); find(); } } );

	list.addEventListener( 'click', function ( e ) {
		var li = e.target.closest( '.ck-set-ref' );
		if ( ! li ) return;
		if ( e.target.closest( '[data-remove]' ) ) { li.remove(); refresh(); return; }
		var mv = e.target.closest( '[data-move]' );
		if ( mv ) {
			var btn = mv.getAttribute( 'data-move' );
			if ( btn === 'up' && li.previousElementSibling ) list.insertBefore( li, li.previousElementSibling );
			if ( btn === 'down' && li.nextElementSibling ) list.insertBefore( li.nextElementSibling, li );
			mv.focus();
		}
	} );

	var dragging = null;
	list.addEventListener( 'dragstart', function ( e ) {
		var li = e.target.closest( '.ck-set-ref' );
		if ( ! li || ! custom() ) { e.preventDefault(); return; }
		dragging = li;
		li.classList.add( 'is-dragging' );
		e.dataTransfer.effectAllowed = 'move';
		try { e.dataTransfer.setData( 'text/plain', li.getAttribute( 'data-id' ) ); } catch ( err ) {}
	} );
	list.addEventListener( 'dragover', function ( e ) {
		if ( ! dragging ) return;
		e.preventDefault();
		var over = e.target.closest( '.ck-set-ref' );
		if ( ! over || over === dragging ) return;
		var r = over.getBoundingClientRect();
		list.insertBefore( dragging, ( e.clientY - r.top ) > r.height / 2 ? over.nextElementSibling : over );
	} );
	list.addEventListener( 'dragend', function () {
		if ( dragging ) dragging.classList.remove( 'is-dragging' );
		dragging = null;
	} );

	if ( sortSel ) sortSel.addEventListener( 'change', refresh );
	if ( tagSel ) tagSel.addEventListener( 'change', find );
	refresh();
	find();
} )();
