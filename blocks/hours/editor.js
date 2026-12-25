/**
 * The Opening Hours block in the editor: two toggles and a server-side preview (SPEC F3).
 * Plain JavaScript, no build step: WordPress loads the globals listed in editor.asset.php.
 */
( function ( wp ) {
	const el = wp.element.createElement;
	const __ = wp.i18n.__;
	const { InspectorControls, useBlockProps } = wp.blockEditor;
	const { PanelBody, ToggleControl } = wp.components;
	const ServerSideRender = wp.serverSideRender;

	function EmptyHours() {
		return el(
			'p',
			null,
			__( 'No opening hours yet. Enter them under Settings, then they show here.', 'performant-opening-hours' )
		);
	}

	function Edit( { attributes, setAttributes } ) {
		return el(
			'div',
			useBlockProps(),
			el(
				InspectorControls,
				null,
				el(
					PanelBody,
					{ title: __( 'Show', 'performant-opening-hours' ) },
					el( ToggleControl, {
						__nextHasNoMarginBottom: true,
						label: __( 'Open now label', 'performant-opening-hours' ),
						checked: attributes.showLabel,
						onChange: ( value ) => setAttributes( { showLabel: value } ),
					} ),
					el( ToggleControl, {
						__nextHasNoMarginBottom: true,
						label: __( 'Upcoming closures and changed hours', 'performant-opening-hours' ),
						checked: attributes.showExceptions,
						onChange: ( value ) => setAttributes( { showExceptions: value } ),
					} )
				)
			),
			el( ServerSideRender, {
				block: 'performant-opening-hours/hours',
				attributes,
				EmptyResponsePlaceholder: EmptyHours,
			} )
		);
	}

	wp.blocks.registerBlockType( 'performant-opening-hours/hours', {
		edit: Edit,
		save: () => null,
	} );
} )( window.wp );
