
( function () {
	var el         = wp.element.createElement;
	var __         = wp.i18n.__;
	var registerBlockType = wp.blocks.registerBlockType;
	var useBlockProps     = wp.blockEditor.useBlockProps;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var PanelBody    = wp.components.PanelBody;
	var TextControl  = wp.components.TextControl;

	registerBlockType( 'citekit/bibliography', {

		edit: function ( props ) {
			var attributes    = props.attributes;
			var setAttributes = props.setAttributes;
			var blockProps    = useBlockProps( { className: 'citekit-bibliography-block' } );

			var title = attributes.title || '';
			var siteTitle = ( window.citekitAjax && window.citekitAjax.bibTitle ) || __( 'Sources', 'reference-manager' );
			var displayTitle = title || siteTitle;

			return el(
				wp.element.Fragment,
				null,

				el( InspectorControls, null,
					el( PanelBody, { title: __( 'Bibliography settings', 'reference-manager' ), initialOpen: true },
						el( TextControl, {
							label: __( 'Heading', 'reference-manager' ),
							help: __( 'Leave blank to use the standard heading for the citation style.', 'reference-manager' ),
							placeholder: siteTitle,
							value: title,
							onChange: function ( val ) {
								setAttributes( { title: val } );
							},
						} ),
						el( 'p', { style: { fontSize: '12px', color: '#757575', marginTop: '8px' } },
							( window.citekitAjax && window.citekitAjax.premium )
								? __( 'Citation style is set for the whole post under "Citation Style" in the document sidebar.', 'reference-manager' )
								: __( 'Citation style follows the site-wide setting in CiteKit Settings.', 'reference-manager' )
						)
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
						)
					)
				)
			);
		},

		save: function () { return null; },
	} );
} )();
