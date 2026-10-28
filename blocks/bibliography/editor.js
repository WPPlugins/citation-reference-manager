/**
 * CiteKit – Bibliography block editor script
 *
 * The citation *style* is now a post-level setting (Document sidebar →
 * "Citation Style"), so this block no longer offers a per-block style picker.
 * The block keeps only its optional heading override. The `style` attribute is
 * retained in block.json and still honored on render for legacy posts.
 *
 * Uses wp.blocks, wp.element, wp.components, wp.blockEditor globals. No build step.
 */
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
			var displayTitle = title || __( 'Works Cited', 'reference-manager' );

			return el(
				wp.element.Fragment,
				null,

				el( InspectorControls, null,
					el( PanelBody, { title: __( 'Bibliography settings', 'reference-manager' ), initialOpen: true },
						el( TextControl, {
							label: __( 'Heading', 'reference-manager' ),
							help: __( 'Leave blank to use the site default heading.', 'reference-manager' ),
							placeholder: __( 'Works Cited', 'reference-manager' ),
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
