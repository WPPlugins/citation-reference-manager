
( function ( $ ) {
	'use strict';
	if ( typeof citekitPro === 'undefined' || ! document.getElementById( 'ckTable' ) ) {
		return;
	}

	var FIELDS = citekitPro.fields || {};
	var TYPES  = citekitPro.types || {};
	var WIDE   = { title: 1, author: 1, journal: 1, url: 1, editor: 1 };
	var BASE   = citekitPro.base || Object.keys( FIELDS );
	var BYTYPE = citekitPro.byType || {};
	var RELABEL = citekitPro.labelsByType || {};
	var ROLES  = [ 'director', 'producer', 'performer', 'host', 'narrator', 'composer', 'writer' ];
	var loaded = {};

	function esc( s ) {
		return String( s == null ? '' : s ).replace( /[&<>"]/g, function ( c ) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[ c ];
		} );
	}

	var css = [
		'#ckpEdit{position:fixed;inset:0;z-index:100000;display:flex;align-items:center;justify-content:center;padding:24px;',
			'background:rgba(28,25,21,.46);-webkit-backdrop-filter:blur(3px);backdrop-filter:blur(3px);',
			'opacity:0;visibility:hidden;transition:opacity .18s ease,visibility .18s ease}',
		'#ckpEdit.is-open{opacity:1;visibility:visible}',
		'#ckpEdit .ckp-modal{display:flex;flex-direction:column;width:100%;max-width:640px;max-height:calc(100vh - 48px);',
			'background:#fff;border-radius:16px;box-shadow:0 24px 60px -12px rgba(28,25,21,.4),0 0 0 1px rgba(28,25,21,.06);',
			'overflow:hidden;transform:translateY(10px) scale(.985);transition:transform .2s cubic-bezier(.2,.8,.3,1)}',
		'#ckpEdit.is-open .ckp-modal{transform:none}',

		'#ckpEdit .ckp-head{flex:0 0 auto;display:flex;align-items:flex-start;gap:12px;padding:18px 22px 14px;border-bottom:1px solid #efece5}',
		'#ckpEdit .ckp-head h2{margin:0;font-size:16px;font-weight:650;color:#23201c;line-height:1.2}',
		'#ckpEdit .ckp-head p{margin:3px 0 0;font-size:12px;color:#9a948a;line-height:1.35}',
		'#ckpEdit .ckp-x{margin-left:auto;flex:0 0 auto;width:30px;height:30px;display:inline-flex;align-items:center;justify-content:center;',
			'border:0;border-radius:8px;background:transparent;color:#8a847a;font-size:20px;line-height:1;cursor:pointer;transition:background .12s,color .12s}',
		'#ckpEdit .ckp-x:hover{background:#f4f1ec;color:#23201c}',

		'#ckpEdit .ckp-body{flex:1 1 auto;min-height:0;overflow-y:auto;padding:18px 22px;-webkit-overflow-scrolling:touch}',
		'#ckpEdit .ckp-grid{display:grid;grid-template-columns:1fr 1fr;gap:13px 14px}',
		'#ckpEdit .ckp-f{display:flex;flex-direction:column;gap:5px;min-width:0}',
		'#ckpEdit .ckp-f.wide{grid-column:1 / -1}',
		'#ckpEdit .ckp-f[hidden]{display:none}',
		'#ckpEdit .ckp-f label{font-size:10.5px;font-weight:600;letter-spacing:.04em;color:#8a847a;text-transform:uppercase}',
		'#ckpEdit .ckp-f input,#ckpEdit .ckp-f select{width:100%;padding:8px 10px;border:1px solid #ddd7cd;border-radius:9px;',
			'font:inherit;font-size:13px;color:#23201c;background:#fbfaf7;box-sizing:border-box;transition:border-color .12s,box-shadow .12s,background .12s}',
		'#ckpEdit .ckp-f input:focus,#ckpEdit .ckp-f select:focus{outline:none;border-color:#84592e;background:#fff;box-shadow:0 0 0 3px rgba(132,89,46,.13)}',
		'#ckpEdit .ckp-f select{appearance:none;-webkit-appearance:none;background-image:url("data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' width=\'12\' height=\'12\' viewBox=\'0 0 12 12\'%3E%3Cpath d=\'M3 4.5L6 7.5L9 4.5\' stroke=\'%238a847a\' stroke-width=\'1.4\' fill=\'none\' stroke-linecap=\'round\'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 10px center;padding-right:30px}',

		'#ckpEdit .ckp-foot{flex:0 0 auto;display:flex;align-items:center;gap:10px;padding:14px 22px;border-top:1px solid #efece5;background:#fff}',
		'#ckpEdit .ckp-msg{margin-right:auto;font-size:12px;color:#9a948a}',
		'#ckpEdit .ckp-msg.err{color:#b4452f}',
		'#ckpEdit .ckp-btn{border:0;border-radius:9px;padding:9px 16px;font:inherit;font-size:13px;font-weight:600;cursor:pointer;transition:background .12s,opacity .12s}',
		'#ckpEdit .ckp-ghost{background:transparent;color:#5a5147;border:1px solid #ddd7cd}',
		'#ckpEdit .ckp-ghost:hover{background:#f4f1ec}',
		'#ckpEdit .ckp-save{background:#84592e;color:#fff}',
		'#ckpEdit .ckp-save:hover{background:#6f4a26}',
		'#ckpEdit .ckp-save:disabled{opacity:.55;cursor:default}',

		'.ck-edit-btn{display:inline-flex;align-items:center;justify-content:center;width:26px;height:26px;border:1px solid #d8d3ca;border-radius:7px;background:#fff;color:#5a5147;cursor:pointer;margin-right:6px;vertical-align:middle;transition:background .12s,color .12s,border-color .12s}',
		'.ck-edit-btn:hover{background:#84592e;border-color:#84592e;color:#fff}',

		'@media(max-width:560px){#ckpEdit{padding:0;align-items:stretch}#ckpEdit .ckp-modal{max-width:none;max-height:100vh;border-radius:0}#ckpEdit .ckp-grid{grid-template-columns:1fr}#ckpEdit .ckp-f.wide{grid-column:auto}}',
		'@media(prefers-reduced-motion:reduce){#ckpEdit,#ckpEdit .ckp-modal{transition:none}#ckpEdit .ckp-modal{transform:none}}'
	].join( '' );
	$( '<style id="ckp-edit-css">' ).text( css ).appendTo( document.head );

	function fieldHtml( key, label ) {
		var wide = WIDE[ key ] ? ' wide' : '';
		return '<div class="ckp-f' + wide + '" data-wrap="' + key + '"><label for="ckpf_' + key + '">' + esc( label )
			+ '</label><input type="text" id="ckpf_' + key + '" data-f="' + key + '" autocomplete="off"></div>';
	}
	var typeOpts = Object.keys( TYPES ).map( function ( k ) {
		return '<option value="' + esc( k ) + '">' + esc( TYPES[ k ] ) + '</option>';
	} ).join( '' );
	var grid = '<div class="ckp-f wide"><label for="ckpf_source_type">Type</label>'
		+ '<select id="ckpf_source_type" data-f="source_type">' + typeOpts + '</select></div>';
	Object.keys( FIELDS ).forEach( function ( key ) { grid += fieldHtml( key, FIELDS[ key ] ); } );

	var $overlay = $(
		'<div id="ckpEdit" role="dialog" aria-modal="true" aria-label="Edit reference">'
		+ '<div class="ckp-modal">'
		+ '<div class="ckp-head"><div><h2>Edit reference</h2>'
		+ '<p>Changes apply everywhere this reference is cited.</p></div>'
		+ '<button class="ckp-x" type="button" data-ck-close aria-label="Close">&times;</button></div>'
		+ '<div class="ckp-body"><div class="ckp-grid">' + grid + '</div></div>'
		+ '<div class="ckp-foot"><span class="ckp-msg"></span>'
		+ '<button class="ckp-btn ckp-ghost" type="button" data-ck-close>Cancel</button>'
		+ '<button class="ckp-btn ckp-save" type="button" id="ckpSave">Save changes</button></div>'
		+ '</div></div>'
	).appendTo( document.body );

	var $msg       = $overlay.find( '.ckp-msg' );
	var currentUuid = null;

	function msg( text, isErr ) { $msg.text( text || '' ).toggleClass( 'err', !! isErr ); }
	function open()  { $overlay.addClass( 'is-open' ); $overlay.find( '.ckp-body' ).scrollTop( 0 ); }
	function close() { $overlay.removeClass( 'is-open' ); msg( '' ); }

	$overlay.on( 'click', '[data-ck-close]', close );
	$overlay.on( 'click', function ( e ) { if ( e.target === $overlay[ 0 ] ) close(); } );
	$( document ).on( 'keydown', function ( e ) { if ( e.key === 'Escape' && $overlay.hasClass( 'is-open' ) ) close(); } );

	function setVal( key, val ) { $overlay.find( '[data-f="' + key + '"]' ).val( val || '' ); }
	function getVal( key )      { return $overlay.find( '[data-f="' + key + '"]' ).val() || ''; }

	// Show the fields the selected type uses, plus any field that already holds a value.
	function applyType() {
		var type  = getVal( 'source_type' ) || 'webpage';
		var keep  = BASE.concat( BYTYPE[ type ] || [] );
		var names = RELABEL[ type ] || {};
		Object.keys( FIELDS ).forEach( function ( k ) {
			var $w = $overlay.find( '[data-wrap="' + k + '"]' );
			$w.prop( 'hidden', keep.indexOf( k ) === -1 && ! getVal( k ) );
			$w.find( 'label' ).text( names[ k ] || FIELDS[ k ] );
		} );
	}
	$overlay.on( 'change', '[data-f="source_type"]', applyType );

	$( '#ckBody .ck-li[data-uuid]' ).each( function () {
		var $cell = $( this ).find( '.ck-li-act' );
		if ( ! $cell.length || $cell.find( '.ck-edit-btn' ).length ) { return; }
		$cell.prepend(
			'<button class="ck-icn ck-edit-btn" type="button" title="Edit reference">'
			+ '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M11.2 2.6a1.6 1.6 0 0 1 2.2 2.2L5.6 12.6l-3 .8.8-3z"/></svg>'
			+ '</button>'
		);
	} );

	$( '#ckBody' ).on( 'click', '.ck-edit-btn', function () {
		var uuid = $( this ).closest( '.ck-li' ).data( 'uuid' );
		if ( ! uuid ) { return; }
		currentUuid = String( uuid );
		setVal( 'source_type', 'webpage' );
		Object.keys( FIELDS ).forEach( function ( k ) { setVal( k, '' ); } );
		loaded = {};
		applyType();
		$( '#ckpSave' ).prop( 'disabled', true );
		msg( 'Loading…' );
		open();
		$.post( citekitPro.ajax_url, { action: 'citekit_pro_get_citation', nonce: citekitPro.nonce, uuid: currentUuid } )
			.done( function ( resp ) {
				if ( ! resp || ! resp.success ) { msg( 'Could not load this reference.', true ); return; }
				var d = resp.data || {};
				setVal( 'source_type', d.source_type || 'webpage' );
				Object.keys( FIELDS ).forEach( function ( k ) { setVal( k, d[ k ] ); loaded[ k ] = d[ k ] || ''; } );
				applyType();
				$( '#ckpSave' ).prop( 'disabled', false );
				msg( '' );
			} )
			.fail( function () { msg( 'Request failed.', true ); } );
	} );

	$( '#ckpSave' ).on( 'click', function () {
		if ( ! currentUuid ) { return; }
		var $btn = $( this ).prop( 'disabled', true );
		var data = { action: 'citekit_pro_save_citation', nonce: citekitPro.nonce, uuid: currentUuid, source_type: getVal( 'source_type' ) };
		Object.keys( FIELDS ).forEach( function ( k ) {
			// Contributor roles are sent only when changed, so untouched ones keep their stored detail.
			if ( ROLES.indexOf( k ) !== -1 && getVal( k ) === ( loaded[ k ] || '' ) ) { return; }
			data[ k ] = getVal( k );
		} );
		msg( 'Saving…' );
		$.post( citekitPro.ajax_url, data )
			.done( function ( resp ) {
				if ( ! resp || ! resp.success ) { msg( ( resp && resp.data && resp.data.message ) || 'Save failed.', true ); $btn.prop( 'disabled', false ); return; }
				var d = resp.data || {};
				var $row = $( '#ckBody .ck-li[data-uuid="' + currentUuid + '"]' );
				$row.find( '.ck-li-t' ).text( d.title || 'Untitled reference' );
				$row.toggleClass( 'is-bare', ! d.title && ! d.author && ! d.year && ! d.url );
				if ( d.author ) {
					var who = esc( d.author ) + ( d.year ? ' · ' + esc( d.year ) : '' );
					if ( $row.find( '.ck-li-a' ).length ) { $row.find( '.ck-li-a' ).html( who ); }
					else { $row.find( '.ck-li-m' ).prepend( '<span class="ck-li-a">' + who + '</span>' ); }
				}
				$row.attr( 'data-title', d.title || '' )
				    .attr( 'data-author', d.author || '' )
				    .attr( 'data-year', d.year || '' )
				    .attr( 'data-url', d.url || '' )
				    .attr( 'data-empty', ( ! d.title && ! d.author && ! d.year && ! d.url ) ? '1' : '0' );
				if ( $row.hasClass( 'is-on' ) ) { $row.trigger( 'click' ); }
				close();
			} )
			.fail( function () { msg( 'Request failed.', true ); } )
			.always( function () { $btn.prop( 'disabled', false ); } );
	} );

} )( jQuery );
