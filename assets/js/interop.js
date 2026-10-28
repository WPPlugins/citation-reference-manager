/**
 * CiteKit — reference import/export UI (library page).
 *
 * Export: the header's "Export" menu buttons stream a download straight from
 * admin-ajax (citekit_export). Import: a small drawer (reusing the add-source
 * drawer styles) takes pasted text or an uploaded .bib/.ris/.json file, posts
 * it to citekit_import, and reports how many references came in.
 */
( function () {
	'use strict';

	function cfg() { return window.citekitInterop || {}; }

	/* ── Export: stream a file from admin-ajax ─────────────────────── */
	function exportFormat( fmt ) {
		var c = cfg();
		var url = c.ajax_url + '?action=citekit_export&format=' + encodeURIComponent( fmt ) +
			'&nonce=' + encodeURIComponent( c.nonce );
		window.location.href = url;
	}

	/* ── Import drawer ─────────────────────────────────────────────── */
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

		wrap.innerHTML =
			'<div class="ck-as-head">' +
				'<div class="ck-as-title">Import references</div>' +
				'<button type="button" class="ck-as-x-btn" data-imp="close" aria-label="Close">\u2715</button>' +
			'</div>' +
			'<div class="ck-as-body">' +
				'<div class="ck-as-field">' +
					'<label>Format</label>' +
					'<select class="ck-as-inp" data-imp="format">' +
						'<option value="auto">Detect automatically</option>' +
						'<option value="bibtex">BibTeX</option>' +
						'<option value="ris">RIS</option>' +
						'<option value="csljson">CSL-JSON</option>' +
					'</select>' +
				'</div>' +
				'<div class="ck-as-field">' +
					'<label>Upload a file <span class="ck-as-opt">(.bib, .ris, .json)</span></label>' +
					'<input type="file" class="ck-as-inp" data-imp="file" accept=".bib,.ris,.json,.txt,text/plain,application/json">' +
				'</div>' +
				'<div class="ck-as-field">' +
					'<label>\u2026or paste it here</label>' +
					'<textarea class="ck-as-inp" data-imp="text" rows="10" placeholder="Paste BibTeX, RIS, or CSL-JSON\u2026"></textarea>' +
				'</div>' +
				'<div class="ck-as-status" data-imp="status"></div>' +
			'</div>' +
			'<div class="ck-as-foot">' +
				'<button type="button" class="ck-as-btn ck-as-btn-ghost" data-imp="close">Cancel</button>' +
				'<button type="button" class="ck-as-btn ck-as-btn-primary" data-imp="run">Import</button>' +
			'</div>';

		document.body.appendChild( scrim );
		document.body.appendChild( wrap );
		DRAWER = { scrim: scrim, wrap: wrap };

		wrap.addEventListener( 'click', function ( e ) {
			if ( e.target.closest( '[data-imp="close"]' ) ) { closeImport(); return; }
			if ( e.target.closest( '[data-imp="run"]' ) ) { runImport(); return; }
		} );
		// A chosen file pre-fills the textarea so the user can see/edit it.
		wrap.querySelector( '[data-imp="file"]' ).addEventListener( 'change', function ( e ) {
			var f = e.target.files && e.target.files[0];
			if ( ! f ) return;
			var reader = new FileReader();
			reader.onload = function () {
				wrap.querySelector( '[data-imp="text"]' ).value = String( reader.result || '' );
				var ext = ( f.name.split( '.' ).pop() || '' ).toLowerCase();
				var map = { bib: 'bibtex', ris: 'ris', json: 'csljson' };
				if ( map[ ext ] ) wrap.querySelector( '[data-imp="format"]' ).value = map[ ext ];
			};
			reader.readAsText( f );
		} );
		document.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Escape' && wrap.classList.contains( 'open' ) ) closeImport();
		} );
	}

	function impStatus( msg, isErr ) {
		var s = DRAWER.wrap.querySelector( '[data-imp="status"]' );
		s.textContent = msg || '';
		s.className = 'ck-as-status' + ( isErr ? ' is-err' : '' ) + ( msg ? ' show' : '' );
	}

	function openImport() {
		buildImport();
		DRAWER.wrap.querySelector( '[data-imp="text"]' ).value = '';
		DRAWER.wrap.querySelector( '[data-imp="file"]' ).value = '';
		DRAWER.wrap.querySelector( '[data-imp="format"]' ).value = 'auto';
		impStatus( '' );
		DRAWER.scrim.classList.add( 'open' );
		DRAWER.wrap.classList.add( 'open' );
	}

	function closeImport() {
		if ( ! DRAWER ) return;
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
			var msg = 'Imported ' + d.imported + ' reference' + ( d.imported === 1 ? '' : 's' ) +
				( d.skipped ? ', skipped ' + d.skipped : '' ) +
				( d.capped ? ' \u2014 free limit reached before finishing' : '' ) + '.';
			impStatus( msg );
			if ( d.imported > 0 ) setTimeout( function () { location.reload(); }, 1200 );
		} ).catch( function () {
			runBtn.disabled = false;
			impStatus( 'Import failed \u2014 network error.', true );
		} );
	}

	/* ── Delegated header controls ─────────────────────────────────── */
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
