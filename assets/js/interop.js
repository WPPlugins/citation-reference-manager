
( function () {
	'use strict';

	function cfg() { return window.citekitInterop || {}; }

	function exportFormat( fmt ) {
		var c = cfg();
		var url = c.ajax_url + '?action=citekit_export&format=' + encodeURIComponent( fmt ) +
			'&nonce=' + encodeURIComponent( c.nonce );
		window.location.href = url;
	}

	var DRAWER = null;

	function buildImport() {
		if ( DRAWER ) return;

		var scrim = document.createElement( 'div' );
		scrim.className = 'ck-as-scrim';
		scrim.addEventListener( 'click', closeImport );

		var wrap = document.createElement( 'aside' );
		wrap.className = 'ck-as-drawer';
		wrap.setAttribute( 'role', 'dialog' );
		wrap.setAttribute( 'aria-label', 'Import references' );

		var FORMATS = [
			[ 'auto', 'Auto-detect' ],
			[ 'bibtex', 'BibTeX' ],
			[ 'ris', 'RIS' ],
			[ 'csljson', 'CSL-JSON' ],
			[ 'cite', '[cite] shortcodes' ]
		];
		var chips = FORMATS.map( function ( f ) {
			return '<button type="button" class="ck-imp-chip' + ( f[0] === 'auto' ? ' on' : '' ) + '" data-imp-fmt="' + f[0] + '" aria-pressed="' + ( f[0] === 'auto' ? 'true' : 'false' ) + '">' + f[1] + '</button>';
		} ).join( '' );

		wrap.innerHTML =
			'<div class="ck-as-head ck-imp-head">' +
				'<div class="ck-imp-head-txt">' +
					'<div class="ck-as-title ck-imp-title">' +
						'<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 3v9M6.5 8.5 10 12l3.5-3.5"/><path d="M3.5 13v2.5a1 1 0 0 0 1 1h11a1 1 0 0 0 1-1V13"/></svg>' +
						'Import references' +
					'</div>' +
					'<p class="ck-imp-sub">Bring in a library from another reference manager, or paste <code>[cite]</code> shortcodes that carry their details.</p>' +
				'</div>' +
				'<button type="button" class="ck-as-x-btn" data-imp="close" aria-label="Close">✕</button>' +
			'</div>' +
			'<div class="ck-as-body ck-imp-body">' +
				'<div class="ck-imp-sec">' +
					'<div class="ck-imp-lbl" id="ck-imp-fmt-lbl">Format</div>' +
					'<div class="ck-imp-chips" role="group" aria-labelledby="ck-imp-fmt-lbl">' + chips + '</div>' +
					'<input type="hidden" data-imp="format" value="auto">' +
					'<p class="ck-imp-hint" data-imp="cite-hint" hidden>Paste one or more <code>[cite]</code> shortcodes with their source details. New sources are added, sources already in your library are skipped, and any that need fixing are listed. <a href="https://citekit.com/wordpress-shortcode-reference-sheet/" target="_blank" rel="noopener">Supported attributes</a></p>' +
				'</div>' +
				'<div class="ck-imp-sec">' +
					'<label class="ck-imp-drop" data-imp="drop">' +
						'<input type="file" class="ck-imp-file" data-imp="file" accept=".bib,.ris,.json,.txt,text/plain,application/json">' +
						'<span class="ck-imp-drop-ico" aria-hidden="true"><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M5.5 2.5h6l3.5 3.5v11.5h-9.5z"/><path d="M11.5 2.5V6H15"/><path d="M10 15V9.5M7.8 11.6 10 9.4l2.2 2.2"/></svg></span>' +
						'<span class="ck-imp-drop-txt">' +
							'<span><strong data-imp="filename">Choose a file</strong> or drop it here</span>' +
							'<span class="ck-imp-drop-types">BibTeX (.bib), RIS (.ris) or CSL-JSON (.json)</span>' +
						'</span>' +
					'</label>' +
				'</div>' +
				'<div class="ck-imp-or"><span>or paste</span></div>' +
				'<div class="ck-imp-sec">' +
					'<textarea class="ck-as-inp ck-imp-text" data-imp="text" rows="12" aria-label="References to import" placeholder="@article{walker2009, …}\n\nTY  - JOUR …\n\n[cite id=&quot;walker-2009&quot; type=&quot;journal&quot; author=&quot;Walker, Matthew P.&quot; title=&quot;…&quot; container=&quot;…&quot; year=&quot;2009&quot;]"></textarea>' +
				'</div>' +
				'<div class="ck-as-status ck-imp-status" data-imp="status" role="status" aria-live="polite"></div>' +
			'</div>' +
			'<div class="ck-as-foot">' +
				'<button type="button" class="ck-as-btn ck-as-btn-ghost" data-imp="close" data-imp-cancel>Cancel</button>' +
				'<button type="button" class="ck-as-btn ck-as-btn-primary ck-imp-run" data-imp="run">Import</button>' +
			'</div>';

		document.body.appendChild( scrim );
		document.body.appendChild( wrap );
		DRAWER = { scrim: scrim, wrap: wrap };

		wrap.addEventListener( 'click', function ( e ) {
			if ( e.target.closest( '[data-imp="close"]' ) ) { closeImport(); return; }
			if ( e.target.closest( '[data-imp="run"]' ) ) { runImport(); return; }
			if ( e.target.closest( '[data-imp="copy"]' ) ) { copyReport(); return; }
			var chip = e.target.closest( '[data-imp-fmt]' );
			if ( chip ) setFormat( chip.getAttribute( 'data-imp-fmt' ) );
		} );

		function readFile( f ) {
			if ( ! f ) return;
			var reader = new FileReader();
			reader.onload = function () {
				wrap.querySelector( '[data-imp="text"]' ).value = String( reader.result || '' );
				var ext = ( f.name.split( '.' ).pop() || '' ).toLowerCase();
				var map = { bib: 'bibtex', ris: 'ris', json: 'csljson' };
				setFormat( map[ ext ] || 'auto' );
				wrap.querySelector( '[data-imp="filename"]' ).textContent = f.name;
				wrap.querySelector( '[data-imp="drop"]' ).classList.add( 'has-file' );
			};
			reader.readAsText( f );
		}
		wrap.querySelector( '[data-imp="file"]' ).addEventListener( 'change', function ( e ) {
			readFile( e.target.files && e.target.files[0] );
		} );
		var drop = wrap.querySelector( '[data-imp="drop"]' );
		[ 'dragenter', 'dragover' ].forEach( function ( t ) {
			drop.addEventListener( t, function ( e ) { e.preventDefault(); drop.classList.add( 'is-over' ); } );
		} );
		[ 'dragleave', 'drop' ].forEach( function ( t ) {
			drop.addEventListener( t, function ( e ) { e.preventDefault(); drop.classList.remove( 'is-over' ); } );
		} );
		drop.addEventListener( 'drop', function ( e ) {
			readFile( e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0] );
		} );
		document.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Escape' && wrap.classList.contains( 'open' ) ) closeImport();
		} );
	}

	function setFormat( v ) {
		if ( ! DRAWER ) return;
		DRAWER.wrap.querySelector( '[data-imp="format"]' ).value = v;
		DRAWER.wrap.querySelectorAll( '[data-imp-fmt]' ).forEach( function ( c ) {
			var on = c.getAttribute( 'data-imp-fmt' ) === v;
			c.classList.toggle( 'on', on );
			c.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
		} );
		DRAWER.wrap.querySelector( '[data-imp="cite-hint"]' ).hidden = v !== 'cite';
	}

	var ADDED = false;   // Something was imported since the drawer opened; the Library reloads on close.
	var REPORT = '';

	function copyReport() {
		var btn = DRAWER.wrap.querySelector( '[data-imp="copy"]' );
		var done = function () { if ( btn ) { btn.textContent = 'Copied'; setTimeout( function () { btn.textContent = 'Copy list'; }, 1500 ); } };
		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			navigator.clipboard.writeText( REPORT ).then( done, function () {} );
		} else {
			var t = document.createElement( 'textarea' ); t.value = REPORT; document.body.appendChild( t ); t.select();
			try { document.execCommand( 'copy' ); done(); } catch ( err ) {}
			t.remove();
		}
	}

	function el( tag, cls, text ) {
		var n = document.createElement( tag );
		if ( cls ) n.className = cls;
		if ( text != null ) n.textContent = text;
		return n;
	}

	function showResult( d, isCite ) {
		var s = DRAWER.wrap.querySelector( '[data-imp="status"]' );
		var problems = Array.isArray( d.problems ) ? d.problems : [];
		s.textContent = '';
		s.style.whiteSpace = '';
		s.className = 'ck-as-status ck-imp-status show' + ( problems.length ? ' is-err' : '' );

		var parts = [ d.imported + ' reference' + ( d.imported === 1 ? '' : 's' ) + ' added' ];
		if ( d.duplicates ) parts.push( d.duplicates + ' already in your library' );
		if ( d.skipped ) parts.push( d.skipped + ' skipped with no title or author' );
		if ( problems.length ) parts.push( problems.length + ' not added' );
		s.appendChild( el( 'p', 'ck-imp-sum', parts.join( ' \u00b7 ' ) + '.' ) );
		if ( d.capped ) s.appendChild( el( 'p', 'ck-imp-note', 'The free limit was reached before the import finished.' ) );

		if ( problems.length ) {
			var head = el( 'div', 'ck-imp-prob-head' );
			head.appendChild( el( 'span', '', 'Fix these and import them again:' ) );
			var copy = el( 'button', 'ck-imp-copy', 'Copy list' );
			copy.type = 'button'; copy.setAttribute( 'data-imp', 'copy' );
			head.appendChild( copy );
			s.appendChild( head );
			var ul = el( 'ul', 'ck-imp-probs' );
			problems.forEach( function ( p ) { ul.appendChild( el( 'li', '', p ) ); } );
			s.appendChild( ul );
			REPORT = problems.join( '\n' );
		}
		if ( isCite && d.imported > 0 ) {
			s.appendChild( el( 'p', 'ck-imp-note', 'Check the new references against their original sources. CiteKit checks the format of each shortcode, not whether the details are correct.' ) );
		}
		if ( d.imported > 0 && ( problems.length || isCite ) ) {
			s.appendChild( el( 'p', 'ck-imp-note', 'The Library updates when you close this panel.' ) );
		}
	}

	function impStatus( msg, isErr ) {
		var s = DRAWER.wrap.querySelector( '[data-imp="status"]' );
		s.textContent = msg || '';
		s.className = 'ck-as-status ck-imp-status' + ( isErr ? ' is-err' : '' ) + ( msg ? ' show' : '' );
		s.style.whiteSpace = 'pre-line';
		if ( isErr && msg && window.CiteKitAIHelp ) window.CiteKitAIHelp.append( s, 'import', msg );
	}

	function openImport() {
		buildImport();
		DRAWER.wrap.querySelector( '[data-imp="text"]' ).value = '';
		DRAWER.wrap.querySelector( '[data-imp="file"]' ).value = '';
		setFormat( 'auto' );
		DRAWER.wrap.querySelector( '[data-imp="filename"]' ).textContent = 'Choose a file';
		DRAWER.wrap.querySelector( '[data-imp="drop"]' ).classList.remove( 'has-file' );
		impStatus( '' );
		DRAWER.wrap.querySelector( '[data-imp-cancel]' ).textContent = 'Cancel';
		DRAWER.scrim.classList.add( 'open' );
		DRAWER.wrap.classList.add( 'open' );
	}

	function closeImport() {
		if ( ! DRAWER ) return;
		if ( ADDED ) { location.reload(); return; }
		DRAWER.scrim.classList.remove( 'open' );
		DRAWER.wrap.classList.remove( 'open' );
	}

	function runImport() {
		var text = DRAWER.wrap.querySelector( '[data-imp="text"]' ).value.trim();
		var fmt  = DRAWER.wrap.querySelector( '[data-imp="format"]' ).value;
		if ( ! text ) { impStatus( 'Paste some references or choose a file first.', true ); return; }

		impStatus( 'Importing\u2026' );
		var runBtn = DRAWER.wrap.querySelector( '[data-imp="run"]' );
		runBtn.disabled = true;

		var body = new URLSearchParams();
		body.set( 'action', 'citekit_import' );
		body.set( 'nonce', cfg().nonce || '' );
		body.set( 'format', fmt );
		body.set( 'data', text );

		window.fetch( cfg().ajax_url, {
			method: 'POST', credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: body.toString()
		} ).then( function ( r ) { return r.json(); } ).then( function ( j ) {
			runBtn.disabled = false;
			if ( ! j || ! j.success ) {
				impStatus( ( j && j.data && j.data.message ) || 'Import failed.', true );
				return;
			}
			var d = j.data || {};
			d.imported = d.imported || 0;
			var isCite = d.format === 'cite';
			var problems = Array.isArray( d.problems ) ? d.problems : [];
			showResult( d, isCite );
			if ( d.imported > 0 ) {
				ADDED = true;
				DRAWER.wrap.querySelector( '[data-imp-cancel]' ).textContent = 'Close';
				if ( ! problems.length && ! isCite ) setTimeout( function () { location.reload(); }, 1200 );
			}
		} ).catch( function () {
			runBtn.disabled = false;
			impStatus( 'Import failed \u2014 network error.', true );
		} );
	}

	document.addEventListener( 'click', function ( e ) {
		var ex = e.target.closest( '[data-ck-export]' );
		if ( ex ) {
			e.preventDefault();
			exportFormat( ex.getAttribute( 'data-ck-export' ) );
			var menu = ex.closest( '.ck-export-menu' );
			if ( menu ) menu.removeAttribute( 'open' );
			return;
		}
		if ( e.target.closest( '#ck-import-open' ) ) { e.preventDefault(); openImport(); return; }
	} );
} )();
