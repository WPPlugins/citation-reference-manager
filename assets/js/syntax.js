/**
 * CiteKit $ commands in the block editor.
 *
 * - As you type: a command is converted as soon as it's complete (when the
 *   setting is on). Only the block being typed in is read, and only when the
 *   text right before the cursor ends a command.
 * - Convert CiteKit commands: a block toolbar button, and an item in the
 *   editor's Options menu for the whole post (for pasted text).
 *
 * Commands become exactly what the toolbar inserts: citation, footnote and
 * tooltip tokens in paragraphs, shortcodes in other text blocks, and the
 * Bibliography, Footnotes, Reference Set and Glossary blocks for a paragraph
 * holding nothing but $bibliography, $footnotes, $refs(…) or $glossary(…).
 * Each conversion is one change, so Undo puts the command back as typed.
 * Anything that can't be converted is left as typed, with a notice saying why.
 */
( function ( wp, P, cfg ) {
	'use strict';
	if ( ! wp || ! P || ! cfg ) return;

	var el = wp.element.createElement;
	var data = wp.data;
	var __ = wp.i18n.__;
	var sprintf = wp.i18n.sprintf;
	var ALLOWED = {};
	( cfg.allowed || [] ).forEach( function ( n ) { ALLOWED[ n ] = true; } );

	var INLINE = { cite: 1, note: 1, tooltip: 1, term: 1 };
	var STANDALONE = { bibliography: 1, footnotes: 1, refs: 1, glossary: 1 };
	var SKIP_TAGS = { CODE: 1, PRE: 1, KBD: 1, SAMP: 1, A: 1, SCRIPT: 1, STYLE: 1 };
	var NO_BLOCKS = { 'core/code': 1, 'core/preformatted': 1, 'core/html': 1, 'core/shortcode': 1, 'core/freeform': 1 };
	var WJ = '⁠';

	/* ------------------------------------------------------------- helpers */

	function escAttr( s ) {
		return String( s ).replace( /&/g, '&amp;' ).replace( /"/g, '&quot;' ).replace( /</g, '&lt;' ).replace( />/g, '&gt;' );
	}
	function escText( s ) {
		return String( s ).replace( /&/g, '&amp;' ).replace( /</g, '&lt;' ).replace( />/g, '&gt;' );
	}
	function cpToUnit( str, cp ) {
		return Array.from( str ).slice( 0, cp ).join( '' ).length;
	}
	function unitToCp( str, unit ) {
		return Array.from( str.slice( 0, unit ) ).length;
	}

	var WHY = {
		'not-found': __( 'nothing in your library, glossary or Reference Sets has that ID.', 'citation-reference-manager' ),
		'not-allowed': __( 'your role can’t add this, or its module is switched off.', 'citation-reference-manager' ),
		'unclosed': __( 'the closing ) is missing.', 'citation-reference-manager' ),
		'empty': __( 'there is nothing between the parentheses.', 'citation-reference-manager' ),
		'tooltip-colon': __( 'a tooltip needs the term, a colon, then the definition.', 'citation-reference-manager' ),
		'no-arg': __( 'this command takes nothing in parentheses.', 'citation-reference-manager' ),
		'unknown': __( 'there is no command with that name.', 'citation-reference-manager' ),
		'one-id': __( 'use one $cite for each reference.', 'citation-reference-manager' ),
		'own-line': __( 'put it on a line of its own.', 'citation-reference-manager' ),
		'formatting': __( 'remove the formatting or link inside it, then convert again.', 'citation-reference-manager' ),
		'lookup': __( 'CiteKit couldn’t check it just now. Try again.', 'citation-reference-manager' ),
	};
	function describe( item ) {
		var why = WHY[ item.kind ] || '';
		if ( item.kind === 'unknown' && item.suggestion ) {
			why = sprintf( __( 'there is no command with that name. Did you mean $%s?', 'citation-reference-manager' ), item.suggestion );
		}
		return item.raw + ': ' + why;
	}

	/* ------------------------------------------------------------- reading a block's text */

	/**
	 * Lays a block's HTML out as rich-text sees it: one string with the same
	 * offsets as the editor's cursor, and each text node's place in it.
	 */
	function layout( html ) {
		var tpl = document.createElement( 'template' );
		tpl.innerHTML = html;
		var text = '', nodes = [];
		( function walk( node, skip ) {
			node.childNodes.forEach( function ( c ) {
				if ( c.nodeType === 3 ) {
					nodes.push( { node: c, start: text.length, skip: skip } );
					text += c.data;
				} else if ( c.nodeType === 1 ) {
					if ( c.tagName === 'BR' ) { text += '\n'; return; }
					if ( c.tagName === 'IMG' ) { text += '￼'; return; }
					var cls = c.className && typeof c.className === 'string' ? c.className : '';
					var isToken = /\bck-(cite|tip|fn)-token\b/.test( cls ) || c.getAttribute( 'contenteditable' ) === 'false';
					walk( c, skip || !! SKIP_TAGS[ c.tagName ] || isToken );
				}
			} );
		} )( tpl.content, false );
		return { tpl: tpl, text: text, nodes: nodes };
	}

	/** The text node holding [start, end) entirely, or null (the command crosses formatting). */
	function nodeFor( lay, start, end ) {
		for ( var i = 0; i < lay.nodes.length; i++ ) {
			var n = lay.nodes[ i ];
			if ( start >= n.start && end <= n.start + n.node.data.length ) return n;
		}
		return null;
	}

	/* ------------------------------------------------------------- what a command becomes */

	function tokenFor( c, found ) {
		switch ( c.name ) {
			case 'cite':
				var id = found.cite[ c.arg ];
				return id ? { html: '<span class="ck-cite-token" data-id="' + escAttr( id ) + '" contenteditable="false">[?]</span>​', len: 4 } : null;
			case 'note':
				return { html: '<span class="ck-fn-token" data-fn="' + escAttr( P.defuse( c.arg ) ) + '" contenteditable="false">?</span>​', len: 2 };
			case 'tooltip':
				var term = P.defuse( c.term );
				return {
					html: '<span class="ck-tip-token" data-style="dashed" data-term="' + escAttr( term ) + '" data-def="' + escAttr( P.defuse( c.definition ) ) + '" contenteditable="false">' + escText( term ) + '</span>',
					len: term.length,
				};
			case 'term':
				var t = found.term[ c.arg ];
				if ( ! t ) return null;
				return {
					html: '<span class="ck-tip-token" data-style="dashed" data-term="' + escAttr( t.term ) + '" data-def="' + escAttr( t.definition ) + '" data-glossary="' + parseInt( t.id, 10 ) + '" contenteditable="false">' + escText( t.term ) + '</span>',
					len: t.term.length,
				};
		}
		return null;
	}

	function shortcodeAttr( s ) {
		return P.defuse( String( s ) ).replace( /"/g, '”' ).replace( /\[/g, '(' ).replace( /\]/g, ')' );
	}
	function shortcodeText( s ) {
		return P.defuse( String( s ) ).replace( /\[/g, '(' ).replace( /\]/g, ')' );
	}
	function shortcodeFor( c, found ) {
		switch ( c.name ) {
			case 'cite': return found.cite[ c.arg ] ? '[cite id="' + shortcodeAttr( found.cite[ c.arg ] ) + '"]' : null;
			case 'note': return '[footnote]' + shortcodeText( c.arg ) + '[/footnote]';
			case 'tooltip': return '[tooltip tip="' + shortcodeAttr( c.term ) + '"]' + shortcodeText( c.definition ) + '[/tooltip]';
			case 'term': return found.term[ c.arg ] ? '[term id="' + parseInt( found.term[ c.arg ].id, 10 ) + '"]' : null;
		}
		return null;
	}

	function blockFor( c, found ) {
		var create = wp.blocks.createBlock;
		switch ( c.name ) {
			case 'bibliography': return create( 'citekit/bibliography', {} );
			case 'footnotes': return create( 'citekit/footnotes', {} );
			case 'refs':
				var s = found.refs[ c.arg ];
				return s ? create( 'citekit/reference-set', { set: s.slug } ) : null;
			case 'glossary':
				var g = found.glossary[ c.arg ];
				if ( ! g ) return null;
				return g['default'] ? create( 'citekit/glossary', {} ) : create( 'core/shortcode', { text: '[glossary glossary="' + parseInt( g.id, 10 ) + '"]' } );
		}
		return null;
	}

	/* ------------------------------------------------------------- looking things up */

	var known = { cite: Object.create( null ), term: Object.create( null ), glossary: Object.create( null ), refs: Object.create( null ) };

	function lookup( commands ) {
		var want = { cite: [], term: [], glossary: [], refs: [] };
		commands.forEach( function ( c ) {
			if ( want[ c.name ] && ! Object.prototype.hasOwnProperty.call( known[ c.name ], c.arg ) && want[ c.name ].indexOf( c.arg ) === -1 ) want[ c.name ].push( c.arg );
		} );
		var any = Object.keys( want ).some( function ( k ) { return want[ k ].length; } );
		if ( ! any ) return Promise.resolve( known );
		return wp.apiFetch( { path: '/citekit/v1/syntax/resolve', method: 'POST', data: want } ).then( function ( res ) {
			Object.keys( want ).forEach( function ( k ) {
				var got = ( res && res[ k ] ) || {};
				want[ k ].forEach( function ( key ) {
					// Only what was found is remembered, so a reference added a minute later is found then.
					if ( got[ key ] ) known[ k ][ key ] = got[ key ];
				} );
			} );
			return known;
		} );
	}

	/* ------------------------------------------------------------- converting a block */

	function eligible( block ) {
		return !! block && ! NO_BLOCKS[ block.name ] && block.attributes && block.attributes.content !== undefined;
	}

	/**
	 * Works out the change for one block. Pure: reads the block, returns what to do.
	 *   opts.only:  a command's start offset (in code points); convert just that one.
	 *   opts.range: [ start, end ] text offsets; convert commands inside it.
	 * Returns { html, caretShift(offset), replaceWith, done, left }.
	 */
	function plan( block, found, opts ) {
		opts = opts || {};
		var html = String( block.attributes.content == null ? '' : block.attributes.content );
		var lay = layout( html );
		var parsed = P.parse( lay.text );
		var tokens = block.name === 'core/paragraph';
		var out = { html: html, edits: [], replaceWith: null, done: 0, left: [] };

		var pick = function ( item ) {
			if ( opts.only != null ) return item.start === opts.only;
			if ( opts.range ) {
				var s = cpToUnit( lay.text, item.start ), e = cpToUnit( lay.text, item.end );
				return s >= opts.range[ 0 ] && e <= opts.range[ 1 ];
			}
			return true;
		};

		// A paragraph holding nothing but $bibliography, $footnotes, $refs(…) or $glossary(…) becomes that block.
		if ( tokens && parsed.commands.length === 1 && STANDALONE[ parsed.commands[ 0 ].name ] && lay.text.trim() === parsed.commands[ 0 ].raw && pick( parsed.commands[ 0 ] ) ) {
			var only = parsed.commands[ 0 ];
			if ( ! ALLOWED[ only.name ] ) { out.left.push( { raw: only.raw, kind: 'not-allowed' } ); return out; }
			var b = blockFor( only, found );
			if ( b ) { out.replaceWith = b; out.done = 1; } else { out.left.push( { raw: only.raw, kind: 'not-found' } ); }
			return out;
		}

		parsed.problems.forEach( function ( p ) { if ( pick( p ) ) out.left.push( p ); } );

		parsed.escapes.forEach( function ( e ) {
			if ( opts.only != null && e.end - 1 !== opts.only ) return;
			if ( ! pick( { start: e.start, end: e.end } ) && opts.only == null ) return;
			out.edits.push( { start: e.start, end: e.end, html: escText( '$' + WJ ), len: 2, escape: true } );
		} );

		parsed.commands.forEach( function ( c ) {
			if ( ! pick( c ) ) return;
			if ( ! ALLOWED[ c.name ] ) { out.left.push( { raw: c.raw, kind: 'not-allowed' } ); return; }
			if ( STANDALONE[ c.name ] ) { out.left.push( { raw: c.raw, kind: 'own-line' } ); return; }
			var r;
			if ( tokens ) {
				r = tokenFor( c, found );
			} else {
				var sc = shortcodeFor( c, found );
				r = sc ? { html: escText( sc ), len: sc.length } : null;
			}
			if ( ! r ) { out.left.push( { raw: c.raw, kind: 'not-found' } ); return; }
			out.edits.push( { start: c.start, end: c.end, html: r.html, len: r.len } );
		} );

		if ( ! out.edits.length ) return out;

		// Apply the edits from the end, so earlier offsets stay right.
		out.edits.sort( function ( a, b ) { return b.start - a.start; } );
		var applied = [];
		out.edits.forEach( function ( ed ) {
			var s = cpToUnit( lay.text, ed.start ), e = cpToUnit( lay.text, ed.end );
			var n = nodeFor( lay, s, e );
			if ( ! n || n.skip ) {
				if ( ! ed.escape ) out.left.push( { raw: lay.text.slice( s, e ), kind: 'formatting' } );
				return;
			}
			var node = n.node, a = s - n.start, z = e - n.start;
			var after = node.splitText( z );
			var mid = node.splitText( a );
			var frag = document.createElement( 'template' );
			frag.innerHTML = ed.html;
			mid.parentNode.replaceChild( frag.content, mid );
			void after;
			applied.push( { s: s, e: e, len: ed.len } );
			if ( ! ed.escape ) out.done++;
		} );
		out.html = lay.tpl.innerHTML;
		out.caret = function ( offset ) {
			applied.forEach( function ( a ) {
				if ( offset >= a.e ) offset += a.len - ( a.e - a.s );
				else if ( offset > a.s ) offset = a.s + a.len;
			} );
			return offset;
		};
		out.changed = applied.length > 0;
		return out;
	}

	/* ------------------------------------------------------------- notices */

	function notify( left, done, quiet ) {
		var notices = data.dispatch( 'core/notices' );
		if ( ! notices ) return;
		if ( left.length ) {
			var lines = left.slice( 0, 4 ).map( describe ).join( ' · ' ) + ( left.length > 4 ? ' …' : '' );
			var msg = left.length === 1
				? sprintf( __( 'CiteKit left a command as typed. %s', 'citation-reference-manager' ), lines )
				: sprintf( __( 'CiteKit left %1$d commands as typed. %2$s', 'citation-reference-manager' ), left.length, lines );
			notices.createNotice( 'warning', msg, { id: 'citekit-syntax', isDismissible: true, type: 'default', actions: window.CiteKitAIHelp ? [ window.CiteKitAIHelp.action( 'syntax' ) ] : [] } );
		} else if ( done && ! quiet ) {
			notices.createNotice( 'success', done === 1 ? __( 'Converted 1 CiteKit command.', 'citation-reference-manager' ) : sprintf( __( 'Converted %d CiteKit commands.', 'citation-reference-manager' ), done ), { id: 'citekit-syntax', type: 'snackbar' } );
		}
	}

	/* ------------------------------------------------------------- applying */

	var undone = {};   // clientId -> html we converted from; seeing it again means Undo, so it is left alone.
	var busy = false;

	function apply( clientId, result, caretFrom ) {
		var be = data.dispatch( 'core/block-editor' );
		var block = data.select( 'core/block-editor' ).getBlock( clientId );
		if ( ! block ) return;
		if ( result.replaceWith ) {
			undone[ clientId ] = String( block.attributes.content );
			be.replaceBlocks( clientId, result.replaceWith );
			return;
		}
		if ( ! result.changed ) return;
		undone[ clientId ] = String( block.attributes.content );
		be.updateBlockAttributes( clientId, { content: result.html } );
		if ( caretFrom != null && result.caret ) {
			var at = result.caret( caretFrom );
			be.selectionChange( clientId, 'content', at, at );
		}
	}

	/** Converts the commands in one block (or in the selected text of it). */
	function convertBlock( clientId, opts, quiet ) {
		var block = data.select( 'core/block-editor' ).getBlock( clientId );
		if ( ! eligible( block ) ) return Promise.resolve( { done: 0, left: [] } );
		var parsed = P.parse( layout( String( block.attributes.content ) ).text );
		return lookup( parsed.commands ).then( function ( found ) {
			var fresh = data.select( 'core/block-editor' ).getBlock( clientId );
			if ( ! eligible( fresh ) ) return { done: 0, left: [] };
			var result = plan( fresh, found, opts );
			var sel = data.select( 'core/block-editor' ).getSelectionStart();
			apply( clientId, result, sel && sel.clientId === clientId ? sel.offset : null );
			return { done: result.done, left: result.left };
		}, function () {
			return { done: 0, left: parsed.commands.map( function ( c ) { return { raw: c.raw, kind: 'lookup' }; } ) };
		} );
	}

	function convertAll() {
		var be = data.select( 'core/block-editor' );
		var ids = be.getClientIdsWithDescendants().filter( function ( id ) {
			var b = be.getBlock( id );
			return eligible( b ) && String( b.attributes.content ).indexOf( '$' ) !== -1;
		} );
		var total = { done: 0, left: [] };
		return ids.reduce( function ( chain, id ) {
			return chain.then( function () {
				return convertBlock( id, {}, true ).then( function ( r ) {
					total.done += r.done;
					total.left = total.left.concat( r.left );
				} );
			} );
		}, Promise.resolve() ).then( function () {
			if ( ! ids.length ) {
				data.dispatch( 'core/notices' ).createNotice( 'info', __( 'There are no CiteKit commands in this post.', 'citation-reference-manager' ), { id: 'citekit-syntax', type: 'snackbar' } );
				return;
			}
			notify( total.left, total.done, false );
		} );
	}

	/* ------------------------------------------------------------- as you type */

	var seen = {};
	function watch() {
		if ( busy ) return;
		var be = data.select( 'core/block-editor' );
		var a = be.getSelectionStart(), z = be.getSelectionEnd();
		if ( ! a || ! a.clientId || a.clientId !== z.clientId || a.offset !== z.offset || a.attributeKey !== 'content' ) return;
		var block = be.getBlock( a.clientId );
		if ( ! eligible( block ) ) return;
		var html = String( block.attributes.content );
		if ( seen[ a.clientId ] === html ) return;
		seen[ a.clientId ] = html;
		if ( undone[ a.clientId ] === html ) return;
		if ( html.indexOf( '$' ) === -1 ) return;

		var lay = layout( html );
		var caretCp = unitToCp( lay.text, a.offset );
		var parsed = P.parse( lay.text );
		var hit = null;
		parsed.commands.forEach( function ( c ) { if ( c.end === caretCp ) hit = c; } );
		if ( ! hit ) {
			// An escaped command just completed: \$cite(…) is kept as text.
			parsed.escapes.forEach( function ( e ) {
				var rest = P.parse( Array.from( lay.text ).slice( e.end - 1 ).join( '' ) );
				var first = rest.commands[ 0 ];
				if ( first && first.start === 0 && e.end - 1 + first.end === caretCp ) hit = { escapeAt: e.end - 1 };
			} );
		}
		if ( ! hit ) return;

		busy = true;
		var opts = hit.escapeAt != null ? { only: hit.escapeAt } : { only: hit.start };
		convertBlock( a.clientId, opts, true ).then( function ( r ) {
			if ( r.left.length ) notify( r.left, 0, true );
		} ).then( function () { busy = false; }, function () { busy = false; } );
	}

	if ( cfg.auto ) {
		data.subscribe( watch, 'core/block-editor' );
	}

	/* ------------------------------------------------------------- toolbar button and menu item */

	var icon = el( 'svg', { width: 24, height: 24, viewBox: '0 0 24 24', 'aria-hidden': true },
		el( 'path', { d: 'M12 3v18M16.5 7.5c-.6-1.3-2.2-2.2-4.3-2.2-2.6 0-4.4 1.4-4.4 3.3 0 4.6 9 2.3 9 6.8 0 2-1.9 3.4-4.6 3.4-2.3 0-4-.9-4.7-2.4', fill: 'none', stroke: 'currentColor', strokeWidth: 1.8, strokeLinecap: 'round' } )
	);

	function hasCommands( block ) {
		if ( ! eligible( block ) ) return false;
		var html = String( block.attributes.content );
		if ( html.indexOf( '$' ) === -1 ) return false;
		var p = P.parse( layout( html ).text );
		return p.commands.length > 0 || p.problems.length > 0 || p.escapes.length > 0;
	}

	var withButton = wp.compose.createHigherOrderComponent( function ( BlockEdit ) {
		return function ( props ) {
			var show = props.isSelected && hasCommands( { name: props.name, attributes: props.attributes } );
			return el( wp.element.Fragment, null,
				el( BlockEdit, props ),
				show && el( wp.blockEditor.BlockControls, { group: 'other' },
					el( wp.components.ToolbarButton, {
						icon: icon,
						label: __( 'Convert CiteKit commands', 'citation-reference-manager' ),
						onClick: function () {
							var be = data.select( 'core/block-editor' );
							var a = be.getSelectionStart(), z = be.getSelectionEnd();
							var opts = ( a && z && a.clientId === props.clientId && z.clientId === props.clientId && a.offset !== z.offset )
								? { range: [ Math.min( a.offset, z.offset ), Math.max( a.offset, z.offset ) ] }
								: {};
							convertBlock( props.clientId, opts, false ).then( function ( r ) { notify( r.left, r.done, false ); } );
						},
					} )
				)
			);
		};
	}, 'withCiteKitSyntax' );
	wp.hooks.addFilter( 'editor.BlockEdit', 'citekit/syntax', withButton );

	var MenuItem = ( wp.editor && wp.editor.PluginMoreMenuItem ) || ( wp.editPost && wp.editPost.PluginMoreMenuItem );
	if ( MenuItem && wp.plugins ) {
		wp.plugins.registerPlugin( 'citekit-syntax', {
			render: function () {
				return el( MenuItem, { icon: icon, onClick: convertAll }, __( 'Convert CiteKit commands', 'citation-reference-manager' ) );
			},
		} );
	}

	// For tests.
	window.CiteKitSyntaxEditor = { plan: plan, layout: layout, known: known };
} )( window.wp, window.CiteKitSyntaxParser, window.CiteKitSyntax );
