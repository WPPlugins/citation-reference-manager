/**
 * CiteKit Schema — editor sidebar toggle.
 * Adds an "Add Citation Schema to Post" checkbox to the document settings
 * sidebar, bound to the _citekit_schema post-meta. No build step: uses the
 * WordPress script globals directly.
 */
( function ( wp ) {
	'use strict';
	if ( ! wp || ! wp.plugins || ! wp.element || ! wp.data || ! wp.components ) {
		return;
	}
	var Panel = ( wp.editor && wp.editor.PluginDocumentSettingPanel )
		|| ( wp.editPost && wp.editPost.PluginDocumentSettingPanel );
	if ( ! Panel ) {
		return;
	}

	var el              = wp.element.createElement;
	var CheckboxControl = wp.components.CheckboxControl;
	var useSelect       = wp.data.useSelect;
	var useDispatch     = wp.data.useDispatch;
	var META            = ( window.citekitSchema && window.citekitSchema.meta ) || '_citekit_schema';

	function SchemaPanel() {
		var checked = useSelect( function ( select ) {
			var meta = select( 'core/editor' ).getEditedPostAttribute( 'meta' ) || {};
			return !! meta[ META ];
		}, [] );
		var editPost = useDispatch( 'core/editor' ).editPost;

		return el(
			Panel,
			{ name: 'citekit-schema-panel', title: 'Citation Schema' },
			el( CheckboxControl, {
				label: 'Add Citation Schema to Post',
				help: 'Outputs schema.org structured data for the works cited on this page.',
				checked: checked,
				onChange: function ( val ) {
					var m = {};
					m[ META ] = val;
					editPost( { meta: m } );
				}
			} )
		);
	}

	wp.plugins.registerPlugin( 'citekit-schema', { render: SchemaPanel } );
} )( window.wp );
