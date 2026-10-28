/* CiteKit → Modules: keeps switches consistent with what each module needs, and says what switching one off affects. */
( function () {
	var data = window.citekitModulesData || {};
	var list = document.querySelector( '.ck-mod-list' );
	if ( ! list ) return;

	function row( id ) { return list.querySelector( '.ck-mod[data-module="' + id + '"]' ); }
	function box( id ) { var r = row( id ); return r ? r.querySelector( 'input[type=checkbox]' ) : null; }

	function paint( id ) {
		var r = row( id ), b = box( id );
		if ( ! r || ! b ) return;
		r.classList.toggle( 'is-on', b.checked );
		var s = r.querySelector( '.ck-mod-state' );
		if ( s ) s.textContent = b.checked ? s.getAttribute( 'data-on' ) : s.getAttribute( 'data-off' );
	}

	function say( id, text ) {
		var p = row( id ) && row( id ).querySelector( '.ck-mod-impact' );
		if ( ! p ) return;
		p.textContent = text || '';
		p.hidden = ! text;
	}

	function dependents( id ) {
		var out = [];
		Object.keys( data.requires || {} ).forEach( function ( k ) {
			if ( ( data.requires[ k ] || [] ).indexOf( id ) !== -1 ) out.push( k );
		} );
		return out;
	}

	function impact( id ) {
		var body = new FormData();
		body.append( 'action', 'citekit_module_impact' );
		body.append( 'nonce', data.nonce );
		body.append( 'module', id );
		fetch( data.ajax, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( d ) {
				var b = box( id );
				if ( ! d || ! d.success || ! b || b.checked ) return;
				var n = d.data.posts || 0;
				if ( ! n ) return;
				say( id, ( n === 1 ? '1 published post uses ' : n + ' published posts use ' ) + data.names[ id ] + '. ' +
					( n === 1 ? 'It keeps showing as it is.' : 'They keep showing as they are.' ) +
					' To change that content in the editor, switch this back on.' );
			} )
			.catch( function () {} );
	}

	list.addEventListener( 'change', function ( e ) {
		var b = e.target;
		if ( ! b.matches( 'input[type=checkbox]' ) ) return;
		var id = b.value;
		say( id, '' );

		if ( b.checked ) {
			( data.requires[ id ] || [] ).forEach( function ( need ) {
				var nb = box( need );
				if ( nb && ! nb.checked ) {
					nb.checked = true; paint( need ); say( need, '' );
					say( id, 'Also switches on ' + data.names[ need ] + ', which it needs.' );
				}
			} );
		} else {
			dependents( id ).forEach( function ( dep ) {
				var db = box( dep );
				if ( db && db.checked && ! db.disabled ) {
					db.checked = false; paint( dep );
					say( dep, 'Switched off with ' + data.names[ id ] + ', which it needs.' );
				}
			} );
			impact( id );
		}
		paint( id );
	} );
} )();
