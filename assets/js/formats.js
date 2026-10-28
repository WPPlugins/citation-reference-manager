/**
 * CiteKit formats.js (v3.1.0)
 *
 * RichText format integration: toolbar buttons + popovers + sidebar panels
 * for inserting citations, tooltips, and footnotes into paragraph blocks.
 *
 * Token spans (stored in block HTML; rendered server-side by process_token_spans):
 *   <span class="ck-cite-token" data-id="uuid">             citation
 *   <span class="ck-tip-token"  data-style="..." data-tip="..." data-text="...">  tooltip
 *   <span class="ck-fn-token"   data-fn="...">              footnote
 *
 * Tooltip style values:
 *   "dashed" | "dotted"  → underline mode (data-text is inline, data-tip is popup)
 *   any other string     → symbol mode (style is the marker, data-tip is popup)
 *
 * Editor rendering: tokens are rendered via CSS ::before with counters for
 * auto-numbering. See blocks-editor.css.
 */
wp.domReady( function () {

	var el        = wp.element.createElement;
	var Fragment  = wp.element.Fragment;
	var useState  = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var useRef    = wp.element.useRef;
	var __        = wp.i18n.__;

	var addFilter         = wp.hooks.addFilter;
	var createHOC         = wp.compose.createHigherOrderComponent;
	var BlockControls     = wp.blockEditor.BlockControls;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var ToolbarGroup      = wp.components.ToolbarGroup;
	var ToolbarButton     = wp.components.ToolbarButton;
	var Popover           = wp.components.Popover;
	var Button            = wp.components.Button;
	var TextControl       = wp.components.TextControl;
	var ToggleControl     = wp.components.ToggleControl;
	var TextareaControl   = wp.components.TextareaControl;
	var SelectControl     = wp.components.SelectControl;
	var PanelBody         = wp.components.PanelBody;

	// ── Editor document (may be an iframe in WP 6.x) ──────────────────────────

	function getEditorDoc() {
		var iframes = document.querySelectorAll( 'iframe' );
		for ( var i = 0; i < iframes.length; i++ ) {
			try {
				var iDoc = iframes[ i ].contentDocument || iframes[ i ].contentWindow.document;
				if ( iDoc && iDoc.querySelector( '.block-editor-block-list__layout, .is-root-container, [data-block]' ) ) {
					return iDoc;
				}
			} catch ( e ) {}
		}
		return document;
	}

	// ── Utilities ──────────────────────────────────────────────────────────────

	function generateId() {
		return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace( /[xy]/g, function ( c ) {
			var r = Math.random() * 16 | 0;
			return ( c === 'x' ? r : ( r & 0x3 | 0x8 ) ).toString( 16 );
		} );
	}

	function insertIntoHTML( html, offset, insertion ) {
		html = String( html == null ? '' : html );

		// Parse into a temporary element to work with the DOM properly.
		// Treats CiteKit token spans (cite, tip, fn) as zero-width so the
		// caret doesn't count their visible badge text in the offset.
		var parser = new DOMParser();
		var doc    = parser.parseFromString( '<body>' + html + '</body>', 'text/html' );
		var body   = doc.body;

		var textCount = 0;
		var inserted  = false;
		var result    = '';

		function walk( node ) {
			if ( inserted ) {
				result += node.nodeType === 3
					? node.textContent.replace( /&/g, '&amp;' ).replace( /</g, '&lt;' ).replace( />/g, '&gt;' )
					: node.outerHTML;
				return;
			}

			if ( node.nodeType === 3 ) {
				// Text node
				var text = node.textContent;
				if ( textCount + text.length >= offset ) {
					var localOffset = offset - textCount;
					var before = text.slice( 0, localOffset );
					var after  = text.slice( localOffset );
					result += before.replace( /&/g, '&amp;' ).replace( /</g, '&lt;' ).replace( />/g, '&gt;' );
					result += insertion;
					result += after.replace( /&/g, '&amp;' ).replace( /</g, '&lt;' ).replace( />/g, '&gt;' );
					inserted = true;
				} else {
					textCount += text.length;
					result += text.replace( /&/g, '&amp;' ).replace( /</g, '&lt;' ).replace( />/g, '&gt;' );
				}
			} else if ( node.nodeType === 1 ) {
				// Element node
				var isToken = node.classList && (
					node.classList.contains( 'ck-cite-token' ) ||
					node.classList.contains( 'ck-tip-token'  ) ||
					node.classList.contains( 'ck-fn-token'   )
				);

				if ( isToken ) {
					// Tokens are zero-width from the caret's perspective.
					// If the offset matches here and we haven't inserted yet,
					// place the insertion BEFORE this token.
					if ( textCount >= offset && ! inserted ) {
						result += insertion;
						inserted = true;
					}
					result += node.outerHTML;
				} else {
					// Reconstruct opening tag, recurse into children, close tag
					var tag = '<' + node.tagName.toLowerCase();
					for ( var i = 0; i < node.attributes.length; i++ ) {
						var attr = node.attributes[ i ];
						tag += ' ' + attr.name + '="' + attr.value.replace( /"/g, '&quot;' ) + '"';
					}
					tag += '>';
					result += tag;
					node.childNodes.forEach( walk );
					result += '</' + node.tagName.toLowerCase() + '>';
				}
			}
		}

		body.childNodes.forEach( walk );

		if ( ! inserted ) result += insertion;

		return result;
	}

	function escAttr( s ) {
		return String( s == null ? '' : s )
			.replace( /&/g, '&amp;' )
			.replace( /"/g, '&quot;' )
			.replace( /</g, '&lt;'  )
			.replace( />/g, '&gt;'  );
	}

	/* ── Premium rich-text content fields (bold / italic / underline / link) ──
	 * Footnote and tooltip content already round-trips as HTML: escAttr() encodes
	 * it into the token attribute and class-blocks.php decodes + wp_kses_post()s
	 * it on render. So only the authoring surface needs upgrading. Gated to
	 * premium; free users keep the plain textarea. Plain text is valid HTML, so
	 * existing notes stay fully compatible. */
	/* The premium flag is delivered by class-blocks.php via wp_localize_script.
	 * That's PHP (OPcache-cached); this file is a static asset (not). So the flag
	 * can lag behind a deploy and arrive undefined. The server gate
	 * `citekit_is_premium` defaults to TRUE, so mirror that here: premium is ON
	 * unless the flag is explicitly present and false. Avoids silently hiding the
	 * feature when the localize hasn't caught up. */
	var ckCfg   = window.citekitAjax || {};
	var PREMIUM = false;
	
	if ( window.console && window.console.info ) {
		window.console.info( '[CiteKit] premium flag =', ckCfg.premium, '\u2192 rich fields', PREMIUM ? 'ON' : 'OFF' );
	}

	var CK_INLINE_OK = { B: 1, STRONG: 1, I: 1, EM: 1, U: 1, A: 1, BR: 1, SUP: 1, SUB: 1, OL: 1, UL: 1, LI: 1 };
	function sanitizeInline( html ) {
		var tmp = document.createElement( 'div' );
		tmp.innerHTML = String( html == null ? '' : html );
		( function walk( node ) {
			Array.prototype.slice.call( node.childNodes ).forEach( function ( child ) {
				if ( child.nodeType === 1 ) {
					if ( ! CK_INLINE_OK[ child.tagName ] ) {
						walk( child );
						while ( child.firstChild ) node.insertBefore( child.firstChild, child );
						node.removeChild( child );
						return;
					}
					var keep = ( child.tagName === 'A' ) ? { href: 1 } : {};
					Array.prototype.slice.call( child.attributes ).forEach( function ( a ) {
						if ( ! keep[ a.name.toLowerCase() ] ) child.removeAttribute( a.name );
					} );
					if ( child.tagName === 'A' ) {
						var href = child.getAttribute( 'href' ) || '';
						if ( ! /^(https?:|mailto:|\/|#)/i.test( href ) ) child.removeAttribute( 'href' );
						child.setAttribute( 'rel', 'noopener' );
					}
					walk( child );
				} else if ( child.nodeType === 8 ) {
					node.removeChild( child );
				}
			} );
		} )( tmp );
		return tmp.innerHTML;
	}

	

	function ContentField( o ) {
	
		return el( TextareaControl, {
			label: o.label, placeholder: o.placeholder, help: o.help,
			value: o.value, onChange: o.onChange, rows: o.rows || 3,
			__nextHasNoMarginBottom: true
		} );
	}

	

	function getSelectedText() {
		var editorDoc = getEditorDoc();
		var win = editorDoc.defaultView || window;
		var sel = win.getSelection();
		if ( ! sel || sel.rangeCount === 0 ) return '';
		return sel.toString();
	}

	// ── AJAX ───────────────────────────────────────────────────────────────────

	// ── REST helpers (on-demand; replaces the old full-library cache) ────

	function ckRestUrl( path ) {
		var root = window.wpApiSettings && window.wpApiSettings.root
			? window.wpApiSettings.root : '/wp-json/';
		return root + 'citekit/v1' + path;
	}
	function ckRestHeaders() {
		return { 'X-WP-Nonce': window.wpApiSettings ? window.wpApiSettings.nonce : '' };
	}

	function searchRefs( query, cb ) {
		window.fetch( ckRestUrl( '/references?search=' + encodeURIComponent( query ) + '&limit=10' ), {
			headers: ckRestHeaders()
		} ).then( function ( r ) { return r.json(); } )
		  .then( function ( rows ) { cb( rows || [] ); } )
		  .catch( function () { cb( [] ); } );
	}

	function fetchSingleRef( uuid, cb ) {
		window.fetch( ckRestUrl( '/references/' + encodeURIComponent( uuid ) ), {
			headers: ckRestHeaders()
		} ).then( function ( r ) {
			if ( ! r.ok ) { cb( null ); return Promise.resolve(); }
			return r.json();
		} ).then( function ( d ) { if ( d ) cb( d ); } )
		  .catch( function () { cb( null ); } );
	}

	function ajaxPost( data, cb ) {
		if ( typeof window.citekitAjax === 'undefined' ) { cb( null ); return; }
		var params = new URLSearchParams( Object.assign( { nonce: window.citekitAjax.citekit_box_nonce }, data ) );
		window.fetch( window.citekitAjax.ajax_url, {
			method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: params.toString(),
		} ).then( function ( r ) { return r.json(); } ).then( function ( d ) { cb( d ); } ).catch( function () { cb( null ); } );
	}

/**
	 * Save a citation's metadata. The `extras` arg is optional — when omitted
	 * (e.g. the toolbar popover call site, which only manages the four basic
	 * fields), the server-side IF(... != '', ..., col) preservation logic
	 * leaves any stored extras untouched.
	 *
	 * extras: { source_type, journal, volume, issue, pages, publisher, place, edition, doi }
	 */
	function saveCitationMeta( uuid, author, title, year, url, cb, extras ) {
		extras = extras || {};
		var payload = {
			action: 'citekit_save_citation',
			uuid:   uuid,
			author: author || '',
			title:  title  || '',
			year:   year   || '',
			url:    url    || '',
		};
		// Only include extras that were actually provided, so we don't blank
		// out stored data when the popover saves a 4-field update.
		[ 'source_type', 'journal', 'journal_abbrev', 'volume', 'issue', 'pages',
		  'publisher', 'place', 'editor', 'edition', 'doi', 'model', 'prompt', 'accessed',
		  'author_type', 'editor_type', 'version', 'number', 'genre' ].forEach( function ( k ) {
			if ( extras[ k ] !== undefined ) payload[ k ] = extras[ k ] || '';
		} );

		ajaxPost( payload, function ( d ) { cb( d && d.success, d ); } );
	}

	// Surface a refused save (e.g. a shared reference the user may not edit)
	// as an editor notice instead of failing silently.
	function noticeIfRefused( ok, d ) {
		if ( ok || ! d || ! d.data || ! d.data.message ) return;
		if ( window.wp && wp.data && wp.data.dispatch( 'core/notices' ) ) {
			wp.data.dispatch( 'core/notices' ).createNotice( 'warning', 'CiteKit: ' + d.data.message, { isDismissible: true } );
		}
	}

	// ── Badge labelling (for accessibility / saved content correctness) ────────

	var badgeObserver = null;

	function labelBadges() {
		var root = document.querySelector( '.block-editor-block-list__layout' );
		if ( ! root ) return;

		// Citations — number across whole editor by UUID (reused ids share a number)
		var citeSpans = root.querySelectorAll( '.ck-cite-token' );
		var seen = [];
		citeSpans.forEach( function ( span ) {
			var id = span.getAttribute( 'data-id' ) || '';
			var idx = seen.indexOf( id );
			if ( idx === -1 ) { seen.push( id ); idx = seen.length - 1; }
			span.textContent = '[' + ( idx + 1 ) + ']';
		} );

		// Footnotes — number sequentially across the editor
		var fnSpans = root.querySelectorAll( '.ck-fn-token' );
		fnSpans.forEach( function ( span, i ) {
			span.textContent = String( i + 1 );
		} );
	}

	function startBadgeObserver() {
		if ( badgeObserver ) return;
		var root = document.querySelector( '.block-editor-block-list__layout' );
		if ( ! root ) return;
		labelBadges();
		badgeObserver = new MutationObserver( function ( mutations ) {
			var relevant = mutations.some( function ( mut ) {
				return ! ( mut.target.classList && (
					mut.target.classList.contains( 'ck-cite-badge' ) ||
					mut.target.classList.contains( 'ck-fn-badge'   )
				) );
			} );
			if ( relevant ) {
				clearTimeout( badgeObserver._timer );
				badgeObserver._timer = setTimeout( labelBadges, 120 );
			}
		} );
		badgeObserver.observe( root, { childList: true, subtree: true, characterData: true } );
	}

	// ── Icons ──────────────────────────────────────────────────────────────────

	var iconCite = el( 'svg', { width: 20, height: 20, viewBox: '0 0 26 16', fill: 'none', xmlns: 'http://www.w3.org/2000/svg' },
		el( 'text', { x: '1', y: '13', fontFamily: 'Georgia,serif', fontSize: '12', fontWeight: '700', fill: 'currentColor' }, '[1]' )
	);
	var iconTooltip = el( 'svg', { width: 20, height: 20, viewBox: '0 0 26 16', fill: 'none', xmlns: 'http://www.w3.org/2000/svg' },
		el( 'text', { x: '1', y: '13', fontFamily: 'Georgia,serif', fontSize: '12', fontWeight: '700', fill: 'currentColor' }, '[t]' )
	);
	var iconFootnote = el( 'svg', { width: 20, height: 20, viewBox: '0 0 26 16', fill: 'none', xmlns: 'http://www.w3.org/2000/svg' },
		el( 'text', { x: '1', y: '13', fontFamily: 'Georgia,serif', fontSize: '12', fontWeight: '700', fill: 'currentColor' }, '[f]' )
	);

	// Style options for the tooltip picker
	var TOOLTIP_STYLES = [
		{ value: 'dashed', label: 'Dashed underline' },
		{ value: 'dotted', label: 'Dotted underline' },
		{ value: 'symbol', label: 'Symbol marker' },
	];

	// ── HOC ────────────────────────────────────────────────────────────────────

	var CiteKitControls = createHOC( function ( BlockEdit ) {
		return function ( props ) {

			if ( props.name !== 'core/paragraph' ) return el( BlockEdit, props );

			var content       = props.attributes.content || '';
			var setAttributes = props.setAttributes;
			var clientId      = props.clientId;
			var caretOffset   = useRef( null );

			useEffect( function () {
				var editorDoc = getEditorDoc();
				function onSel() {
					var win = editorDoc.defaultView || window;
					var sel = win.getSelection();
					if ( ! sel || sel.rangeCount === 0 ) return;
					var range = sel.getRangeAt( 0 ), node = range.startContainer, editable = null;
					while ( node ) { if ( node.contentEditable === 'true' ) { editable = node; break; } node = node.parentNode; }
					if ( ! editable ) return;
					var pre = editorDoc.createRange();
					pre.selectNodeContents( editable );
					pre.setEnd( range.startContainer, range.startOffset );
					caretOffset.current = pre.toString().length;
				}
				editorDoc.addEventListener( 'selectionchange', onSel );
				return function () { editorDoc.removeEventListener( 'selectionchange', onSel ); };
			}, [] );

			// ── State ──────────────────────────────────────────────────────────
			var showCite        = useState( false );
			var showTooltip     = useState( false );
			var showFootnote    = useState( false );
			var sidebarCiteOpen = useState( false );
			var sidebarTipOpen  = useState( false );
			var sidebarFnOpen   = useState( false );
			var isEditing       = useState( false );

			// Citation fields
// Citation fields — base
			var citeId     = useState( '' );
			var citeAuthor = useState( '' );
			var citeAuthorType = useState( '' );
			var citeTitle  = useState( '' );
			var citeYear   = useState( '' );
			var citeUrl    = useState( '' );

			// Citation fields — v3.2 extras (sidebar-only; popover stays compact)
			var citeSourceType = useState( 'webpage' );
			var citeJournal    = useState( '' );
			var citeJournalAbbrev = useState( '' );
			var citeVolume     = useState( '' );
			var citeIssue      = useState( '' );
			var citePages      = useState( '' );
			var citePublisher  = useState( '' );
			var citePlace      = useState( '' );
			var citeEdition    = useState( '' );
			var citeEditor     = useState( '' );
			var citeVersion    = useState( '' );
			var citeNumber     = useState( '' );
			var citeGenre      = useState( '' );
			var citeEditorType = useState( '' );
			var citeDoi        = useState( '' );
			var citeModel      = useState( '' );
			var citePrompt     = useState( '' );
			var citeAccessed   = useState( '' );

			// Tooltip fields
			var tipStyle      = useState( 'dashed' );  // "dashed" | "dotted" | "symbol"
			var tipSymbol     = useState( '\u2020' );  // used when style = "symbol"
			var tipTerm       = useState( '' );        // visible inline word (underline modes)
			var tipDefinition = useState( '' );        // the popup content
			// Glossary link (underline modes only): the toggle, the linked term id/name, and request state
			var tipGlossary     = useState( false );
			var tipGlossaryId   = useState( 0 );
			var tipGlossaryTerm = useState( '' );
			var tipGlossaryBusy = useState( false );
			var tipGlossaryErr  = useState( '' );

			// Footnote fields
			var fnText = useState( '' );
			var fnImg      = useState( '' );
			var fnAlt      = useState( '' );
			var fnCap      = useState( '' );
			var fnShowImg  = useState( false );

			// Originals for in-place edit
			var origTipStyle  = useRef( '' );
			var origTipKey    = useRef( '' );  // term (underline) or popup (symbol) — whichever identifies the token
			var origFnText    = useRef( '' );

			// Search & cap
			var citeSearch        = useState( '' );
			var citeSearchResults = useState( [] );
			var citeSearchTimer   = useRef( null );

function resetCite() {
				citeId[1]('');     citeAuthor[1](''); citeAuthorType[1](''); citeTitle[1]('');  citeYear[1](''); citeUrl[1]('');
				citeSourceType[1]( 'webpage' );
				citeJournal[1]('');    citeVolume[1](''); citeIssue[1]('');  citePages[1]('');
				citePublisher[1](''); citePlace[1]('');  citeEditor[1](''); citeEditorType[1](''); citeEdition[1](''); citeDoi[1]('');
				citeVersion[1]('');   citeNumber[1]('');   citeGenre[1]('');
				citeModel[1]('');  citePrompt[1]('');  citeAccessed[1]('');
				citeSearch[1](''); citeSearchResults[1]([]);
			}			function resetTip()  { tipStyle[1]('dashed'); tipSymbol[1]('\u2020'); tipTerm[1](''); tipDefinition[1](''); tipGlossary[1]( false ); tipGlossaryId[1]( 0 ); tipGlossaryTerm[1]( '' ); tipGlossaryBusy[1]( false ); tipGlossaryErr[1]( '' ); }
			function resetFn()   { fnText[1](''); fnImg[1](''); fnAlt[1](''); fnCap[1](''); fnShowImg[1](false); }

			function closeAllCite() { showCite[1]( false );     sidebarCiteOpen[1]( false ); isEditing[1]( false ); resetCite(); }
			function closeAllTip()  { showTooltip[1]( false );  sidebarTipOpen[1]( false );  isEditing[1]( false ); resetTip();  }
			function closeAllFn()   { showFootnote[1]( false ); sidebarFnOpen[1]( false );   isEditing[1]( false ); resetFn();   }

			function closeOthers( keep ) {
				if ( keep !== 'cite' ) { showCite[1]( false );     sidebarCiteOpen[1]( false ); }
				if ( keep !== 'tip'  ) { showTooltip[1]( false );  sidebarTipOpen[1]( false );  }
				if ( keep !== 'fn'   ) { showFootnote[1]( false ); sidebarFnOpen[1]( false );   }
			}

			// ── Badge click → edit mode ────────────────────────────────────────

			useEffect( function () {
				var editorDoc = getEditorDoc();

				function onTokenClick( e ) {
					var citeSpan = e.target.closest( '.ck-cite-token' );
					var tipSpan  = e.target.closest( '.ck-tip-token'  );
					var fnSpan   = e.target.closest( '.ck-fn-token'   );
					if ( ! citeSpan && ! tipSpan && ! fnSpan ) return;

					var blockWrapper = e.target.closest( '[data-block]' );
					if ( ! blockWrapper || blockWrapper.getAttribute( 'data-block' ) !== clientId ) return;

if ( citeSpan ) {
						var id = citeSpan.getAttribute( 'data-id' ) || '';
						isEditing[1]( true );
						closeOthers( 'cite' );
						showCite[1]( true );
						sidebarCiteOpen[1]( true );
						resetCite();
						citeId[1]( id );
						fetchSingleRef( id, function ( meta ) {
							if ( ! meta ) return;
							citeAuthor[1](     meta.author     || '' );
							citeAuthorType[1]( meta.author_type || '' );
							citeTitle[1](      meta.title      || '' );
							citeYear[1](       meta.year       ? String( meta.year ) : '' );
							citeUrl[1](        meta.url        || '' );
							citeSourceType[1]( meta.source_type || 'webpage' );
							citeJournal[1](    meta.journal    || '' );
							citeJournalAbbrev[1]( meta.journal_abbrev || '' );
							citeVolume[1](     meta.volume     || '' );
							citeIssue[1](      meta.issue      || '' );
							citePages[1](      meta.pages      || '' );
							citePublisher[1](  meta.publisher  || '' );
							citePlace[1](      meta.place      || '' );
							citeEdition[1](    meta.edition    || '' );
							citeEditor[1](     meta.editor     || '' );
							citeEditorType[1]( meta.editor_type || '' );
							citeVersion[1](    meta.version    || '' );
							citeNumber[1](     meta.number     || '' );
							citeGenre[1](      meta.genre      || '' );
							citeDoi[1](        meta.doi        || '' );
							citeModel[1](      meta.model      || '' );
							citePrompt[1](     meta.prompt     || '' );
							citeAccessed[1](   meta.accessed   || '' );
						} );
					} else if ( tipSpan ) {
						isEditing[1]( true );
						closeOthers( 'tip' );
						showTooltip[1]( true );
						sidebarTipOpen[1]( true );

						// Read new attributes with backward-compat fallback
						var styleAttr = tipSpan.getAttribute( 'data-style' ) || tipSpan.getAttribute( 'data-marker' ) || 'dashed';
						var termAttr  = tipSpan.getAttribute( 'data-term' )  || tipSpan.getAttribute( 'data-text' ) || '';
						var defAttr   = tipSpan.getAttribute( 'data-def'  )  || '';
						var tipAttr   = tipSpan.getAttribute( 'data-tip'  )  || '';  // legacy: popup text
						var glAttr    = parseInt( tipSpan.getAttribute( 'data-glossary' ) || '0', 10 ) || 0;
						tipGlossaryErr[1]( '' );
						if ( glAttr ) {
							tipGlossary[1]( true );
							tipGlossaryId[1]( glAttr );
							tipGlossaryTerm[1]( '' );
							ajaxPost( { action: 'citekit_glossary_lookup', id: glAttr }, function ( d ) {
								if ( d && d.success && d.data ) { tipGlossaryTerm[1]( d.data.term || '' ); }
								else { tipGlossaryTerm[1]( '' ); tipGlossaryErr[1]( __( 'The linked glossary term no longer exists. Saving will re-link or re-create it.', 'reference-manager' ) ); }
							} );
						} else {
							tipGlossary[1]( false ); tipGlossaryId[1]( 0 ); tipGlossaryTerm[1]( '' );
						}

						var isUnderline = ( styleAttr === 'dashed' || styleAttr === 'dotted' );
						origTipStyle.current = styleAttr;

						if ( isUnderline ) {
							tipStyle[1]( styleAttr );
							tipTerm[1]( termAttr || tipSpan.textContent || '' );
							// New attr: data-def. Legacy fallback: data-tip was popup in 3.1.0
							tipDefinition[1]( defAttr || tipAttr );
							tipSymbol[1]( '\u2020' );
							origTipKey.current = termAttr || tipSpan.textContent || '';
						} else {
							tipStyle[1]( 'symbol' );
							tipSymbol[1]( styleAttr );
							tipDefinition[1]( tipAttr );
							tipTerm[1]( '' );
							origTipKey.current = tipAttr;
						}
					} else {
						isEditing[1]( true );
						closeOthers( 'fn' );
						showFootnote[1]( true );
						sidebarFnOpen[1]( true );
						origFnText.current = fnSpan.getAttribute( 'data-fn' ) || '';
						loadFnContent( origFnText.current );
					}
				}

				editorDoc.addEventListener( 'click', onTokenClick, true );
				return function () { editorDoc.removeEventListener( 'click', onTokenClick, true ); };
			}, [ clientId ] );

			// ── Toolbar → insert mode ──────────────────────────────────────────

			function onCiteIconClick() {
				isEditing[1]( false );
				resetCite();
				closeOthers( 'cite' );
				var next = ! showCite[0];
				showCite[1]( next );
				sidebarCiteOpen[1]( next );
			}
			function onTipIconClick() {
				isEditing[1]( false );
				resetTip();
				closeOthers( 'tip' );
				// Pre-fill term field with current selection if user has one
				var selected = getSelectedText();
				if ( selected ) tipTerm[1]( selected );
				var next = ! showTooltip[0];
				showTooltip[1]( next );
				sidebarTipOpen[1]( next );
			}
			function onFnIconClick() {
				isEditing[1]( false );
				resetFn();
				closeOthers( 'fn' );
				var next = ! showFootnote[0];
				showFootnote[1]( next );
				sidebarFnOpen[1]( next );
			}

			// ── Actions ────────────────────────────────────────────────────────

			function triggerPostSave() {
				try {
					var dispatch = wp.data.dispatch( 'core/editor' );
					if ( dispatch && typeof dispatch.savePost === 'function' ) {
						dispatch.savePost();
					}
				} catch ( e ) {}
			}

	// Build the extras object from current state. Always passed when
			// saving from the sidebar (which exposes all fields).
			function currentCiteExtras() {
				return {
					source_type: citeSourceType[0] || 'webpage',
					journal:     citeJournal[0]    || '',
					journal_abbrev: citeJournalAbbrev[0] || '',
					volume:      citeVolume[0]     || '',
					issue:       citeIssue[0]      || '',
					pages:       citePages[0]      || '',
					publisher:   citePublisher[0]  || '',
					place:       citePlace[0]      || '',
					edition:     citeEdition[0]    || '',
					editor:      citeEditor[0]     || '',
					editor_type: citeEditorType[0] || '',
					version:     citeVersion[0]    || '',
					number:      citeNumber[0]     || '',
					genre:       citeGenre[0]      || '',
					doi:         citeDoi[0]        || '',
					model:       citeModel[0]      || '',
					prompt:      citePrompt[0]     || '',
					accessed:    citeAccessed[0]   || '',
					author_type: citeAuthorType[0] || '',
				};
			}

			function doInsertCitation() {
				var id     = citeId[0].trim() || generateId();
				var token  = '<span class="ck-cite-token" data-id="' + escAttr( id ) + '" contenteditable="false">[?]</span>\u200B';
				var offset = caretOffset.current;
				var current = String( props.attributes.content == null ? '' : props.attributes.content );
				var newContent = offset !== null ? insertIntoHTML( current, offset, token ) : current + token;
				saveCitationMeta(
					id, citeAuthor[0] || '', citeTitle[0] || '', citeYear[0] || '', citeUrl[0] || '',
					function () { setAttributes( { content: newContent } ); triggerPostSave(); },
					currentCiteExtras()
				);
				closeAllCite();
			}

			function doSaveCitation() {
				saveCitationMeta(
					citeId[0], citeAuthor[0], citeTitle[0], citeYear[0], citeUrl[0],
					function ( ok, d ) { noticeIfRefused( ok, d ); triggerPostSave(); closeAllCite(); },
					currentCiteExtras()
				);
			}
			function doDeleteCitation() {
				var id = citeId[0];
				var current = String( props.attributes.content == null ? '' : props.attributes.content );
				var parser = new DOMParser();
				var doc = parser.parseFromString( '<body>' + current + '</body>', 'text/html' );
				var spans = doc.querySelectorAll( '.ck-cite-token' );
				for ( var i = 0; i < spans.length; i++ ) {
					if ( spans[ i ].getAttribute( 'data-id' ) === id ) {
						spans[ i ].parentNode.removeChild( spans[ i ] );
						break;
					}
				}
				setAttributes( { content: doc.body.innerHTML } );
				triggerPostSave();
				closeAllCite();
			}

			// ── Add-source drawer bridge ────────────────────────────────────
			// The shared drawer (add-source.js) resolves a source and hands back
			// a normalized fields object; the caret/insert logic stays here.
			function extrasFrom( f ) {
				return {
					source_type:    f.source_type    || 'webpage',
					journal:        f.journal        || '',
					journal_abbrev: f.journal_abbrev || '',
					volume:         f.volume         || '',
					issue:          f.issue          || '',
					pages:          f.pages          || '',
					publisher:      f.publisher      || '',
					place:          f.place          || '',
					editor:         f.editor         || '',
					edition:        f.edition        || '',
					doi:            f.doi            || '',
					model:          f.model          || '',
					prompt:         f.prompt         || '',
					accessed:       f.accessed       || '',
				};
			}
			function fillCiteFromResolved( f ) {
				citeAuthor[1](        f.author         || '' );
				citeAuthorType[1](    f.author_type    || '' );
				citeTitle[1](         f.title          || '' );
				citeYear[1](          f.year ? String( f.year ) : '' );
				citeUrl[1](           f.url            || '' );
				citeSourceType[1](    f.source_type    || 'webpage' );
				citeJournal[1](       f.journal        || '' );
				citeJournalAbbrev[1]( f.journal_abbrev || '' );
				citeVolume[1](        f.volume         || '' );
				citeIssue[1](         f.issue          || '' );
				citePages[1](         f.pages          || '' );
				citePublisher[1](     f.publisher      || '' );
				citePlace[1](         f.place          || '' );
				citeEdition[1](       f.edition        || '' );
				citeEditor[1](        f.editor         || '' );
				citeEditorType[1](    f.editor_type    || '' );
				citeVersion[1](       f.version        || '' );
				citeNumber[1](        f.number         || '' );
				citeGenre[1](         f.genre          || '' );
				citeDoi[1](           f.doi            || '' );
				citeModel[1](         f.model          || '' );
				citePrompt[1](        f.prompt         || '' );
				citeAccessed[1](      f.accessed       || '' );
			}
			// Save a resolved source AND drop its [cite] token at the caret.
			function insertCitationFrom( f ) {
				var id      = ( f.id && String( f.id ).trim() ) || generateId();
				var token   = '<span class="ck-cite-token" data-id="' + escAttr( id ) + '" contenteditable="false">[?]</span>\u200B';
				var offset  = caretOffset.current;
				var current = String( props.attributes.content == null ? '' : props.attributes.content );
				var newContent = offset !== null ? insertIntoHTML( current, offset, token ) : current + token;
				fillCiteFromResolved( f );
				saveCitationMeta(
					id, f.author || '', f.title || '', f.year || '', f.url || '',
					function () { setAttributes( { content: newContent } ); triggerPostSave(); },
					extrasFrom( f )
				);
				closeAllCite();
			}
			// Save a resolved source to the library without inserting anything.
			function saveReferenceFrom( f ) {
				var id = ( f.id && String( f.id ).trim() ) || generateId();
				saveCitationMeta(
					id, f.author || '', f.title || '', f.year || '', f.url || '',
					function () {},
					extrasFrom( f )
				);
				closeAllCite();
			}
			function openCiteLookup() {
				if ( ! window.CiteKitAddSource ) return;
				window.CiteKitAddSource.open( {
					context: 'editor',
					onCite:  insertCitationFrom,
					onSave:  saveReferenceFrom,
				} );
			}

			// Tooltip: build token HTML from current state
			function buildTipToken() {
				var style = tipStyle[0];

				if ( style === 'symbol' ) {
					var marker = tipSymbol[0].trim() || '\u2020';
					var popup  = tipDefinition[0].trim();
					if ( ! popup ) return null;
					return '<span class="ck-tip-token" data-style="' + escAttr( marker )
					     + '" data-tip="' + escAttr( popup )
					     + '" contenteditable="false">' + escAttr( marker ) + '</span>';
				}

				// Underline modes: dashed or dotted
				// tip attribute = visible inline term; content = popup definition
				var term       = tipTerm[0].trim();
				var definition = tipDefinition[0].trim();
				if ( ! term ) return null;
				var glossaryId = ( tipGlossary[0] && tipGlossaryId[0] ) ? tipGlossaryId[0] : 0;
				return '<span class="ck-tip-token" data-style="' + escAttr( style )
				     + '" data-term="' + escAttr( term )
				     + '" data-def="'  + escAttr( definition )
				     + ( glossaryId ? '" data-glossary="' + glossaryId : '' )
				     + '" contenteditable="false">' + escAttr( term ) + '</span>';
			}

			/**
			 * Resolve the glossary link before a tooltip is written into content.
			 *
			 * Toggle off  → nothing to do (the token simply carries no data-glossary;
			 *               the glossary term, if any, is left untouched — never deleted).
			 * Toggle on   → ask the server to link: it reuses an existing term matched
			 *               by normalized name / slug / alias, otherwise creates one, and
			 *               (sync=1) writes the current definition to the linked term so
			 *               the two never diverge. The returned id lands in the token.
			 */
			function withGlossaryLink( next ) {
				if ( ! tipGlossary[0] || tipStyle[0] === 'symbol' ) { next(); return; }
				var term = tipTerm[0].trim();
				var def  = tipDefinition[0].trim();
				if ( ! term ) { next(); return; }
				tipGlossaryBusy[1]( true );
				tipGlossaryErr[1]( '' );
				ajaxPost( {
					action:     'citekit_glossary_link',
					id:         tipGlossaryId[0] || 0,
					term:       term,
					definition: def,
					sync:       1,
				}, function ( d ) {
					tipGlossaryBusy[1]( false );
					if ( d && d.success && d.data && d.data.id ) {
						tipGlossaryId[1]( d.data.id );
						tipGlossaryTerm[1]( d.data.term || term );
						// Pass the id explicitly: state updates above are async.
						next( d.data.id );
					} else {
						tipGlossaryErr[1]( ( d && d.data && d.data.message ) || __( 'Could not add this term to the glossary.', 'reference-manager' ) );
					}
				} );
			}

			// buildTipToken reads state; when a fresh id arrives from the link call we
			// stamp it directly so the token written now carries it.
			function tokenWithGlossary( id ) {
				var token = buildTipToken();
				if ( ! token ) return null;
				if ( id && token.indexOf( 'data-glossary=' ) === -1 ) {
					token = token.replace( '" contenteditable="false">', '" data-glossary="' + id + '" contenteditable="false">' );
				}
				return token;
			}

			function doInsertTooltip() {
				withGlossaryLink( function ( glossaryId ) {
					var token = tokenWithGlossary( glossaryId );
					if ( ! token ) return;
					token += '\u200B';
					var offset = caretOffset.current;
					var current = String( props.attributes.content == null ? '' : props.attributes.content );
					setAttributes( { content: offset !== null ? insertIntoHTML( current, offset, token ) : current + token } );
					closeAllTip();
					setTimeout( triggerPostSave, 0 );
				} );
			}

			function doSaveTooltip() {
				withGlossaryLink( function ( glossaryId ) { doSaveTooltipToken( tokenWithGlossary( glossaryId ) ); } );
			}

			function doSaveTooltipToken( token ) {
				if ( ! token ) return;

				try {
					var current = String( props.attributes.content == null ? '' : props.attributes.content );
					var parser  = new DOMParser();
					var doc     = parser.parseFromString( '<body>' + current + '</body>', 'text/html' );
					var spans   = doc.querySelectorAll( '.ck-tip-token' );
					var updated = false;

					for ( var i = 0; i < spans.length; i++ ) {
						var s = spans[ i ];
						var sStyle = s.getAttribute( 'data-style' ) || s.getAttribute( 'data-marker' ) || '';
						// Match key: underline → term; symbol → tip
						var sKey;
						if ( sStyle === 'dashed' || sStyle === 'dotted' ) {
							sKey = s.getAttribute( 'data-term' ) || s.getAttribute( 'data-text' ) || s.textContent || '';
						} else {
							sKey = s.getAttribute( 'data-tip' ) || '';
						}
						if ( sStyle === origTipStyle.current && sKey === origTipKey.current ) {
							var tmp = doc.createElement( 'div' );
							tmp.innerHTML = token;
							var newSpan = tmp.firstChild;
							s.parentNode.replaceChild( newSpan, s );
							updated = true;
							break;
						}
					}

					if ( updated ) {
						setAttributes( { content: doc.body.innerHTML } );
						triggerPostSave();
					}
				} catch ( err ) {}

				closeAllTip();
			}

			function doDeleteTooltip() {
				var current = String( props.attributes.content == null ? '' : props.attributes.content );
				var parser = new DOMParser();
				var doc = parser.parseFromString( '<body>' + current + '</body>', 'text/html' );
				var spans = doc.querySelectorAll( '.ck-tip-token' );
				for ( var i = 0; i < spans.length; i++ ) {
					var s = spans[ i ];
					var sStyle = s.getAttribute( 'data-style' ) || s.getAttribute( 'data-marker' ) || '';
					var sKey;
					if ( sStyle === 'dashed' || sStyle === 'dotted' ) {
						sKey = s.getAttribute( 'data-term' ) || s.getAttribute( 'data-text' ) || s.textContent || '';
					} else {
						sKey = s.getAttribute( 'data-tip' ) || '';
					}
					if ( sStyle === origTipStyle.current && sKey === origTipKey.current ) {
						s.parentNode.removeChild( s );
						break;
					}
				}
				setAttributes( { content: doc.body.innerHTML } );
				triggerPostSave();
				closeAllTip();
			}

			// Footnote image (premium): compose an optional <figure> into the note,
			// and split it back out for editing. The figure lives in the note HTML
			// (data-fn); wp_kses_post permits figure/img/figcaption on render.
			function fnFigureHtml() {
				var url = fnImg[0].trim();
				if ( ! url ) return '';
				var fig = '<figure class="ck-fn-figure"><img src="' + escAttr( url ) + '" alt="' + escAttr( fnAlt[0].trim() ) + '" />';
				var cap = fnCap[0].trim();
				if ( cap ) fig += '<figcaption>' + escAttr( cap ) + '</figcaption>';
				return fig + '</figure>';
			}
			function fnFullContent() {
				var t = fnText[0].trim();
				var fig = fnFigureHtml();
				return fig ? ( t ? t + fig : fig ) : t;
			}
			function fnDecode( s ) {
				var ta = document.createElement( 'textarea' );
				ta.innerHTML = s;
				return ta.value;
			}
			function loadFnContent( raw ) {
				var m = raw.match( /^([\s\S]*?)(<figure class="ck-fn-figure">[\s\S]*<\/figure>)\s*$/i );
				if ( m ) {
					fnText[1]( m[1].trim() );
					var fig = m[2];
					var im = fig.match( /<img[^>]*\bsrc="([^"]*)"/i );
					var am = fig.match( /<img[^>]*\balt="([^"]*)"/i );
					var cm = fig.match( /<figcaption>([\s\S]*?)<\/figcaption>/i );
					fnImg[1]( im ? fnDecode( im[1] ) : '' );
					fnAlt[1]( am ? fnDecode( am[1] ) : '' );
					fnCap[1]( cm ? fnDecode( cm[1] ) : '' );
					fnShowImg[1]( true );
				} else {
					fnText[1]( raw );
					fnImg[1]( '' ); fnAlt[1]( '' ); fnCap[1]( '' ); fnShowImg[1]( false );
				}
			}
	

			// Footnote actions
			function buildFnToken( text ) {
				return '<span class="ck-fn-token" data-fn="' + escAttr( text )
				     + '" contenteditable="false">?</span>';
			}

			function doInsertFootnote() {
				var text = fnFullContent();
				if ( ! text ) return;
				var token = buildFnToken( text ) + '\u200B';
				var offset = caretOffset.current;
				var current = String( props.attributes.content == null ? '' : props.attributes.content );
				setAttributes( { content: offset !== null ? insertIntoHTML( current, offset, token ) : current + token } );
				closeAllFn();
				setTimeout( triggerPostSave, 0 );
			}

			function doSaveFootnote() {
				var text = fnFullContent();
				if ( ! text ) return;

				try {
					var current = String( props.attributes.content == null ? '' : props.attributes.content );
					var parser  = new DOMParser();
					var doc     = parser.parseFromString( '<body>' + current + '</body>', 'text/html' );
					var spans   = doc.querySelectorAll( '.ck-fn-token' );
					var updated = false;

					for ( var i = 0; i < spans.length; i++ ) {
						var s = spans[ i ];
						if ( s.getAttribute( 'data-fn' ) === origFnText.current ) {
							s.setAttribute( 'data-fn', text );
							updated = true;
							break;
						}
					}

					if ( updated ) {
						setAttributes( { content: doc.body.innerHTML } );
						triggerPostSave();
					}
				} catch ( err ) {}

				closeAllFn();
			}

			function doDeleteFootnote() {
				var current = String( props.attributes.content == null ? '' : props.attributes.content );
				var parser = new DOMParser();
				var doc = parser.parseFromString( '<body>' + current + '</body>', 'text/html' );
				var spans = doc.querySelectorAll( '.ck-fn-token' );
				for ( var i = 0; i < spans.length; i++ ) {
					if ( spans[ i ].getAttribute( 'data-fn' ) === origFnText.current ) {
						spans[ i ].parentNode.removeChild( spans[ i ] );
						break;
					}
				}
				setAttributes( { content: doc.body.innerHTML } );
				triggerPostSave();
				closeAllFn();
			}

			// ── Popover onClose handlers ──────────────────────────────────────

			function onCitePopoverClose() { showCite[1]( false ); }
			function onTipPopoverClose()  { showTooltip[1]( false ); }
			function onFnPopoverClose()   { showFootnote[1]( false ); }

			// ── Labels ────────────────────────────────────────────────────────
			var isEdit = isEditing[0];

			var citeFormTitle = isEdit ? __( 'Edit CiteKit Citation', 'reference-manager' ) : __( 'Insert CiteKit Citation', 'reference-manager' );
			var citeBtn       = isEdit ? __( 'Save', 'reference-manager' ) : __( 'Insert', 'reference-manager' );
			var citeOnClick   = isEdit ? doSaveCitation : doInsertCitation;

			var tipFormTitle  = isEdit ? __( 'Edit CiteKit Tooltip', 'reference-manager' ) : __( 'Insert CiteKit Tooltip', 'reference-manager' );
			var tipBtn        = isEdit ? __( 'Save', 'reference-manager' ) : __( 'Insert', 'reference-manager' );
			var tipOnClick    = isEdit ? doSaveTooltip : doInsertTooltip;

			var fnFormTitle   = isEdit ? __( 'Edit Footnote', 'reference-manager' ) : __( 'Insert Footnote', 'reference-manager' );
			var fnBtn         = isEdit ? __( 'Save', 'reference-manager' ) : __( 'Insert', 'reference-manager' );
			var fnOnClick     = isEdit ? doSaveFootnote : doInsertFootnote;

			// Build tooltip popover body conditionally based on style
			function renderCiteSearch() {
				if ( isEditing[0] ) return null;
				return el( Fragment, null,
					el( 'div', { className: 'ck-lookup-launch' },
						el( Button, {
							variant: 'secondary',
							className: 'ck-lookup-btn',
							onClick: openCiteLookup,
						}, __( 'Look up a source \u2014 DOI, ISBN, PubMed, URL, AI', 'reference-manager' ) )
					),
					// In-post library search is Premium; the lookup above stays free.
					PREMIUM && el( TextControl, {
						label: __( 'Search your library', 'reference-manager' ),
						placeholder: __( 'Type to search references\u2026', 'reference-manager' ),
						value: citeSearch[0],
						onChange: function ( v ) {
							citeSearch[1]( v );
							clearTimeout( citeSearchTimer.current );
							if ( v.length >= 2 ) {
								citeSearchTimer.current = setTimeout( function () {
									searchRefs( v, function ( results ) { citeSearchResults[1]( results ); } );
								}, 300 );
							} else {
								citeSearchResults[1]( [] );
							}
						},
						__nextHasNoMarginBottom: true,
					} ),
					PREMIUM && citeSearchResults[0].length > 0 && el( 'div', { className: 'ck-search-results' },
						citeSearchResults[0].map( function ( ref ) {
							return el( 'button', {
								key: ref.uuid, type: 'button', className: 'ck-search-result',
								onClick: function () {
									citeId[1]( ref.uuid );
									citeAuthor[1]( ref.author || '' );
									citeAuthorType[1]( ref.author_type || '' );
									citeTitle[1]( ref.title || '' );
									citeYear[1]( ref.year || '' );
									citeUrl[1]( ref.url || '' );
									citeSourceType[1]( ref.source_type || 'webpage' );
									citeJournal[1]( ref.journal || '' );
									citeJournalAbbrev[1]( ref.journal_abbrev || '' );
									citeVolume[1]( ref.volume || '' );
									citeIssue[1]( ref.issue || '' );
									citePages[1]( ref.pages || '' );
									citePublisher[1]( ref.publisher || '' );
									citePlace[1]( ref.place || '' );
									citeEdition[1]( ref.edition || '' );
									citeEditor[1]( ref.editor || '' );
									citeEditorType[1]( ref.editor_type || '' );
									citeDoi[1]( ref.doi || '' );
									citeModel[1]( ref.model || '' );
									citePrompt[1]( ref.prompt || '' );
									citeAccessed[1]( ref.accessed || '' );
									citeSearchResults[1]( [] );
									citeSearch[1]( '' );
								}
							},
								el( 'span', { className: 'ck-sr-title' }, ref.title || '(untitled)' ),
								el( 'span', { className: 'ck-sr-meta' },
									( ref.author || '' ) + ( ref.year ? ' (' + ref.year + ')' : '' )
								)
							);
						} )
					)
				);
			}

			function renderTooltipFields() {
				var style = tipStyle[0];
				var isSymbol = ( style === 'symbol' );

				return el( Fragment, null,
					el( SelectControl, {
						label:   __( 'Style', 'reference-manager' ),
						value:   style,
						options: TOOLTIP_STYLES,
						onChange: function ( v ) { tipStyle[1]( v ); },
						__nextHasNoMarginBottom: true,
					} ),
					isSymbol
						? el( TextControl, {
							label:       __( 'Symbol marker', 'reference-manager' ),
							help:        __( 'e.g. *, †, ‡, §, ¶', 'reference-manager' ),
							placeholder: '\u2020',
							value:       tipSymbol[0],
							onChange:    function ( v ) { tipSymbol[1]( v.slice( 0, 10 ) ); },
							__nextHasNoMarginBottom: true,
						} )
						: el( TextControl, {
							label:       __( 'Term', 'reference-manager' ),
							help:        __( 'The word or phrase shown underlined in the post.', 'reference-manager' ),
							placeholder: __( 'e.g. FOSS', 'reference-manager' ),
							value:       tipTerm[0],
							onChange:    function ( v ) { tipTerm[1]( v ); },
							__nextHasNoMarginBottom: true,
						} ),
					ContentField( {
						label:       isSymbol ? __( 'Popup text', 'reference-manager' ) : __( 'Definition', 'reference-manager' ),
						placeholder: isSymbol ? __( 'Aside or note shown on hover\u2026', 'reference-manager' ) : __( 'Definition or explanation shown on hover\u2026', 'reference-manager' ),
						value:       tipDefinition[0],
						onChange:    function ( v ) { tipDefinition[1]( v ); },
						rows: 3,
						__nextHasNoMarginBottom: true,
					} ),
					! isSymbol && renderGlossaryToggle()
				);
			}

			// "Add to Glossary" — the bridge between a contextual tooltip and a reusable Glossary Term.
			function renderGlossaryToggle() {
				var linked  = tipGlossary[0] && tipGlossaryId[0] > 0;
				var editUrl = ( window.citekitAjax && window.citekitAjax.ajax_url )
					? window.citekitAjax.ajax_url.replace( /admin-ajax\.php.*$/, 'admin.php?page=citekit-glossary&edit=' + tipGlossaryId[0] )
					: '';
				return el( 'div', { className: 'ck-glossary-toggle', style: { marginTop: '10px', paddingTop: '10px', borderTop: '1px solid #e0e0e0' } },
					el( ToggleControl, {
						label:   __( 'Add to Glossary', 'reference-manager' ),
						help:    tipGlossary[0]
							? ( linked
								? __( 'Saving updates the linked glossary definition to match this tooltip.', 'reference-manager' )
								: __( 'On save, CiteKit links this term to an existing glossary term with the same name, or creates one.', 'reference-manager' ) )
							: __( 'Off: this stays a tooltip only. Turning it on makes the definition a reusable glossary term.', 'reference-manager' ),
						checked: tipGlossary[0],
						onChange: function ( v ) {
							tipGlossary[1]( v );
							tipGlossaryErr[1]( '' );
							// Off removes the link only; the glossary term itself is kept.
						},
						__nextHasNoMarginBottom: true
					} ),
					linked && el( 'div', { className: 'ck-glossary-linked', style: { marginTop: '6px', fontSize: '12px', color: '#50575e' } },
						__( 'Linked to: ', 'reference-manager' ),
						el( 'strong', null, tipGlossaryTerm[0] || ( '#' + tipGlossaryId[0] ) ),
						editUrl && el( 'a', { href: editUrl, target: '_blank', rel: 'noopener', style: { marginLeft: '8px' } }, __( 'View glossary term', 'reference-manager' ) )
					),
					tipGlossaryErr[0] && el( 'div', { className: 'ck-glossary-error', style: { marginTop: '6px', fontSize: '12px', color: '#b32d2e' } }, tipGlossaryErr[0] )
				);
			}

			var tipInsertDisabled = tipGlossaryBusy[0] || ( ( tipStyle[0] === 'symbol' )
				? ! tipDefinition[0].trim()
				: ! tipTerm[0].trim() );

			return el( Fragment, null,
				el( BlockEdit, props ),

				el( BlockControls, null,
					el( ToolbarGroup, null,
						el( ToolbarButton, { icon: iconCite,     label: citeFormTitle, isActive: showCite[0],     onClick: onCiteIconClick } ),
						el( ToolbarButton, { icon: iconTooltip,  label: tipFormTitle,  isActive: showTooltip[0],  onClick: onTipIconClick  } ),
						el( ToolbarButton, { icon: iconFootnote, label: fnFormTitle,   isActive: showFootnote[0], onClick: onFnIconClick   } )
					),

					// ── Citation popover ───────────────────────────────────────
					showCite[0] && el( Popover, {
						className: 'ck-toolbar-popover',
						onClose: onCitePopoverClose,
						focusOnMount: 'firstElement',
						placement: 'bottom',
					},
						el( 'div', { className: 'ck-popover-inner' },
							el( 'div', { className: 'ck-popover-title' }, citeFormTitle ),
							renderCiteSearch(),
							el( TextControl, { label: __( 'Citation ID', 'reference-manager' ), placeholder: 'e.g. who-2024', value: citeId[0], disabled: isEdit, onChange: function ( v ) { citeId[1]( v ); }, __nextHasNoMarginBottom: true } ),
							el( 'div', { className: 'ck-popover-row' },
								el( TextControl, { label: __( 'Author', 'reference-manager' ), placeholder: 'Last, First', value: citeAuthor[0], onChange: function ( v ) { citeAuthor[1]( v ); }, __nextHasNoMarginBottom: true } ),
								el( SelectControl, { label: __( 'Author type', 'reference-manager' ), help: __( 'A comma marks a person: Smith, Jane', 'reference-manager' ), value: citeAuthorType[0], options: [ { label: __( 'Not specified', 'reference-manager' ), value: '' }, { label: __( 'Person', 'reference-manager' ), value: 'person' }, { label: __( 'Organization', 'reference-manager' ), value: 'organization' } ], onChange: function ( v ) { citeAuthorType[1]( v ); }, __nextHasNoMarginBottom: true } ),
								el( TextControl, { label: __( 'Title', 'reference-manager' ), placeholder: __( 'Source title', 'reference-manager' ), value: citeTitle[0], onChange: function ( v ) { citeTitle[1]( v ); }, __nextHasNoMarginBottom: true } )
							),
							el( 'div', { className: 'ck-popover-row' },
								el( TextControl, { label: __( 'Year', 'reference-manager' ), placeholder: '2024', value: citeYear[0], onChange: function ( v ) { citeYear[1]( v ); }, __nextHasNoMarginBottom: true } ),
								el( TextControl, { label: __( 'URL', 'reference-manager' ), placeholder: 'https://\u2026', value: citeUrl[0], onChange: function ( v ) { citeUrl[1]( v ); }, __nextHasNoMarginBottom: true } )
							),
							el( 'div', { className: 'ck-popover-actions' },
								el( Button, { variant: 'tertiary', onClick: closeAllCite }, __( 'Cancel', 'reference-manager' ) ),
								isEdit && el( Button, { variant: 'tertiary', isDestructive: true, onClick: doDeleteCitation }, __( 'Delete', 'reference-manager' ) ),
								el( Button, { variant: 'primary', onClick: citeOnClick }, citeBtn )
							)
						)
					),

					// ── Tooltip popover ─────────────────────────────────────────
					showTooltip[0] && el( Popover, {
						className: 'ck-toolbar-popover',
						onClose: onTipPopoverClose,
						focusOnMount: 'firstElement',
						placement: 'bottom',
					},
						el( 'div', { className: 'ck-popover-inner' },
							el( 'div', { className: 'ck-popover-title' }, tipFormTitle ),
							renderTooltipFields(),
							el( 'div', { className: 'ck-popover-actions' },
								el( Button, { variant: 'tertiary', onClick: closeAllTip }, __( 'Cancel', 'reference-manager' ) ),
								isEdit && el( Button, { variant: 'tertiary', isDestructive: true, onClick: doDeleteTooltip }, __( 'Delete', 'reference-manager' ) ),
								el( Button, { variant: 'primary', disabled: tipInsertDisabled, onClick: tipOnClick }, tipBtn )
							)
						)
					),

					// ── Footnote popover ────────────────────────────────────────
					showFootnote[0] && el( Popover, {
						className: 'ck-toolbar-popover',
						onClose: onFnPopoverClose,
						focusOnMount: 'firstElement',
						placement: 'bottom',
					},
						el( 'div', { className: 'ck-popover-inner' },
							el( 'div', { className: 'ck-popover-title' }, fnFormTitle ),
							ContentField( {
								label:       __( 'Footnote text', 'reference-manager' ),
								placeholder: __( 'Note, commentary, or aside\u2026', 'reference-manager' ),
								help:        __( 'Shown on hover and in the Footnotes list at the end of the post.', 'reference-manager' ),
								value:       fnText[0],
								onChange:    function ( v ) { fnText[1]( v ); },
								rows: 4,
								__nextHasNoMarginBottom: true,
							} ),
	
							el( 'div', { className: 'ck-popover-actions' },
								el( Button, { variant: 'tertiary', onClick: closeAllFn }, __( 'Cancel', 'reference-manager' ) ),
								isEdit && el( Button, { variant: 'tertiary', isDestructive: true, onClick: doDeleteFootnote }, __( 'Delete', 'reference-manager' ) ),
								el( Button, { variant: 'primary', disabled: ! fnText[0].trim() && ! fnImg[0].trim(), onClick: fnOnClick }, fnBtn )
							)
						)
					)
				),

				// ── Inspector sidebar panels ───────────────────────────────────
				el( InspectorControls, null,

el( PanelBody, {
						title:     citeFormTitle,
						className: 'ck-inspector-panel',
						opened:    sidebarCiteOpen[0],
						onToggle:  function ( next ) {
							sidebarCiteOpen[1]( next );
							if ( ! next ) { showCite[1]( false ); isEditing[1]( false ); resetCite(); }
						},
					},
						el( 'div', { className: 'ck-sidebar-fields' },
							renderCiteSearch(),
							el( TextControl, { label: __( 'Citation ID', 'reference-manager' ), placeholder: 'e.g. who-2024', value: citeId[0], disabled: isEdit, onChange: function ( v ) { citeId[1]( v ); }, __nextHasNoMarginBottom: true } ),

							el( SelectControl, {
								label:    __( 'Source type', 'reference-manager' ),
								value:    citeSourceType[0],
								options: [
									{ label: __( 'Web page',        'reference-manager' ), value: 'webpage' },
									{ label: __( 'Journal article', 'reference-manager' ), value: 'journal-article' },
									{ label: __( 'Book',            'reference-manager' ), value: 'book' },
									{ label: __( 'Book chapter',    'reference-manager' ), value: 'chapter' },
									{ label: __( 'Report',          'reference-manager' ), value: 'report' },
									{ label: __( 'News article',    'reference-manager' ), value: 'news' },
									{ label: __( 'Thesis',          'reference-manager' ), value: 'thesis' },
									{ label: __( 'AI / LLM',        'reference-manager' ), value: 'ai' },
									{ label: __( 'Dataset',         'reference-manager' ), value: 'dataset' },
									{ label: __( 'Standard',        'reference-manager' ), value: 'standard' },
									{ label: __( 'Video',           'reference-manager' ), value: 'video' },
									{ label: __( 'Social post',     'reference-manager' ), value: 'social' },
									{ label: __( 'Wiki article',    'reference-manager' ), value: 'wiki' },
									{ label: __( 'Code repository', 'reference-manager' ), value: 'code' },
								],
								onChange: function ( v ) {
									// Clear fields not used by the new type.
									// Keeps the stored row coherent — a Book has no business
									// having a stale volume value sitting on it.
									var fieldsByType = {
										'webpage':         [],
										'journal-article': [ 'journal', 'journal_abbrev', 'volume', 'issue', 'pages', 'doi' ],
										'book':            [ 'editor', 'publisher', 'place', 'edition' ],
										'chapter':         [ 'editor', 'journal', 'publisher', 'place', 'pages', 'edition' ],
										'report':          [ 'publisher', 'place' ],
										'news':            [ 'journal' ],
										'thesis':          [ 'publisher', 'place' ],
										'ai':              [ 'model', 'prompt', 'accessed' ],
						'dataset':         [ 'publisher', 'version', 'doi' ],
										'standard':        [ 'publisher', 'number' ],
										'video':           [ 'journal', 'genre', 'accessed' ],
										'social':          [ 'journal', 'number', 'accessed' ],
										'wiki':            [ 'journal', 'version', 'accessed' ],
										'code':            [ 'journal', 'version', 'doi', 'accessed' ],
									};
									var keep = fieldsByType[ v ] || [];
									if ( keep.indexOf( 'journal'   ) === -1 ) citeJournal[1]( '' );
									if ( keep.indexOf( 'journal_abbrev' ) === -1 ) citeJournalAbbrev[1]( '' );
									if ( keep.indexOf( 'volume'    ) === -1 ) citeVolume[1]( '' );
									if ( keep.indexOf( 'issue'     ) === -1 ) citeIssue[1]( '' );
									if ( keep.indexOf( 'pages'     ) === -1 ) citePages[1]( '' );
									if ( keep.indexOf( 'publisher' ) === -1 ) citePublisher[1]( '' );
									if ( keep.indexOf( 'place'     ) === -1 ) citePlace[1]( '' );
									if ( keep.indexOf( 'edition'   ) === -1 ) citeEdition[1]( '' );
									if ( keep.indexOf( 'editor'    ) === -1 ) { citeEditor[1]( '' ); citeEditorType[1]( '' ); }
									if ( keep.indexOf( 'doi'       ) === -1 ) citeDoi[1]( '' );
									if ( keep.indexOf( 'model'     ) === -1 ) citeModel[1]( '' );
									if ( keep.indexOf( 'prompt'    ) === -1 ) citePrompt[1]( '' );
									if ( keep.indexOf( 'accessed'  ) === -1 ) citeAccessed[1]( '' );
									if ( keep.indexOf( 'version'   ) === -1 ) citeVersion[1]( '' );
									if ( keep.indexOf( 'number'    ) === -1 ) citeNumber[1]( '' );
									if ( keep.indexOf( 'genre'     ) === -1 ) citeGenre[1]( '' );
									citeSourceType[1]( v );
								},
								__nextHasNoMarginBottom: true,
							} ),

							el( TextControl, { label: __( 'Author(s)', 'reference-manager' ), placeholder: __( 'Smith, J.; Doe, A.', 'reference-manager' ), value: citeAuthor[0], onChange: function ( v ) { citeAuthor[1]( v ); }, __nextHasNoMarginBottom: true } ),
							el( SelectControl, { label: __( 'Author type', 'reference-manager' ), help: __( 'A comma marks a person: Smith, Jane', 'reference-manager' ), value: citeAuthorType[0], options: [ { label: __( 'Not specified', 'reference-manager' ), value: '' }, { label: __( 'Person', 'reference-manager' ), value: 'person' }, { label: __( 'Organization', 'reference-manager' ), value: 'organization' } ], onChange: function ( v ) { citeAuthorType[1]( v ); }, __nextHasNoMarginBottom: true } ),
							el( TextControl, { label: __( 'Title', 'reference-manager' ), placeholder: __( 'Source title', 'reference-manager' ), value: citeTitle[0], onChange: function ( v ) { citeTitle[1]( v ); }, __nextHasNoMarginBottom: true } ),
							el( 'div', { className: 'ck-sidebar-row' },
								el( TextControl, { label: __( 'Year', 'reference-manager' ), placeholder: '2024', value: citeYear[0], onChange: function ( v ) { citeYear[1]( v ); }, __nextHasNoMarginBottom: true } ),
								el( TextControl, { label: __( 'URL', 'reference-manager' ), placeholder: 'https://\u2026', value: citeUrl[0], onChange: function ( v ) { citeUrl[1]( v ); }, __nextHasNoMarginBottom: true } )
							),

							// Type-specific extras. Each control renders only when relevant.
							( citeSourceType[0] === 'journal-article' || citeSourceType[0] === 'chapter' || citeSourceType[0] === 'news' ) && el( TextControl, {
								label: citeSourceType[0] === 'news'
									? __( 'Newspaper', 'reference-manager' )
									: citeSourceType[0] === 'chapter'
										? __( 'Book title', 'reference-manager' )
										: __( 'Journal', 'reference-manager' ),
								value: citeJournal[0],
								onChange: function ( v ) { citeJournal[1]( v ); },
								__nextHasNoMarginBottom: true,
							} ),
							citeSourceType[0] === 'journal-article' && el( TextControl, {
								label: __( 'Journal abbreviation', 'reference-manager' ),
								placeholder: __( 'e.g. J Open Sci', 'reference-manager' ),
								help: __( 'Used by IEEE, Vancouver, and AMA; falls back to the full journal name.', 'reference-manager' ),
								value: citeJournalAbbrev[0],
								onChange: function ( v ) { citeJournalAbbrev[1]( v ); },
								__nextHasNoMarginBottom: true,
							} ),
							citeSourceType[0] === 'journal-article' && el( 'div', { className: 'ck-sidebar-row' },
								el( TextControl, { label: __( 'Volume', 'reference-manager' ), value: citeVolume[0], onChange: function ( v ) { citeVolume[1]( v ); }, __nextHasNoMarginBottom: true } ),
								el( TextControl, { label: __( 'Issue', 'reference-manager' ),  value: citeIssue[0],  onChange: function ( v ) { citeIssue[1]( v ); },  __nextHasNoMarginBottom: true } )
							),
							( citeSourceType[0] === 'journal-article' || citeSourceType[0] === 'chapter' ) && el( TextControl, {
								label: __( 'Pages', 'reference-manager' ),
								placeholder: '45-60',
								value: citePages[0],
								onChange: function ( v ) { citePages[1]( v ); },
								__nextHasNoMarginBottom: true,
							} ),
							citeSourceType[0] === 'journal-article' && el( TextControl, {
								label: __( 'DOI', 'reference-manager' ),
								placeholder: '10.1000/example',
								value: citeDoi[0],
								onChange: function ( v ) { citeDoi[1]( v ); },
								__nextHasNoMarginBottom: true,
							} ),
							( citeSourceType[0] === 'book' || citeSourceType[0] === 'chapter' || citeSourceType[0] === 'report' || citeSourceType[0] === 'thesis' ) && el( TextControl, {
								label: __( 'Publisher', 'reference-manager' ),
								value: citePublisher[0],
								onChange: function ( v ) { citePublisher[1]( v ); },
								__nextHasNoMarginBottom: true,
							} ),
							( citeSourceType[0] === 'book' || citeSourceType[0] === 'chapter' || citeSourceType[0] === 'report' || citeSourceType[0] === 'thesis' ) && el( TextControl, {
								label: __( 'Place', 'reference-manager' ),
								value: citePlace[0],
								onChange: function ( v ) { citePlace[1]( v ); },
								__nextHasNoMarginBottom: true,
							} ),
							( citeSourceType[0] === 'book' || citeSourceType[0] === 'chapter' ) && el( TextControl, {
								label: __( 'Editor(s)', 'reference-manager' ),
								help: __( 'Separate multiple editors with a semicolon.', 'reference-manager' ),
								value: citeEditor[0],
								onChange: function ( v ) { citeEditor[1]( v ); },
								__nextHasNoMarginBottom: true,
							} ),
							[ 'wiki', 'code', 'dataset', 'ai' ].indexOf( citeSourceType[0] ) !== -1 && el( TextControl, {
								label: __( 'Version / revision', 'reference-manager' ),
								help: __( 'A wiki revision id, a commit or tag, a dataset version.', 'reference-manager' ),
								value: citeVersion[0],
								onChange: function ( v ) { citeVersion[1]( v ); },
								__nextHasNoMarginBottom: true,
							} ),
							[ 'social', 'standard' ].indexOf( citeSourceType[0] ) !== -1 && el( TextControl, {
								label: __( 'Number', 'reference-manager' ),
								help: __( 'A post id, or a standard number.', 'reference-manager' ),
								value: citeNumber[0],
								onChange: function ( v ) { citeNumber[1]( v ); },
								__nextHasNoMarginBottom: true,
							} ),
							[ 'video', 'thesis' ].indexOf( citeSourceType[0] ) !== -1 && el( TextControl, {
								label: __( 'Genre / format', 'reference-manager' ),
								value: citeGenre[0],
								onChange: function ( v ) { citeGenre[1]( v ); },
								__nextHasNoMarginBottom: true,
							} ),
							( citeSourceType[0] === 'book' || citeSourceType[0] === 'chapter' ) && el( SelectControl, {
								label: __( 'Editor type', 'reference-manager' ),
								help: __( 'A comma marks a person: Smith, Jane', 'reference-manager' ),
								value: citeEditorType[0],
								options: [
									{ label: __( 'Not specified', 'reference-manager' ), value: '' },
									{ label: __( 'Person', 'reference-manager' ), value: 'person' },
									{ label: __( 'Organization', 'reference-manager' ), value: 'organization' },
								],
								onChange: function ( v ) { citeEditorType[1]( v ); },
								__nextHasNoMarginBottom: true,
							} ),
							( citeSourceType[0] === 'book' || citeSourceType[0] === 'chapter' ) && el( TextControl, {
								label: __( 'Edition', 'reference-manager' ),
								placeholder: '2nd',
								value: citeEdition[0],
								onChange: function ( v ) { citeEdition[1]( v ); },
								__nextHasNoMarginBottom: true,
							} ),

							citeSourceType[0] === 'ai' && el( TextControl, {
								label: __( 'Model', 'reference-manager' ),
								placeholder: __( 'e.g. GPT-4', 'reference-manager' ),
								value: citeModel[0],
								onChange: function ( v ) { citeModel[1]( v ); },
								__nextHasNoMarginBottom: true,
							} ),
							citeSourceType[0] === 'ai' && el( TextControl, {
								label: __( 'Date accessed', 'reference-manager' ),
								placeholder: 'YYYY-MM-DD',
								help: __( 'When you used the tool. Shown as an access date in styles that need one.', 'reference-manager' ),
								value: citeAccessed[0],
								onChange: function ( v ) { citeAccessed[1]( v ); },
								__nextHasNoMarginBottom: true,
							} ),
							citeSourceType[0] === 'ai' && el( TextControl, {
								label: __( 'Prompt', 'reference-manager' ),
								help: __( 'Optional. Used by MLA.', 'reference-manager' ),
								value: citePrompt[0],
								onChange: function ( v ) { citePrompt[1]( v ); },
								__nextHasNoMarginBottom: true,
							} ),

							el( Button, { variant: 'primary', onClick: citeOnClick, style: { width: '100%', justifyContent: 'center', marginTop: '8px' } }, citeBtn ),
							isEdit && el( Button, { variant: 'tertiary', isDestructive: true, onClick: doDeleteCitation, style: { width: '100%', justifyContent: 'center', marginTop: '4px' } }, __( 'Delete citation', 'reference-manager' ) )
						)
					),

					el( PanelBody, {
						title:     tipFormTitle,
						className: 'ck-inspector-panel',
						opened:    sidebarTipOpen[0],
						onToggle:  function ( next ) {
							sidebarTipOpen[1]( next );
							if ( ! next ) { showTooltip[1]( false ); isEditing[1]( false ); resetTip(); }
						},
					},
						el( 'div', { className: 'ck-sidebar-fields' },
							renderTooltipFields(),
							el( Button, { variant: 'primary', disabled: tipInsertDisabled, onClick: tipOnClick, style: { width: '100%', justifyContent: 'center', marginTop: '8px' } }, tipBtn ),
							isEdit && el( Button, { variant: 'tertiary', isDestructive: true, onClick: doDeleteTooltip, style: { width: '100%', justifyContent: 'center', marginTop: '4px' } }, __( 'Delete tooltip', 'reference-manager' ) )
						)
					),

					el( PanelBody, {
						title:     fnFormTitle,
						className: 'ck-inspector-panel',
						opened:    sidebarFnOpen[0],
						onToggle:  function ( next ) {
							sidebarFnOpen[1]( next );
							if ( ! next ) { showFootnote[1]( false ); isEditing[1]( false ); resetFn(); }
						},
					},
						el( 'div', { className: 'ck-sidebar-fields' },
							ContentField( {
								label:       __( 'Footnote text', 'reference-manager' ),
								placeholder: __( 'Note, commentary, or aside\u2026', 'reference-manager' ),
								help:        __( 'Shown on hover and in the Footnotes list at the end of the post.', 'reference-manager' ),
								value:       fnText[0],
								onChange:    function ( v ) { fnText[1]( v ); },
								rows: 4,
								__nextHasNoMarginBottom: true,
							} ),
	
							el( Button, { variant: 'primary', disabled: ! fnText[0].trim() && ! fnImg[0].trim(), onClick: fnOnClick, style: { width: '100%', justifyContent: 'center', marginTop: '8px' } }, fnBtn ),
							isEdit && el( Button, { variant: 'tertiary', isDestructive: true, onClick: doDeleteFootnote, style: { width: '100%', justifyContent: 'center', marginTop: '4px' } }, __( 'Delete footnote', 'reference-manager' ) )
						)
					)
				)
			);
		};
	}, 'CiteKitControls' );

	addFilter( 'editor.BlockEdit', 'citekit/paragraph-controls', CiteKitControls );

	wp.domReady( function () { startBadgeObserver(); } );

} );

