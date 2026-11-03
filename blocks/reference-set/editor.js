( function () {
	var el                = wp.element.createElement;
	var __                = wp.i18n.__;
	var registerBlockType = wp.blocks.registerBlockType;
	var useBlockProps     = wp.blockEditor.useBlockProps;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var PanelBody         = wp.components.PanelBody;
	var SelectControl     = wp.components.SelectControl;
	var Placeholder       = wp.components.Placeholder;
	var ServerSideRender  = wp.serverSideRender;

	var data = window.CiteKitRefSetBlock || {};
	var sets = data.sets || [];

	var SORTS = [
		{ value: '', label: __( 'As set in the Reference Set', 'citation-reference-manager' ) },
		{ value: 'custom', label: __( 'Custom order', 'citation-reference-manager' ) },
		{ value: 'year_desc', label: __( 'Newest first', 'citation-reference-manager' ) },
		{ value: 'year_asc', label: __( 'Oldest first', 'citation-reference-manager' ) },
		{ value: 'title_asc', label: __( 'Title A–Z', 'citation-reference-manager' ) },
		{ value: 'title_desc', label: __( 'Title Z–A', 'citation-reference-manager' ) },
		{ value: 'author_asc', label: __( 'Author A–Z', 'citation-reference-manager' ) }
	];
	var GROUPS = [
		{ value: '', label: __( 'As set in the Reference Set', 'citation-reference-manager' ) },
		{ value: 'none', label: __( 'None', 'citation-reference-manager' ) },
		{ value: 'year', label: __( 'Year', 'citation-reference-manager' ) },
		{ value: 'type', label: __( 'Source type', 'citation-reference-manager' ) }
	];

	var setOptions = [ { value: '', label: __( 'Choose a set', 'citation-reference-manager' ) } ].concat(
		sets.map( function ( s ) { return { value: s.value, label: s.label + ' (' + s.count + ')' }; } )
	);

	registerBlockType( 'citekit/reference-set', {
		edit: function ( props ) {
			var a   = props.attributes;
			var set = props.setAttributes;
			var blockProps = useBlockProps( { className: 'citekit-reference-set-block' } );

			var controls = [
				el( SelectControl, { key: 'set', label: __( 'Reference Set', 'citation-reference-manager' ), value: a.set, options: setOptions, onChange: function ( v ) { set( { set: v } ); } } ),
				el( SelectControl, { key: 'sort', label: __( 'Sort', 'citation-reference-manager' ), value: a.sort, options: SORTS, onChange: function ( v ) { set( { sort: v } ); } } ),
				el( SelectControl, { key: 'group', label: __( 'Group by', 'citation-reference-manager' ), value: a.group, options: GROUPS, onChange: function ( v ) { set( { group: v } ); } } )
			];
			if ( data.premium && data.styles && data.styles.length ) {
				var styles = [ { value: '', label: __( 'As set in the Reference Set', 'citation-reference-manager' ) } ].concat( data.styles.filter( function ( o ) { return o.value !== ''; } ) );
				controls.push( el( SelectControl, { key: 'style', label: __( 'Citation style', 'citation-reference-manager' ), value: a.style, options: styles, onChange: function ( v ) { set( { style: v } ); } } ) );
			}

			var body;
			if ( ! sets.length ) {
				body = el( Placeholder, { icon: 'excerpt-view', label: __( 'Reference Set', 'citation-reference-manager' ) },
					el( 'p', null, __( 'You have no Reference Sets yet.', 'citation-reference-manager' ) + ' ' ),
					el( 'a', { href: data.admin, target: '_blank', rel: 'noopener noreferrer' }, __( 'Create one under CiteKit → Reference Sets', 'citation-reference-manager' ) )
				);
			} else if ( ! a.set ) {
				body = el( Placeholder, { icon: 'excerpt-view', label: __( 'Reference Set', 'citation-reference-manager' ), instructions: __( 'Choose which set to show.', 'citation-reference-manager' ) },
					el( SelectControl, { value: a.set, options: setOptions, onChange: function ( v ) { set( { set: v } ); }, __nextHasNoMarginBottom: true } )
				);
			} else {
				body = el( ServerSideRender, {
					block: 'citekit/reference-set',
					attributes: a,
					EmptyResponsePlaceholder: function () {
						return el( Placeholder, { icon: 'excerpt-view', label: __( 'Reference Set', 'citation-reference-manager' ) },
							__( 'This set has no references to show yet.', 'citation-reference-manager' ) );
					}
				} );
			}

			return el( wp.element.Fragment, null,
				el( InspectorControls, null, el( PanelBody, { title: __( 'Reference Set', 'citation-reference-manager' ), initialOpen: true }, controls ) ),
				el( 'div', blockProps, body )
			);
		},
		save: function () { return null; }
	} );
} )();
