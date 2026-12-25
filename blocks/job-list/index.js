/**
 * Job list block in the editor: a server-rendered preview and the empty text in the sidebar (SPEC §8 F2).
 * Plain JavaScript on WordPress globals, so there is no build step. Nothing of ours loads on the front end.
 */
( function ( blocks, blockEditor, components, element, i18n, serverSideRender ) {
	const el = element.createElement;
	const __ = i18n.__;

	blocks.registerBlockType( 'performant-careers/job-list', {
		edit( props ) {
			return el(
				element.Fragment,
				null,
				el(
					blockEditor.InspectorControls,
					null,
					el(
						components.PanelBody,
						{ title: __( 'Settings', 'performant-careers' ) },
						el( components.TextControl, {
							label: __( 'Text when no jobs are open', 'performant-careers' ),
							value: props.attributes.emptyText,
							onChange( value ) {
								props.setAttributes( { emptyText: value } );
							},
							__nextHasNoMarginBottom: true,
							__next40pxDefaultSize: true,
						} )
					)
				),
				el(
					'div',
					blockEditor.useBlockProps(),
					el( serverSideRender, {
						block: 'performant-careers/job-list',
						attributes: props.attributes,
					} )
				)
			);
		},
		save() {
			return null;
		},
	} );
} )( window.wp.blocks, window.wp.blockEditor, window.wp.components, window.wp.element, window.wp.i18n, window.wp.serverSideRender );
