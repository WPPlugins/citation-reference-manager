/**
 * CiteKit – Bibliography block editor script
 *
 * Uses wp.blocks, wp.element, wp.components, wp.blockEditor globals.
 * No build step required.
 */
( function () {
	var el         = wp.element.createElement;
	var __         = wp.i18n.__;
	var registerBlockType = wp.blocks.registerBlockType;
	var useBlockProps     = wp.blockEditor.useBlockProps;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var PanelBody    = wp.components.PanelBody;
	var TextControl  = wp.components.TextControl;
	var SelectControl = wp.components.SelectControl;

	var STYLES = [
		{ value: '',           label: __( 'Site default', 'reference-manager' ) },
		{ value: 'apa',        label: 'APA 7th edition' },
		{ value: 'mla',        label: 'MLA 9th edition' },
		{ value: 'chicago-ad', label: 'Chicago (Author-Date)' },
		{ value: 'chicago-nb', label: 'Chicago (Notes-Bibliography)' },
		{ value: 'harvard',    label: 'Harvard' },
		{ value: 'ieee',       label: 'IEEE' },
	];

	registerBlockType( 'citekit/bibliography', {

		edit: function ( props ) {
			var attributes    = props.attributes;
			var setAttributes = props.setAttributes;
			var blockProps    = useBlockProps( { className: 'citekit-bibliography-block' } );

			var style = attributes.style || '';
			var title = attributes.title || '';

			var styleLabel = style
				? STYLES.find( function ( s ) { return s.value === style; } )
				: null;
			var displayStyle = styleLabel ? styleLabel.label : __( 'Site default', 'reference-manager' );
			var displayTitle = title || __( 'Works Cited', 'reference-manager' );

			return el(
				wp.element.Fragment,
				null,

				el( InspectorControls, null,
					el( PanelBody, { title: __( 'Bibliography settings', 'reference-manager' ), initialOpen: true },
						el( SelectControl, {
							label: __( 'Citation style', 'reference-manager' ),
							help: __( 'Leave as "Site default" to use the setting from CiteKit → Settings.', 'reference-manager' ),
							value: style,
							options: STYLES,
							onChange: function ( val ) {
								setAttributes( { style: val } );
							},
						} ),
						el( TextControl, {
							label: __( 'Heading', 'reference-manager' ),
							help: __( 'Leave blank to use the site default heading.', 'reference-manager' ),
							placeholder: __( 'Works Cited', 'reference-manager' ),
							value: title,
							onChange: function ( val ) {
								setAttributes( { title: val } );
							},
						} )
					)
				),

				el( 'div', blockProps,
					el( 'div', { className: 'ck-bibliography-editor-preview' },
						el( 'span', { className: 'ck-bibliography-editor-icon' },
							el( 'svg', { width: 16, height: 16, viewBox: '0 0 16 16', fill: 'none', xmlns: 'http://www.w3.org/2000/svg' },
								el( 'path', { d: 'M2 3h12M2 7h12M2 11h8', stroke: 'currentColor', strokeWidth: '1.5', strokeLinecap: 'round' } )
							)
						),
						el( 'span', { className: 'ck-bibliography-editor-label' },
							displayTitle
						),
						el( 'span', { className: 'ck-bibliography-editor-style' },
							displayStyle
						)
					)
				)
			);
		},

		save: function () { return null; },
	} );
} )();
