/**
 * CiteKit — Footnotes block editor script
 *
 * Standalone Gutenberg block that renders the collected footnotes list
 * (equivalent to the [footnotes] shortcode). Place at the end of the post.
 *
 * Mirrors the Bibliography block pattern — no build step, uses wp.* globals.
 */
( function () {
	var el                = wp.element.createElement;
	var __                = wp.i18n.__;
	var registerBlockType = wp.blocks.registerBlockType;
	var useBlockProps     = wp.blockEditor.useBlockProps;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var PanelBody         = wp.components.PanelBody;
	var TextControl       = wp.components.TextControl;

	registerBlockType( 'citekit/footnotes', {

		edit: function ( props ) {
			var attributes    = props.attributes;
			var setAttributes = props.setAttributes;
			var blockProps    = useBlockProps( { className: 'citekit-footnotes-block' } );

			var title        = attributes.title || '';
			var displayTitle = title || __( 'Footnotes', 'reference-manager' );

			return el(
				wp.element.Fragment,
				null,

				el( InspectorControls, null,
					el( PanelBody, { title: __( 'Footnotes settings', 'reference-manager' ), initialOpen: true },
						el( TextControl, {
							label:       __( 'Heading', 'reference-manager' ),
							help:        __( 'Leave blank to render with no heading.', 'reference-manager' ),
							placeholder: __( 'Footnotes', 'reference-manager' ),
							value:       title,
							onChange:    function ( val ) { setAttributes( { title: val } ); },
						} )
					)
				),

				el( 'div', blockProps,
					el( 'div', { className: 'ck-footnotes-editor-preview' },
						el( 'span', { className: 'ck-footnotes-editor-icon' },
							el( 'svg', { width: 16, height: 16, viewBox: '0 0 16 16', fill: 'none', xmlns: 'http://www.w3.org/2000/svg' },
								el( 'path', { d: 'M3 4h1M3 8h1M3 12h1M6 4h7M6 8h7M6 12h7', stroke: 'currentColor', strokeWidth: '1.5', strokeLinecap: 'round' } )
							)
						),
						el( 'span', { className: 'ck-footnotes-editor-label' }, displayTitle ),
						el( 'span', { className: 'ck-footnotes-editor-note' }, __( 'Renders collected [footnote] entries', 'reference-manager' ) )
					)
				)
			);
		},

		save: function () { return null; },
	} );
} )();
