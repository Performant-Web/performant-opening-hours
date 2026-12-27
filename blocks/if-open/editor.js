/**
 * The "show when" container block: any blocks inside, shown when open or when closed (SPEC F7).
 * Plain JavaScript, no build step. Both states' content shows in the editor, with a one-line label.
 */
( function ( wp ) {
	const el = wp.element.createElement;
	const __ = wp.i18n.__;
	const { InspectorControls, InnerBlocks, useBlockProps } = wp.blockEditor;
	const { PanelBody, SelectControl } = wp.components;

	function Edit( { attributes, setAttributes } ) {
		const label =
			'closed' === attributes.state
				? __( 'Shown when closed', 'performant-opening-hours' )
				: __( 'Shown when open', 'performant-opening-hours' );

		return el(
			'div',
			useBlockProps(),
			el(
				InspectorControls,
				null,
				el(
					PanelBody,
					{ title: __( 'Show when', 'performant-opening-hours' ) },
					el( SelectControl, {
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
						label: __( 'Show when', 'performant-opening-hours' ),
						value: attributes.state,
						options: [
							{ label: __( 'Open', 'performant-opening-hours' ), value: 'open' },
							{ label: __( 'Closed', 'performant-opening-hours' ), value: 'closed' },
						],
						onChange: ( value ) => setAttributes( { state: value } ),
						help: __(
							"The content is in the page's HTML either way, so don't put anything private here.",
							'performant-opening-hours'
						),
					} )
				)
			),
			el( 'p', { className: 'perfhours-if-label' }, el( 'em', null, label ) ),
			el( InnerBlocks )
		);
	}

	wp.blocks.registerBlockType( 'performant-opening-hours/if-open', {
		edit: Edit,
		save: () => el( InnerBlocks.Content ),
	} );
} )( window.wp );
