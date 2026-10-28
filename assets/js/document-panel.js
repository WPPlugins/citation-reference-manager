/**
 * CiteKit — post-level citation-style panel.
 *
 * Adds a "Citation Style" panel to the document settings sidebar, bound to the
 * _citekit_style post-meta. The style is post-wide: it governs the bibliography
 * format for every citation in the post (and, later, notes mode). Resolution on
 * the server is meta -> legacy per-block override -> site default. No build step.
 */
( function ( wp ) {
	'use strict';
	if ( ! wp || ! wp.plugins || ! wp.element || ! wp.data || ! wp.components ) return;
	var Panel = ( wp.editor && wp.editor.PluginDocumentSettingPanel )
		|| ( wp.editPost && wp.editPost.PluginDocumentSettingPanel );
	if ( ! Panel ) return;

	var el            = wp.element.createElement;
	var SelectControl = wp.components.SelectControl;
	var useSelect     = wp.data.useSelect;
	var useDispatch   = wp.data.useDispatch;
	var __            = ( wp.i18n && wp.i18n.__ ) || function ( s ) { return s; };

	var cfg     = window.citekitStyle || {};
	var META    = cfg.meta || '_citekit_style';
	var OPTIONS = cfg.options || [ { value: '', label: 'Site default' } ];
	var HELP    = cfg.help || '';

	function StylePanel() {
		var value = useSelect( function ( select ) {
			var meta = select( 'core/editor' ).getEditedPostAttribute( 'meta' ) || {};
			return meta[ META ] || '';
		}, [] );
		var editPost = useDispatch( 'core/editor' ).editPost;

		return el(
			Panel,
			{ name: 'citekit-style-panel', title: __( 'Citation Style', 'citation-reference-manager' ) },
			el( SelectControl, {
				label: __( 'Style for this post', 'citation-reference-manager' ),
				help: HELP,
				value: value,
				options: OPTIONS,
				onChange: function ( val ) {
					var m = {};
					m[ META ] = val;
					editPost( { meta: m } );
				},
				__nextHasNoMarginBottom: true
			} ),
			value === 'chicago-nb' && el( 'p', { style: { fontSize: '12px', color: '#555', marginTop: '8px', lineHeight: '1.5' } },
				__( 'Notes mode: [cite] renders as a numbered footnote with the full citation. [footnotes] lists those notes (plus any commentary footnotes); [bibliography] renders the separate alphabetical source list.', 'citation-reference-manager' )
			)
		);
	}

	wp.plugins.registerPlugin( 'citekit-style', { render: StylePanel } );
} )( window.wp );
