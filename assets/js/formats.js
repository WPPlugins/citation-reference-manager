/**
 * CiteKit formats.js
 *
 * Sidebar PanelBody is now CONTROLLED (opened + onToggle) so that
 * Save/Cancel/Insert can close it programmatically, preventing the
 * "reverts to Insert form" issue after saving.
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
	var TextareaControl   = wp.components.TextareaControl;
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
		var result = '', textCount = 0, inTag = false, inserted = false;
		for ( var i = 0; i < html.length; i++ ) {
			var ch = html[ i ];
			if ( ch === '<' ) {
				if ( ! inserted && textCount >= offset ) { result += insertion; inserted = true; }
				inTag = true; result += ch;
			} else if ( ch === '>' ) {
				inTag = false; result += ch;
			} else if ( inTag ) {
				result += ch;
			} else {
				if ( ! inserted && textCount >= offset ) { result += insertion; inserted = true; }
				result += ch; textCount++;
			}
		}
		if ( ! inserted ) result += insertion;
		return result;
	}

	// ── AJAX ───────────────────────────────────────────────────────────────────

	// Module-level cache: { uuid: { author, title, year, url } }
	// Populated once via REST on first badge click, then all lookups are instant.
	var metaCache = null;
	var metaCacheLoading = false;
	var metaCacheCallbacks = [];

	function loadMetaCache( cb ) {
		if ( metaCache ) { cb( metaCache ); return; }
		metaCacheCallbacks.push( cb );
		if ( metaCacheLoading ) return;
		metaCacheLoading = true;
		window.fetch( window.wpApiSettings && window.wpApiSettings.root
			? window.wpApiSettings.root + 'citekit/v1/references'
			: '/wp-json/citekit/v1/references',
			{ headers: { 'X-WP-Nonce': window.wpApiSettings ? window.wpApiSettings.nonce : '' } }
		).then( function( r ) { return r.json(); } ).then( function( rows ) {
			metaCache = {};
			( rows || [] ).forEach( function( r ) { metaCache[ r.uuid ] = r; } );
			metaCacheLoading = false;
			var cbs = metaCacheCallbacks.slice(); metaCacheCallbacks = [];
			cbs.forEach( function( fn ) { fn( metaCache ); } );
		} ).catch( function() {
			metaCache = {};
			metaCacheLoading = false;
			var cbs = metaCacheCallbacks.slice(); metaCacheCallbacks = [];
			cbs.forEach( function( fn ) { fn( metaCache ); } );
		} );
	}

	function fetchCitationMeta( uuid, cb ) {
		loadMetaCache( function( cache ) {
			cb( cache[ uuid ] || null );
		} );
	}

	function ajaxPost( data, cb ) {
		if ( typeof window.citekitAjax === 'undefined' ) { cb( null ); return; }
		var params = new URLSearchParams( Object.assign( { nonce: window.citekitAjax.citekit_box_nonce }, data ) );
		window.fetch( window.citekitAjax.ajax_url, {
			method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: params.toString(),
		} ).then( function ( r ) { return r.json(); } ).then( function ( d ) { cb( d ); } ).catch( function () { cb( null ); } );
	}

	function saveCitationMeta( uuid, author, title, year, url, cb ) {
		// Update the local cache immediately so subsequent badge clicks are instant
		if ( metaCache ) {
			metaCache[ uuid ] = { uuid: uuid, author: author || '', title: title || '', year: year || '', url: url || '' };
		}
		ajaxPost( { action: 'citekit_save_citation', uuid: uuid, author: author || '', title: title || '', year: year || '', url: url || '' }, function ( d ) { cb( d && d.success ); } );
	}

	// ── Badge renderer ─────────────────────────────────────────────────────────

	var badgeObserver = null;

	function labelCiteBadges() {
		// Token spans are already in the DOM as ck-cite-token spans.
		// Just renumber them sequentially across the whole editor.
		var root = document.querySelector( '.block-editor-block-list__layout' );
		if ( ! root ) return;
		var spans = root.querySelectorAll( '.ck-cite-token' );
		var seen = [], n = 1;
		spans.forEach( function ( span ) {
			var id = span.getAttribute( 'data-id' ) || '';
			var idx = seen.indexOf( id );
			if ( idx === -1 ) { seen.push( id ); idx = seen.length - 1; }
			span.textContent = '[' + ( idx + 1 ) + ']';
		} );
	}

	function startBadgeObserver() {
		if ( badgeObserver ) return;
		var root = document.querySelector( '.block-editor-block-list__layout' );
		if ( ! root ) return;
		labelCiteBadges();
		badgeObserver = new MutationObserver( function ( mutations ) {
			var relevant = mutations.some( function ( mut ) { return ! ( mut.target.classList && mut.target.classList.contains( 'ck-cite-badge' ) ); } );
			if ( relevant ) { clearTimeout( badgeObserver._timer ); badgeObserver._timer = setTimeout( labelCiteBadges, 120 ); }
		} );
		badgeObserver.observe( root, { childList: true, subtree: true, characterData: true } );
	}

	// ── Icons ──────────────────────────────────────────────────────────────────

	var iconCite = el( 'svg', { width: 20, height: 20, viewBox: '0 0 26 16', fill: 'none', xmlns: 'http://www.w3.org/2000/svg' },
		el( 'text', { x: '1', y: '13', fontFamily: 'Georgia,serif', fontSize: '12', fontWeight: '700', fill: 'currentColor' }, '[1]' )
	);
	var iconTooltip = el( 'svg', { width: 20, height: 20, viewBox: '0 0 20 20', fill: 'currentColor', xmlns: 'http://www.w3.org/2000/svg' },
		el( 'rect', { x: '9', y: '2', width: '2', height: '16', rx: '1' } ),
		el( 'rect', { x: '4', y: '7', width: '12', height: '2', rx: '1' } )
	);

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
			var sidebarCiteOpen = useState( false );  // controlled panel
			var sidebarTipOpen  = useState( false );  // controlled panel
			var isEditing       = useState( false );
			var citeId          = useState( '' );
			var citeAuthor      = useState( '' );
			var citeTitle       = useState( '' );
			var citeYear        = useState( '' );
			var citeUrl         = useState( '' );
			var tipText         = useState( '' );
			var tipMarker       = useState( '\u2020' );
			// Originals stored on badge click so doSaveTooltip can find the right span
			var origTipMarker   = useRef( '' );
			var origTipText     = useRef( '' );

			function resetCite() { citeId[1](''); citeAuthor[1](''); citeTitle[1](''); citeYear[1](''); citeUrl[1](''); }
			function resetTip()  { tipText[1](''); tipMarker[1]('\u2020'); }

			// Close everything and return to clean state
			function closeAllCite() {
				showCite[1]( false );
				sidebarCiteOpen[1]( false );
				isEditing[1]( false );
				resetCite();
			}
			function closeAllTip() {
				showTooltip[1]( false );
				sidebarTipOpen[1]( false );
				isEditing[1]( false );
				resetTip();
			}

			// ── Badge click → edit mode ────────────────────────────────────────

			useEffect( function () {
				var editorDoc = getEditorDoc();

				function onTokenClick( e ) {
					var citeSpan = e.target.closest( '.ck-cite-token' );
					var tipSpan  = e.target.closest( '.ck-tip-token'  );
					if ( ! citeSpan && ! tipSpan ) return;

					var blockWrapper = e.target.closest( '[data-block]' );
					if ( ! blockWrapper || blockWrapper.getAttribute( 'data-block' ) !== clientId ) return;

					if ( citeSpan ) {
						var id = citeSpan.getAttribute( 'data-id' ) || '';
						isEditing[1]( true );
						showTooltip[1]( false );
						sidebarTipOpen[1]( false );
						showCite[1]( true );
						sidebarCiteOpen[1]( true );
						resetCite();
						citeId[1]( id );
						fetchCitationMeta( id, function ( meta ) {
							if ( ! meta ) return;
							citeAuthor[1]( meta.author || '' );
							citeTitle[1](  meta.title  || '' );
							citeYear[1](   meta.year   ? String( meta.year ) : '' );
							citeUrl[1](    meta.url    || '' );
						} );
					} else {
						isEditing[1]( true );
						showCite[1]( false );
						sidebarCiteOpen[1]( false );
						showTooltip[1]( true );
						sidebarTipOpen[1]( true );
						origTipMarker.current = tipSpan.getAttribute( 'data-marker' ) || '\u2020';
						origTipText.current   = tipSpan.getAttribute( 'data-tip'    ) || '';
						tipMarker[1]( origTipMarker.current );
						tipText[1](   origTipText.current   );
					}
				}

				editorDoc.addEventListener( 'click', onTokenClick, true );
				return function () { editorDoc.removeEventListener( 'click', onTokenClick, true ); };
			}, [ clientId ] );

			// ── Toolbar → insert mode ──────────────────────────────────────────

			function onCiteIconClick() {
				isEditing[1]( false );
				resetCite();
				showTooltip[1]( false );
				sidebarTipOpen[1]( false );
				var next = ! showCite[0];
				showCite[1]( next );
				sidebarCiteOpen[1]( next );
			}
			function onTipIconClick() {
				isEditing[1]( false );
				resetTip();
				showCite[1]( false );
				sidebarCiteOpen[1]( false );
				var next = ! showTooltip[0];
				showTooltip[1]( next );
				sidebarTipOpen[1]( next );
			}

			// ── Actions ────────────────────────────────────────────────────────

			// Trigger a full WordPress post save after any citation/tooltip change
			function triggerPostSave() {
				try {
					var dispatch = wp.data.dispatch( 'core/editor' );
					if ( dispatch && typeof dispatch.savePost === 'function' ) {
						dispatch.savePost();
					}
				} catch ( e ) {}
			}

			function doInsertCitation() {
				var id     = citeId[0].trim() || generateId();
				var token  = '<span class="ck-cite-token" data-id="' + id + '" contenteditable="false">[?]</span>';
				var offset = caretOffset.current;
				var current = String( props.attributes.content == null ? '' : props.attributes.content );
				var newContent = offset !== null ? insertIntoHTML( current, offset, token ) : current + token;
				// Save meta to DB first, THEN write the token into the post content.
				// This ensures the citations table row exists before the post save fires,
				// preventing the race condition where the post saves before the meta does.
				saveCitationMeta( id, citeAuthor[0] || '', citeTitle[0] || '', citeYear[0] || '', citeUrl[0] || '', function () {
					setAttributes( { content: newContent } );
					triggerPostSave();
				} );
				closeAllCite();
			}

			function doSaveCitation() {
				saveCitationMeta( citeId[0], citeAuthor[0], citeTitle[0], citeYear[0], citeUrl[0], function () {
					triggerPostSave();
					closeAllCite();
				} );
			}

			function doInsertTooltip() {
				var text = tipText[0].trim(), marker = tipMarker[0].trim() || '\u2020';
				if ( ! text ) return;
				var token = '<span class="ck-tip-token" data-marker="' + marker + '" data-tip="' + text.replace( /"/g, '&quot;' ) + '" contenteditable="false">' + marker + '</span>';
				var offset = caretOffset.current;
				var current = String( props.attributes.content == null ? '' : props.attributes.content );
				setAttributes( { content: offset !== null ? insertIntoHTML( current, offset, token ) : current + token } );
				closeAllTip();
				setTimeout( triggerPostSave, 0 );
			}

			function doSaveTooltip() {
				var newMarker = tipMarker[0].trim() || '\u2020';
				var newText   = tipText[0].trim();
				if ( ! newText ) return;

				try {
					var current = String( props.attributes.content == null ? '' : props.attributes.content );
					var parser  = new DOMParser();
					var doc     = parser.parseFromString( '<body>' + current + '</body>', 'text/html' );
					var spans   = doc.querySelectorAll( '.ck-tip-token' );
					var updated = false;

					for ( var i = 0; i < spans.length; i++ ) {
						var s = spans[ i ];
						if (
							s.getAttribute( 'data-marker' ) === origTipMarker.current &&
							s.getAttribute( 'data-tip'    ) === origTipText.current
						) {
							s.setAttribute( 'data-marker', newMarker );
							s.setAttribute( 'data-tip',    newText   );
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

			function doDeleteTooltip() {
				var current = String( props.attributes.content == null ? '' : props.attributes.content );
				var parser = new DOMParser();
				var doc = parser.parseFromString( '<body>' + current + '</body>', 'text/html' );
				var spans = doc.querySelectorAll( '.ck-tip-token' );
				for ( var i = 0; i < spans.length; i++ ) {
					var s = spans[ i ];
					if ( s.getAttribute( 'data-marker' ) === origTipMarker.current && s.getAttribute( 'data-tip' ) === origTipText.current ) {
						s.parentNode.removeChild( s );
						break;
					}
				}
				setAttributes( { content: doc.body.innerHTML } );
				triggerPostSave();
				closeAllTip();
			}

			// ── Popover onClose (focus loss only — does NOT reset isEditing) ───

			function onCitePopoverClose() {
				showCite[1]( false );
			}
			function onTipPopoverClose() {
				showTooltip[1]( false );
			}

			// ── Labels ────────────────────────────────────────────────────────
			var isEdit        = isEditing[0];
			var citeFormTitle = isEdit ? __( 'Edit CiteKit Citation',  'reference-manager' ) : __( 'Insert CiteKit Citation', 'reference-manager' );
			var citeBtn       = isEdit ? __( 'Save',           'reference-manager' ) : __( 'Insert',          'reference-manager' );
			var citeOnClick   = isEdit ? doSaveCitation : doInsertCitation;
			var tipFormTitle  = isEdit ? __( 'Edit CiteKit Tooltip',   'reference-manager' ) : __( 'Insert CiteKit Tooltip',  'reference-manager' );
			var tipBtn        = isEdit ? __( 'Save',           'reference-manager' ) : __( 'Insert',          'reference-manager' );
			var tipOnClick    = isEdit ? doSaveTooltip : doInsertTooltip;

			return el( Fragment, null,
				el( BlockEdit, props ),

				el( BlockControls, null,
					el( ToolbarGroup, null,
						el( ToolbarButton, { icon: iconCite,    label: citeFormTitle, isActive: showCite[0],    onClick: onCiteIconClick } ),
						el( ToolbarButton, { icon: iconTooltip, label: tipFormTitle,  isActive: showTooltip[0], onClick: onTipIconClick  } )
					),

					showCite[0] && el( Popover, {
						className:    'ck-toolbar-popover',
						onClose:      onCitePopoverClose,
						focusOnMount: 'firstElement',
						placement:    'bottom',
					},
						el( 'div', { className: 'ck-popover-inner' },
							el( 'div', { className: 'ck-popover-title' }, citeFormTitle ),
							el( TextControl, { label: __( 'Citation ID', 'reference-manager' ), placeholder: 'e.g. who-2024', value: citeId[0], disabled: isEdit, onChange: function ( v ) { citeId[1]( v ); }, __nextHasNoMarginBottom: true } ),
							el( 'div', { className: 'ck-popover-row' },
								el( TextControl, { label: __( 'Author', 'reference-manager' ), placeholder: 'Last, First', value: citeAuthor[0], onChange: function ( v ) { citeAuthor[1]( v ); }, __nextHasNoMarginBottom: true } ),
								el( TextControl, { label: __( 'Title',  'reference-manager' ), placeholder: __( 'Source title', 'reference-manager' ), value: citeTitle[0], onChange: function ( v ) { citeTitle[1]( v ); }, __nextHasNoMarginBottom: true } )
							),
							el( 'div', { className: 'ck-popover-row' },
								el( TextControl, { label: __( 'Year', 'reference-manager' ), placeholder: '2024',           value: citeYear[0], onChange: function ( v ) { citeYear[1]( v ); }, __nextHasNoMarginBottom: true } ),
								el( TextControl, { label: __( 'URL',  'reference-manager' ), placeholder: 'https://\u2026', value: citeUrl[0],  onChange: function ( v ) { citeUrl[1]( v );  }, __nextHasNoMarginBottom: true } )
							),
							el( 'div', { className: 'ck-popover-actions' },
								el( Button, { variant: 'tertiary', onClick: closeAllCite }, __( 'Cancel', 'reference-manager' ) ),
								isEdit && el( Button, { variant: 'tertiary', isDestructive: true, onClick: doDeleteCitation }, __( 'Delete', 'reference-manager' ) ),
								el( Button, { variant: 'primary',  onClick: citeOnClick  }, citeBtn )
							)
						)
					),

					showTooltip[0] && el( Popover, {
						className:    'ck-toolbar-popover',
						onClose:      onTipPopoverClose,
						focusOnMount: 'firstElement',
						placement:    'bottom',
					},
						el( 'div', { className: 'ck-popover-inner' },
							el( 'div', { className: 'ck-popover-title' }, tipFormTitle ),
							el( TextareaControl, { label: __( 'Tooltip text', 'reference-manager' ), placeholder: __( 'Note, definition, or aside\u2026', 'reference-manager' ), value: tipText[0], onChange: function ( v ) { tipText[1]( v ); }, rows: 3, __nextHasNoMarginBottom: true } ),
							el( TextControl, { label: __( 'Marker symbol', 'reference-manager' ), placeholder: '\u2020', value: tipMarker[0], onChange: function ( v ) { tipMarker[1]( v.slice( 0, 10 ) ); }, __nextHasNoMarginBottom: true } ),
							el( 'div', { className: 'ck-popover-actions' },
								el( Button, { variant: 'tertiary', onClick: closeAllTip  }, __( 'Cancel', 'reference-manager' ) ),
								isEdit && el( Button, { variant: 'tertiary', isDestructive: true, onClick: doDeleteTooltip }, __( 'Delete', 'reference-manager' ) ),
								el( Button, { variant: 'primary',  disabled: ! tipText[0].trim(), onClick: tipOnClick }, tipBtn )
							)
						)
					)
				),

				el( InspectorControls, null,

					// Controlled PanelBody — can be closed programmatically on save/cancel
					el( PanelBody, {
						title:     citeFormTitle,
						className: 'ck-inspector-panel',
						opened:    sidebarCiteOpen[0],
						onToggle:  function ( next ) {
							sidebarCiteOpen[1]( next );
							// When user manually collapses the panel, also close the popover
							if ( ! next ) {
								showCite[1]( false );
								isEditing[1]( false );
								resetCite();
							}
						},
					},
						el( 'div', { className: 'ck-sidebar-fields' },
							el( TextControl, { label: __( 'Citation ID', 'reference-manager' ), placeholder: 'e.g. who-2024', value: citeId[0], disabled: isEdit, onChange: function ( v ) { citeId[1]( v ); }, __nextHasNoMarginBottom: true } ),
							el( TextControl, { label: __( 'Author', 'reference-manager' ), placeholder: 'Last, First', value: citeAuthor[0], onChange: function ( v ) { citeAuthor[1]( v ); }, __nextHasNoMarginBottom: true } ),
							el( TextControl, { label: __( 'Title',  'reference-manager' ), placeholder: __( 'Source title', 'reference-manager' ), value: citeTitle[0], onChange: function ( v ) { citeTitle[1]( v ); }, __nextHasNoMarginBottom: true } ),
							el( 'div', { className: 'ck-sidebar-row' },
								el( TextControl, { label: __( 'Year', 'reference-manager' ), placeholder: '2024',           value: citeYear[0], onChange: function ( v ) { citeYear[1]( v ); }, __nextHasNoMarginBottom: true } ),
								el( TextControl, { label: __( 'URL',  'reference-manager' ), placeholder: 'https://\u2026', value: citeUrl[0],  onChange: function ( v ) { citeUrl[1]( v );  }, __nextHasNoMarginBottom: true } )
							),
							el( Button, {
								variant: 'primary',
								onClick: citeOnClick,
								style:   { width: '100%', justifyContent: 'center', marginTop: '8px' },
							}, citeBtn ),
							isEdit && el( Button, {
								variant:       'tertiary',
								isDestructive: true,
								onClick:       doDeleteCitation,
								style:         { width: '100%', justifyContent: 'center', marginTop: '4px' },
							}, __( 'Delete citation', 'reference-manager' ) )
						)
					),

					el( PanelBody, {
						title:     tipFormTitle,
						className: 'ck-inspector-panel',
						opened:    sidebarTipOpen[0],
						onToggle:  function ( next ) {
							sidebarTipOpen[1]( next );
							if ( ! next ) {
								showTooltip[1]( false );
								isEditing[1]( false );
								resetTip();
							}
						},
					},
						el( 'div', { className: 'ck-sidebar-fields' },
							el( TextareaControl, { label: __( 'Tooltip text', 'reference-manager' ), placeholder: __( 'Note, definition, or aside\u2026', 'reference-manager' ), value: tipText[0], onChange: function ( v ) { tipText[1]( v ); }, rows: 3, __nextHasNoMarginBottom: true } ),
							el( TextControl, { label: __( 'Marker symbol', 'reference-manager' ), placeholder: '\u2020', value: tipMarker[0], onChange: function ( v ) { tipMarker[1]( v.slice( 0, 10 ) ); }, __nextHasNoMarginBottom: true } ),
							el( Button, {
								variant:  'primary',
								disabled: ! tipText[0].trim(),
								onClick:  tipOnClick,
								style:    { width: '100%', justifyContent: 'center', marginTop: '8px' },
							}, tipBtn ),
							isEdit && el( Button, {
								variant:       'tertiary',
								isDestructive: true,
								onClick:       doDeleteTooltip,
								style:         { width: '100%', justifyContent: 'center', marginTop: '4px' },
							}, __( 'Delete tooltip', 'reference-manager' ) )
						)
					)
				)
			);
		};
	}, 'CiteKitControls' );

	addFilter( 'editor.BlockEdit', 'citekit/paragraph-controls', CiteKitControls );

	wp.domReady( function () { startBadgeObserver(); } );

} );