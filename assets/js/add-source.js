
( function () {
	'use strict';

	var DRAWER = null;
	var OPTS   = {};
	var BUILT  = false;

	function cfg() { return window.citekitAddSource || {}; }

	function esc( s ) {
		return String( s == null ? '' : s )
			.replace( /&/g, '&amp;' ).replace( /</g, '&lt;' ).replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' ).replace( /'/g, '&#39;' );
	}

	function genId() {
		return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace( /[xy]/g, function ( c ) {
			var r = Math.random() * 16 | 0;
			return ( c === 'x' ? r : ( r & 0x3 | 0x8 ) ).toString( 16 );
		} );
	}

	var FIELDS_BY_TYPE = {
		'webpage':         [],
		'journal-article': [ 'journal', 'journal_abbrev', 'volume', 'issue', 'pages', 'doi' ],
		'book':            [ 'editor', 'editor_type', 'publisher', 'place', 'edition' ],
		'chapter':         [ 'editor', 'editor_type', 'journal', 'publisher', 'place', 'pages', 'edition' ],
		'report':          [ 'publisher', 'place' ],
		'news':            [ 'journal' ],
		'thesis':          [ 'publisher', 'place' ],
		'ai':              [ 'model', 'prompt', 'accessed' ]
	};
	var ROLES = [ 'director', 'producer', 'performer', 'host', 'narrator', 'composer', 'writer' ];
	var ROLE_LABELS = {
		director: 'Director(s)', producer: 'Producer(s)', performer: 'Performer(s)', host: 'Host(s)',
		narrator: 'Narrator(s)', composer: 'Composer(s)', writer: 'Writer(s)'
	};
	// The server's lists win, so new source types and their fields appear without editing this file.
	function fieldsByType() {
		var srv = cfg().sourceTypeFields || {};
		var out = {};
		Object.keys( FIELDS_BY_TYPE ).forEach( function ( k ) { out[ k ] = FIELDS_BY_TYPE[ k ]; } );
		Object.keys( srv ).forEach( function ( k ) {
			var list = ( srv[ k ] || [] ).slice();
			if ( list.indexOf( 'editor' ) !== -1 && list.indexOf( 'editor_type' ) === -1 ) list.splice( list.indexOf( 'editor' ) + 1, 0, 'editor_type' );
			out[ k ] = list;
		} );
		return out;
	}
	function roleLabel( k ) { return ( cfg().roleLabels || {} )[ k ] || ROLE_LABELS[ k ] || k; }
	function typeLabel( type, k ) {
		var by = ( cfg().fieldLabelsByType || {} )[ type ] || {};
		return by[ k ] || ( ROLES.indexOf( k ) !== -1 ? roleLabel( k ) : EXTRA_LABELS[ k ] ) || k;
	}

	var EXTRA_LABELS = {
		journal:        'Journal / Container',
		journal_abbrev: 'Journal abbreviation',
		volume:         'Volume',
		issue:          'Issue',
		pages:          'Pages',
		publisher:      'Publisher',
		place:          'Place',
		editor:         'Editor(s)',
		editor_type:    'Editor type',
		edition:        'Edition',
		doi:            'DOI',
		model:          'Model',
		prompt:         'Prompt',
		version:        'Version / revision',
		number:         'Number',
		genre:          'Genre / format',
		accessed:       'Date accessed'
	};

	var TYPE_OPTIONS = [
		[ 'webpage',         'Web page' ],
		[ 'journal-article', 'Journal article' ],
		[ 'book',            'Book' ],
		[ 'chapter',         'Book chapter' ],
		[ 'report',          'Report' ],
		[ 'news',            'News article' ],
		[ 'thesis',          'Thesis' ],
		[ 'ai',              'AI / LLM' ],
		[ 'dataset',         'Dataset' ],
		[ 'standard',        'Standard' ],
		[ 'video',           'Video' ],
		[ 'social',          'Social post' ],
		[ 'wiki',            'Wiki article' ],
		[ 'code',            'Code repository' ]
	];
	function typeOptions() {
		var srv = cfg().sourceTypeLabels;
		if ( ! srv ) return TYPE_OPTIONS;
		return Object.keys( srv ).map( function ( k ) { return [ k, srv[ k ] ]; } );
	}

	function metaToFields( m ) {
		m = m || {};
		var t = m.type || 'webpage';
		var source_type =
			t === 'journal' ? 'journal-article' :
			t === 'book'    ? 'book' :
			t === 'chapter' ? 'chapter' :
			t === 'report'  ? 'report' :
			t === 'thesis'  ? 'thesis' :
			t === 'dataset' ? 'dataset' :
			t === 'news'    ? 'news' : 'webpage';

		var authors = ( m.authors || [] ).filter( function ( a ) { return a && String( a ).trim(); } );

		return {
			source_type:    source_type,
			author:         authors.join( '; ' ),
			author_type:    m.author_type || '',
			issued:         m.issued || '',
			isbn:           m.isbn || '',
			issn:           m.issn || '',
			pmid:           m.pmid || '',
			language:       m.language || '',
			title:          m.title || '',
			year:           m.year ? String( m.year ) : '',
			url:            m.url || '',
			journal:        m.journal || m.bookTitle || '',
			journal_abbrev: m.journal_abbrev || '',
			volume:         m.volume || '',
			issue:          m.issue || '',
			pages:          m.pages || '',
			publisher:      m.publisher || m.site_name || '',
			place:          m.city || m.place || '',
			editor:         '',
			editor_type:    '',
			edition:        '',
			doi:            m.doi || '',
			version:        m.version || '',
			number:         m.number || '',
			genre:          m.genre || ''
		};
	}

	function build() {
		if ( BUILT ) return;
		BUILT = true;

		var scrim = document.createElement( 'div' );
		scrim.className = 'ck-as-scrim';
		scrim.addEventListener( 'click', close );

		var wrap = document.createElement( 'aside' );
		wrap.className = 'ck-as-drawer';
		wrap.setAttribute( 'role', 'dialog' );
		wrap.setAttribute( 'aria-label', 'Add source' );
		wrap.setAttribute( 'aria-modal', 'true' );

		var TYPE_SELECT =
			'<option value="">Not specified</option>' +
			'<option value="person">Person</option>' +
			'<option value="organization">Organization</option>';

		var extraHtml = Object.keys( EXTRA_LABELS ).concat( ROLES ).map( function ( k ) {

			var control = ( k === 'editor_type' )
				? '<select class="ck-as-inp" data-field="' + k + '">' + TYPE_SELECT + '</select>'
				: '<input type="text" class="ck-as-inp" data-field="' + k + '">';
			return '<div class="ck-as-field ck-as-x" data-field-wrap="' + k + '" hidden>' +
				'<label>' + esc( EXTRA_LABELS[ k ] || roleLabel( k ) ) + '</label>' +
				control +
			'</div>';
		} ).join( '' );

		var typeOpts = typeOptions().map( function ( o ) {
			return '<option value="' + esc( o[0] ) + '">' + esc( o[1] ) + '</option>';
		} ).join( '' );

		var presets = [
			[ 'ChatGPT',    'OpenAI',        'https://chat.openai.com',       'GPT-4' ],
			[ 'Claude',     'Anthropic',     'https://claude.ai',             'Claude' ],
			[ 'Gemini',     'Google',        'https://gemini.google.com',     'Gemini' ],
			[ 'Copilot',    'Microsoft',     'https://copilot.microsoft.com', 'Copilot' ],
			[ 'Perplexity', 'Perplexity AI', 'https://www.perplexity.ai',     'Perplexity' ],
			[ 'Grok',       'xAI',           'https://grok.com',              'Grok' ]
		].map( function ( p, i ) {
			return '<button type="button" class="ck-as-preset' + ( i === 0 ? ' on' : '' ) + '"' +
				' data-tool="' + esc( p[0] ) + '" data-company="' + esc( p[1] ) + '"' +
				' data-url="' + esc( p[2] ) + '" data-model="' + esc( p[3] ) + '">' + esc( p[0] ) + '</button>';
		} ).join( '' );

		wrap.innerHTML =
			'<div class="ck-as-head">' +
				'<div class="ck-as-title" id="ck-as-title">Add source</div>' +
				'<button type="button" class="ck-as-x-btn" data-as="close" aria-label="Close">\u2715</button>' +
			'</div>' +
			'<div class="ck-as-body">' +
				'<div class="ck-as-tabs" role="tablist">' +
					'<button class="ck-as-tab on" data-tab="url">URL</button>' +
					'<button class="ck-as-tab" data-tab="doi">DOI</button>' +
					'<button class="ck-as-tab" data-tab="isbn">ISBN</button>' +
					'<button class="ck-as-tab" data-tab="pubmed">PubMed</button>' +
					'<button class="ck-as-tab" data-tab="search">Search</button>' +
					'<button class="ck-as-tab" data-tab="ai">AI</button>' +
					'<button class="ck-as-tab" data-tab="manual">Manual</button>' +
				'</div>' +

				'<div class="ck-as-pane" data-pane="url">' +
					'<label class="ck-as-lbl">Webpage or YouTube URL</label>' +
					'<div class="ck-as-row"><input type="url" class="ck-as-inp" data-lookup-input="url" placeholder="https://\u2026 or youtube.com/watch?v=\u2026">' +
					'<button type="button" class="ck-as-btn ck-as-btn-dark" data-lookup="url">Fetch</button></div>' +
				'</div>' +
				'<div class="ck-as-pane" data-pane="doi" hidden>' +
					'<label class="ck-as-lbl">DOI</label>' +
					'<div class="ck-as-row"><input type="text" class="ck-as-inp" data-lookup-input="doi" placeholder="10.1037/0033-295X.84.2.191">' +
					'<button type="button" class="ck-as-btn ck-as-btn-dark" data-lookup="doi">Look up</button></div>' +
				'</div>' +
				'<div class="ck-as-pane" data-pane="isbn" hidden>' +
					'<label class="ck-as-lbl">ISBN</label>' +
					'<div class="ck-as-row"><input type="text" class="ck-as-inp" data-lookup-input="isbn" placeholder="978-0-374-53557-1">' +
					'<button type="button" class="ck-as-btn ck-as-btn-dark" data-lookup="isbn">Look up</button></div>' +
				'</div>' +
				'<div class="ck-as-pane" data-pane="pubmed" hidden>' +
					'<label class="ck-as-lbl">PubMed ID</label>' +
					'<div class="ck-as-row"><input type="text" class="ck-as-inp" data-lookup-input="pubmed" placeholder="33483767">' +
					'<button type="button" class="ck-as-btn ck-as-btn-dark" data-lookup="pubmed">Look up</button></div>' +
				'</div>' +
				'<div class="ck-as-pane" data-pane="search" hidden>' +
					'<label class="ck-as-lbl">Search by title or keywords</label>' +
					'<div class="ck-as-row"><input type="text" class="ck-as-inp" data-lookup-input="search" placeholder="e.g. Thinking, Fast and Slow \u2014 Kahneman">' +
					'<button type="button" class="ck-as-btn ck-as-btn-dark" data-lookup="search">Search</button></div>' +
					'<div class="ck-as-results" data-results></div>' +
				'</div>' +
				'<div class="ck-as-pane" data-pane="ai" hidden>' +
					'<label class="ck-as-lbl">Cite an AI tool</label>' +
					'<div class="ck-as-presets">' + presets + '</div>' +
					'<div class="ck-as-airow">' +
						'<div class="ck-as-field"><label>AI tool</label><input type="text" class="ck-as-inp" data-ai="tool" value="ChatGPT"></div>' +
						'<div class="ck-as-field"><label>Model</label><input type="text" class="ck-as-inp" data-ai="model" value="GPT-4"></div>' +
					'</div>' +
					'<div class="ck-as-airow">' +
						'<div class="ck-as-field"><label>Company / publisher</label><input type="text" class="ck-as-inp" data-ai="company" value="OpenAI"></div>' +
						'<div class="ck-as-field"><label>Date used</label><input type="text" class="ck-as-inp" data-ai="date" placeholder="YYYY-MM-DD"></div>' +
					'</div>' +
					'<div class="ck-as-field"><label>URL <span class="ck-as-opt">(optional)</span></label><input type="url" class="ck-as-inp" data-ai="url" value="https://chat.openai.com"></div>' +
					'<div class="ck-as-field"><label>Prompt <span class="ck-as-opt">(optional)</span></label><input type="text" class="ck-as-inp" data-ai="prompt"></div>' +
					'<button type="button" class="ck-as-btn ck-as-btn-dark" data-ai-use>Use this AI source</button>' +
				'</div>' +
				'<div class="ck-as-pane" data-pane="manual" hidden>' +
					'<p class="ck-as-hint">Enter the source details in the fields below, then add it.</p>' +
				'</div>' +

				'<div class="ck-as-status" data-status></div>' +

				'<div class="ck-as-review" data-review>' +
					'<div class="ck-as-review-h">Details</div>' +
					'<div class="ck-as-field"><label>Source type</label><select class="ck-as-inp" data-field="source_type">' + typeOpts + '</select></div>' +
					'<div class="ck-as-field"><label>Author(s) <span class="ck-as-opt">(semicolon-separated: Smith, J.; Doe, A.)</span></label><input type="text" class="ck-as-inp" data-field="author"></div>' +
					'<div class="ck-as-field"><label>Author type <span class="ck-as-opt">(a comma marks a person: Smith, Jane)</span></label>' +
					'<select class="ck-as-inp" data-field="author_type">' +
					'<option value="">Not specified</option>' +
					'<option value="person">Person</option>' +
					'<option value="organization">Organization</option>' +
					'</select></div>' +
					'<div class="ck-as-field"><label>Title</label><input type="text" class="ck-as-inp" data-field="title"></div>' +
					'<div class="ck-as-row2">' +
						'<div class="ck-as-field"><label>Year</label><input type="text" class="ck-as-inp" data-field="year"></div>' +
						'<div class="ck-as-field"><label>URL</label><input type="text" class="ck-as-inp" data-field="url"></div>' +
					'</div>' +
					extraHtml +
				'</div>' +
			'</div>' +
			'<div class="ck-as-foot">' +
				'<button type="button" class="ck-as-btn ck-as-btn-ghost" data-as="close">Cancel</button>' +
				'<span class="ck-as-foot-r">' +
					'<button type="button" class="ck-as-btn ck-as-btn-secondary" data-commit="save">Add to library</button>' +
					'<button type="button" class="ck-as-btn ck-as-btn-primary" data-commit="cite" data-cite-btn>Add &amp; cite</button>' +
				'</span>' +
			'</div>';

		document.body.appendChild( scrim );
		document.body.appendChild( wrap );
		DRAWER = { scrim: scrim, wrap: wrap };

		wrap.addEventListener( 'click', onClick );
		wrap.addEventListener( 'change', onChange );
		wrap.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Enter' ) {
				var li = e.target.closest( '[data-lookup-input]' );
				if ( li ) { e.preventDefault(); doLookup( li.getAttribute( 'data-lookup-input' ) ); }
			}
		} );
		document.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Escape' && wrap.classList.contains( 'open' ) ) close();
		} );
	}

	function q( sel ) { return DRAWER.wrap.querySelector( sel ); }
	function qa( sel ) { return Array.prototype.slice.call( DRAWER.wrap.querySelectorAll( sel ) ); }

	function setField( k, v ) {
		var el = q( '[data-field="' + k + '"]' );
		if ( el ) el.value = ( v == null ? '' : v );
	}
	function getField( k ) {
		var el = q( '[data-field="' + k + '"]' );
		return el ? String( el.value || '' ).trim() : '';
	}

	function applyTypeVisibility() {
		var type = getField( 'source_type' ) || 'webpage';
		var keep = fieldsByType()[ type ] || [];
		qa( '[data-field-wrap]' ).forEach( function ( w ) {
			var k = w.getAttribute( 'data-field-wrap' );
			w.hidden = keep.indexOf( k ) === -1;
			var lab = w.querySelector( 'label' );
			if ( lab ) lab.textContent = typeLabel( type, k );
		} );
	}

	// Details a lookup found that the form has no field for. They are saved with the reference.
	var CARRY = {};

	function fillReview( f ) {
		f = f || {};
		CARRY = {};
		[ 'issued', 'isbn', 'issn', 'pmid', 'language' ].forEach( function ( k ) { if ( f[ k ] ) CARRY[ k ] = String( f[ k ] ); } );
		[ 'source_type', 'author', 'author_type', 'title', 'year', 'url',
		  'journal', 'journal_abbrev', 'volume', 'issue', 'pages',
		  'publisher', 'place', 'editor', 'editor_type', 'edition', 'doi',
		  'model', 'prompt', 'accessed', 'version', 'number', 'genre' ].concat( ROLES ).forEach( function ( k ) {
			setField( k, f[ k ] || ( k === 'source_type' ? 'webpage' : '' ) );
		} );
		applyTypeVisibility();
	}

	function gather() {
		var year = getField( 'year' );
		var out = {
			// A full date is kept only while it still agrees with the year in the form.
			issued:         ( CARRY.issued && year && CARRY.issued.indexOf( year ) === 0 ) ? CARRY.issued : '',
			isbn:           CARRY.isbn || '',
			issn:           CARRY.issn || '',
			pmid:           CARRY.pmid || '',
			language:       CARRY.language || '',
			source_type:    getField( 'source_type' ) || 'webpage',
			author:         getField( 'author' ),
			author_type:    getField( 'author_type' ),
			title:          getField( 'title' ),
			year:           getField( 'year' ),
			url:            getField( 'url' ),
			journal:        getField( 'journal' ),
			journal_abbrev: getField( 'journal_abbrev' ),
			volume:         getField( 'volume' ),
			issue:          getField( 'issue' ),
			pages:          getField( 'pages' ),
			publisher:      getField( 'publisher' ),
			place:          getField( 'place' ),
			editor:         getField( 'editor' ),
			editor_type:    getField( 'editor_type' ),
			edition:        getField( 'edition' ),
			doi:            getField( 'doi' ),
			model:          getField( 'model' ),
			prompt:         getField( 'prompt' ),
			accessed:       getField( 'accessed' ),
			version:        getField( 'version' ),
			number:         getField( 'number' ),
			genre:          getField( 'genre' )
		};
		// Contributor roles go only when the selected type shows them.
		var keep = fieldsByType()[ out.source_type ] || [];
		ROLES.forEach( function ( r ) { if ( keep.indexOf( r ) !== -1 ) out[ r ] = getField( r ); } );
		return out;
	}

	function status( msg, isErr ) {
		var s = q( '[data-status]' );
		if ( ! s ) return;
		s.textContent = msg || '';
		s.className = 'ck-as-status' + ( isErr ? ' is-err' : '' ) + ( msg ? ' show' : '' );
	}

	function activateTab( name ) {
		qa( '.ck-as-tab' ).forEach( function ( t ) { t.classList.toggle( 'on', t.getAttribute( 'data-tab' ) === name ); } );
		qa( '.ck-as-pane' ).forEach( function ( p ) { p.hidden = p.getAttribute( 'data-pane' ) !== name; } );
		var focusable = q( '.ck-as-pane[data-pane="' + name + '"] [data-lookup-input]' );
		if ( focusable ) focusable.focus();
	}

	function ajaxAction( action, params ) {
		var body = new URLSearchParams();
		body.set( 'action', action );
		body.set( 'nonce', cfg().lookup_nonce || '' );
		Object.keys( params || {} ).forEach( function ( k ) { body.set( k, params[ k ] ); } );
		return window.fetch( cfg().ajax_url, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: body.toString()
		} ).then( function ( r ) { return r.json(); } );
	}

	function doLookup( kind ) {
		var input = q( '[data-lookup-input="' + kind + '"]' );
		var val   = input ? String( input.value || '' ).trim() : '';
		if ( ! val ) { status( 'Enter a value first.', true ); return; }

		if ( kind === 'search' ) { doSearch( val ); return; }

		var actionMap = { url: 'citekit_lookup_url', doi: 'citekit_lookup_doi', isbn: 'citekit_lookup_isbn', pubmed: 'citekit_lookup_pubmed' };
		var paramMap  = { url: 'url', doi: 'doi', isbn: 'isbn', pubmed: 'pmid' };
		var p = {}; p[ paramMap[ kind ] ] = val;

		status( 'Fetching\u2026' );
		var btn = q( '[data-lookup="' + kind + '"]' );
		if ( btn ) btn.disabled = true;

		ajaxAction( actionMap[ kind ], p ).then( function ( j ) {
			if ( j && j.success ) {
				fillReview( metaToFields( j.data ) );
				status( ( j.data && j.data.notice ) || 'Found \u2014 review the details below.' );
			} else {
				status( ( j && j.data && j.data.message ) || 'Lookup failed.', true );
			}
		} ).catch( function () {
			status( 'Lookup failed \u2014 network error.', true );
		} ).then( function () {
			if ( btn ) btn.disabled = false;
		} );
	}

	function doSearch( qy ) {
		var box = q( '[data-results]' );
		if ( box ) box.innerHTML = '<div class="ck-as-hint">Searching\u2026</div>';
		status( '' );
		ajaxAction( 'citekit_lookup_search', { query: qy } ).then( function ( j ) {
			if ( ! j || ! j.success ) {
				if ( box ) box.innerHTML = '<div class="ck-as-hint">' + esc( ( j && j.data && j.data.message ) || 'Search failed.' ) + '</div>';
				return;
			}
			var items = j.data || [];
			if ( ! items.length ) { if ( box ) box.innerHTML = '<div class="ck-as-hint">No matches found.</div>'; return; }
			SEARCH_ITEMS = items;
			box.innerHTML = items.map( function ( r, i ) {
				var meta = ( ( r.authors || [] ).join( '; ' ) ) + ( r.year ? ' \u00b7 ' + r.year : '' ) + ( r.journal ? ' \u00b7 ' + r.journal : '' );
				return '<button type="button" class="ck-as-result" data-pick="' + i + '">' +
					'<span class="ck-as-result-t">' + esc( r.title || 'Untitled' ) + '</span>' +
					'<span class="ck-as-result-m">' + esc( meta ) + '</span></button>';
			} ).join( '' );
		} ).catch( function () {
			if ( box ) box.innerHTML = '<div class="ck-as-hint">Search failed \u2014 network error.</div>';
		} );
	}
	var SEARCH_ITEMS = [];

	function applyPreset( btn ) {
		qa( '.ck-as-preset' ).forEach( function ( b ) { b.classList.remove( 'on' ); } );
		btn.classList.add( 'on' );
		var set = function ( k, v ) { var el = q( '[data-ai="' + k + '"]' ); if ( el ) el.value = v; };
		set( 'tool', btn.getAttribute( 'data-tool' ) );
		set( 'company', btn.getAttribute( 'data-company' ) );
		set( 'url', btn.getAttribute( 'data-url' ) );
		set( 'model', btn.getAttribute( 'data-model' ) );
	}

	function useAi() {
		var get = function ( k ) { var el = q( '[data-ai="' + k + '"]' ); return el ? String( el.value || '' ).trim() : ''; };
		var tool = get( 'tool' ), model = get( 'model' ), company = get( 'company' );
		if ( ! tool && ! company ) { status( 'Enter the AI tool and company first.', true ); return; }
		var yr = '';
		var dm = /^(\d{4})/.exec( get( 'date' ) );
		if ( dm ) yr = dm[1];

		fillReview( {
			source_type: 'ai',
			author:      company,
			author_type: 'organization',
			title:       tool,
			model:       model,
			year:        yr,
			accessed:    get( 'date' ),
			url:         get( 'url' ),
			prompt:      get( 'prompt' )
		} );
		status( 'AI source ready \u2014 review the details below.' );
	}

	function commit( which ) {
		var f = gather();
		if ( ! f.title && ! f.author ) { status( 'Add a title or author first.', true ); return; }
		if ( which === 'cite' && typeof OPTS.onCite === 'function' ) {
			OPTS.onCite( f );
			close();
		} else if ( typeof OPTS.onSave === 'function' ) {
			OPTS.onSave( f );
			close();
		}
	}

	function saveToLibrary( f, cb ) {
		var uuid = f.uuid || genId();
		var body = new URLSearchParams();
		body.set( 'action', 'citekit_save_citation' );
		body.set( 'nonce', cfg().box_nonce || '' );
		body.set( 'uuid', uuid );
		[ 'author', 'author_type', 'title', 'year', 'url', 'source_type', 'journal', 'journal_abbrev',
		  'volume', 'issue', 'pages', 'publisher', 'place', 'editor', 'editor_type', 'edition', 'doi',
		  'model', 'prompt', 'accessed', 'version', 'number', 'genre',
		  'issued', 'isbn', 'issn', 'pmid', 'language' ].forEach( function ( k ) {
			body.set( k, f[ k ] || '' );
		} );
		ROLES.forEach( function ( r ) { if ( typeof f[ r ] === 'string' ) body.set( r, f[ r ] ); } );
		window.fetch( cfg().ajax_url, {
			method: 'POST', credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: body.toString()
		} ).then( function ( r ) { return r.json(); } )
		  .then( function ( d ) { if ( cb ) cb( d && d.success ? uuid : false, d ); } )
		  .catch( function () { if ( cb ) cb( false ); } );
	}

	function onClick( e ) {
		var t;
		if ( ( t = e.target.closest( '[data-as="close"]' ) ) ) { close(); return; }
		if ( ( t = e.target.closest( '.ck-as-tab' ) ) ) { activateTab( t.getAttribute( 'data-tab' ) ); return; }
		if ( ( t = e.target.closest( '[data-lookup]' ) ) ) { doLookup( t.getAttribute( 'data-lookup' ) ); return; }
		if ( ( t = e.target.closest( '.ck-as-preset' ) ) ) { applyPreset( t ); return; }
		if ( ( t = e.target.closest( '[data-ai-use]' ) ) ) { useAi(); return; }
		if ( ( t = e.target.closest( '[data-pick]' ) ) ) {
			var it = SEARCH_ITEMS[ +t.getAttribute( 'data-pick' ) ];
			if ( it ) { fillReview( metaToFields( it ) ); status( 'Selected \u2014 review the details below.' ); }
			return;
		}
		if ( ( t = e.target.closest( '[data-commit]' ) ) ) { commit( t.getAttribute( 'data-commit' ) ); return; }
	}

	function onChange( e ) {
		if ( e.target.closest( '[data-field="source_type"]' ) ) applyTypeVisibility();
		// Retitling or repointing the reference makes it a different source: drop what the lookup found for the old one.
		if ( e.target.closest( '[data-field="title"], [data-field="url"], [data-field="doi"]' ) ) CARRY = {};
	}

	function open( opts ) {
		build();
		OPTS = opts || {};

		q( '[data-status]' ).textContent = '';
		q( '[data-status]' ).className = 'ck-as-status';
		q( '[data-results]' ).innerHTML = '';
		SEARCH_ITEMS = [];
		qa( '[data-lookup-input]' ).forEach( function ( i ) { i.value = ''; } );
		fillReview( {} );
		activateTab( 'url' );

		q( '#ck-as-title' ).textContent = OPTS.title || 'Add source';
		var citeBtn = q( '[data-cite-btn]' );
		if ( citeBtn ) citeBtn.style.display = ( OPTS.context === 'editor' && typeof OPTS.onCite === 'function' ) ? '' : 'none';
		var saveBtn = q( '[data-commit="save"]' );
		if ( saveBtn ) saveBtn.classList.toggle( 'ck-as-btn-primary', ! ( OPTS.context === 'editor' && typeof OPTS.onCite === 'function' ) );

		DRAWER.scrim.classList.add( 'open' );
		DRAWER.wrap.classList.add( 'open' );
	}

	function close() {
		if ( ! DRAWER ) return;
		DRAWER.scrim.classList.remove( 'open' );
		DRAWER.wrap.classList.remove( 'open' );
	}

	window.CiteKitAddSource = { open: open, close: close, saveToLibrary: saveToLibrary };
} )();
