/**
 * CiteKit – Glossary block editor script
 *
 * Server-rendered: the block calls the same sc_glossary() the [glossary]
 * shortcode does, so the markup and the DefinedTermSet JSON-LD have exactly one
 * source. The editor shows a placeholder, not a preview.
 *
 * `view` picks what renders — the term list or the index. `group` is the axis
 * both share, so an index can never be organised differently from the list it
 * points into. `examples` is meaningless in the index view, and the inspector
 * hides it there rather than offering a control that does nothing.
 *
 * The concept list is handed over as CiteKitGlossaryBlock.concepts by an inline
 * script printed at registration — no fetch, no REST route, and it is current
 * for every editor load.
 *
 * Uses wp.blocks, wp.element, wp.components, wp.blockEditor globals. No build step.
 */
( function () {
	var el                = wp.element.createElement;
	var __                = wp.i18n.__;
	var registerBlockType = wp.blocks.registerBlockType;
	var useBlockProps     = wp.blockEditor.useBlockProps;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var PanelBody         = wp.components.PanelBody;
	var SelectControl     = wp.components.SelectControl;
	var TextControl       = wp.components.TextControl;
	var ToggleControl     = wp.components.ToggleControl;

	var data      = window.CiteKitGlossaryBlock || {};
	var concepts  = data.concepts || [];
	var termCount = typeof data.termCount === 'number' ? data.termCount : null;

	var conceptOptions = [ { label: __( 'All concepts', 'reference-manager' ), value: '' } ];
	concepts.forEach( function ( c ) {
		conceptOptions.push( { label: c, value: c } );
	} );

	registerBlockType( 'citekit/glossary', {

		edit: function ( props ) {
			var attributes    = props.attributes;
			var setAttributes = props.setAttributes;
			var blockProps    = useBlockProps( { className: 'citekit-glossary-block' } );

			var view      = attributes.view === 'toc' ? 'toc' : 'terms';
			var byConcept = attributes.group === 'concept';
			var concept   = attributes.concept || '';

			var label = view === 'toc'
				? ( byConcept ? __( 'Glossary index — concepts', 'reference-manager' )
				              : __( 'Glossary index — terms', 'reference-manager' ) )
				: __( 'Glossary', 'reference-manager' );

			if ( concept ) {
				label = label + ' — ' + concept;
			}

			var note;
			if ( termCount === 0 ) {
				note = __( 'No glossary terms yet. Add them under CiteKit → Glossary.', 'reference-manager' );
			} else if ( view === 'toc' ) {
				note = byConcept
					? __( 'Links to each concept section.', 'reference-manager' )
					: __( 'Links to each term definition.', 'reference-manager' );
			} else {
				note = byConcept
					? __( 'Terms grouped under concept headings.', 'reference-manager' )
					: __( 'Terms listed alphabetically.', 'reference-manager' );
			}

			var controls = [
				el( SelectControl, {
					key: 'view',
					label: __( 'Show', 'reference-manager' ),
					value: view,
					options: [
						{ label: __( 'Term list', 'reference-manager' ), value: 'terms' },
						{ label: __( 'Index only', 'reference-manager' ), value: 'toc' },
					],
					onChange: function ( val ) {
						setAttributes( { view: val } );
					},
				} ),

				el( SelectControl, {
					key: 'group',
					label: __( 'Organise by', 'reference-manager' ),
					help: view === 'toc'
						? __( 'Also decides whether the index lists concepts or terms.', 'reference-manager' )
						: __( 'Also decides what an index block on this page lists.', 'reference-manager' ),
					value: byConcept ? 'concept' : 'alphabetical',
					options: [
						{ label: __( 'Alphabetical', 'reference-manager' ), value: 'alphabetical' },
						{ label: __( 'Concept', 'reference-manager' ), value: 'concept' },
					],
					onChange: function ( val ) {
						setAttributes( { group: val } );
					},
				} ),

				concepts.length
					? el( SelectControl, {
						key: 'concept',
						label: __( 'Limit to concept', 'reference-manager' ),
						help: __( 'Use the same value on the index and the list, or the index will link to terms that are not on the page.', 'reference-manager' ),
						value: concept,
						options: conceptOptions,
						onChange: function ( val ) {
							setAttributes( { concept: val } );
						},
					} )
					: el( TextControl, {
						key: 'concept',
						label: __( 'Limit to concept', 'reference-manager' ),
						help: __( 'Leave blank to include every term.', 'reference-manager' ),
						value: concept,
						onChange: function ( val ) {
							setAttributes( { concept: val } );
						},
					} ),
			];

			if ( view !== 'toc' ) {
				controls.push(
					el( ToggleControl, {
						key: 'examples',
						label: __( 'Show examples', 'reference-manager' ),
						checked: !! attributes.examples,
						onChange: function ( val ) {
							setAttributes( { examples: !! val } );
						},
					} )
				);
			}

			return el(
				wp.element.Fragment,
				null,

				el( InspectorControls, null,
					el( PanelBody, { title: __( 'Glossary settings', 'reference-manager' ), initialOpen: true }, controls )
				),

				el( 'div', blockProps,
					el( 'div', { className: 'ck-glossary-editor-preview' },
						el( 'span', { className: 'ck-glossary-editor-icon' },
							el( 'svg', { width: 16, height: 16, viewBox: '0 0 16 16', fill: 'none', xmlns: 'http://www.w3.org/2000/svg' },
								view === 'toc'
									? el( 'path', { d: 'M3 3.5h10M3 8h10M3 12.5h6', stroke: 'currentColor', strokeWidth: '1.5', strokeLinecap: 'round' } )
									: el( 'path', { d: 'M3 2h7a2 2 0 0 1 2 2v10H5a2 2 0 0 1-2-2V2Z', stroke: 'currentColor', strokeWidth: '1.5', strokeLinejoin: 'round' } )
							)
						),
						el( 'span', { className: 'ck-glossary-editor-label' }, label ),
						el( 'span', { className: 'ck-glossary-editor-note' }, note )
					)
				)
			);
		},

		save: function () { return null; },
	} );
} )();
