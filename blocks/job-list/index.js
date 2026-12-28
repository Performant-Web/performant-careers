/**
 * Job list block in the editor: a server-rendered preview, the empty text, the employment type and the category in
 * the sidebar (SPEC §8 F2, F7, F9).
 * Plain JavaScript on WordPress globals, so there is no build step. Nothing of ours loads on the front end.
 */
( function ( blocks, blockEditor, components, data, element, i18n, serverSideRender ) {
	const el = element.createElement;
	const __ = i18n.__;

	// The values Fields::EMPLOYMENT_TYPES stores, with the words the job page shows (SPEC §15, 4).
	const TYPES = [
		{ value: '', label: __( 'All types', 'performant-careers' ) },
		{ value: 'FULL_TIME', label: __( 'Full time', 'performant-careers' ) },
		{ value: 'PART_TIME', label: __( 'Part time', 'performant-careers' ) },
		{ value: 'CONTRACTOR', label: __( 'Contractor', 'performant-careers' ) },
		{ value: 'TEMPORARY', label: __( 'Temporary', 'performant-careers' ) },
		{ value: 'INTERN', label: __( 'Internship', 'performant-careers' ) },
		{ value: 'VOLUNTEER', label: __( 'Volunteer', 'performant-careers' ) },
		{ value: 'PER_DIEM', label: __( 'Per diem', 'performant-careers' ) },
		{ value: 'OTHER', label: __( 'Other', 'performant-careers' ) },
	];

	/**
	 * Whether a saved type is one no job can have: set, and not one of the list (trimmed and upper-cased, as the server does).
	 *
	 * @param {string} type The attribute.
	 * @return {boolean} True for a misspelt or hand-edited value.
	 */
	function isUnknownType( type ) {
		const normal = String( type || '' ).trim().toUpperCase();
		return '' !== normal && ! TYPES.some( ( option ) => option.value === normal );
	}

	// Every category by name, hierarchy shown flat (SPEC §8 F9 "Setting list"); terms no open job has included.
	const TERMS_QUERY = { per_page: -1, orderby: 'name', order: 'asc', hide_empty: false, _fields: 'id,name,slug' };

	/**
	 * The category options: "All categories", then every loaded term by name, then a saved slug not among them.
	 *
	 * @param {Array|null} terms    The loaded terms, or null while they load (or when the user can't read them).
	 * @param {string}     category The attribute.
	 * @return {{options: Array, unknown: boolean}} The options, and whether the saved slug is unknown.
	 */
	function categoryOptions( terms, category ) {
		const options = [ { value: '', label: __( 'All categories', 'performant-careers' ) } ];
		if ( ! Array.isArray( terms ) ) {
			return { options: category ? options.concat( [ { value: category, label: category } ] ) : options, unknown: false };
		}
		terms.forEach( ( term ) => options.push( { value: term.slug, label: term.name } ) );
		const normal = String( category || '' ).trim().toLowerCase();
		const unknown = '' !== normal && ! terms.some( ( term ) => term.slug === normal );
		return { options: unknown ? options.concat( [ { value: category, label: category } ] ) : options, unknown };
	}

	blocks.registerBlockType( 'performant-careers/job-list', {
		edit( props ) {
			const terms = data.useSelect(
				( select ) => select( 'core' ).getEntityRecords( 'taxonomy', 'perfcareers_category', TERMS_QUERY ),
				[]
			);
			const categories = categoryOptions( terms, props.attributes.category );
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
						} ),
						el( components.SelectControl, {
							label: __( 'Employment type', 'performant-careers' ),
							value: props.attributes.employmentType,
							options: isUnknownType( props.attributes.employmentType )
								? TYPES.concat( [ { value: props.attributes.employmentType, label: props.attributes.employmentType } ] )
								: TYPES,
							onChange( value ) {
								props.setAttributes( { employmentType: value } );
							},
							__nextHasNoMarginBottom: true,
							__next40pxDefaultSize: true,
						} ),
						el( components.SelectControl, {
							label: __( 'Category', 'performant-careers' ),
							value: props.attributes.category,
							options: categories.options,
							onChange( value ) {
								props.setAttributes( { category: value } );
							},
							__nextHasNoMarginBottom: true,
							__next40pxDefaultSize: true,
						} )
					)
				),
				el(
					'div',
					blockEditor.useBlockProps(),
					isUnknownType( props.attributes.employmentType ) &&
						el( components.Notice, { status: 'warning', isDismissible: false }, __( 'No job has this type.', 'performant-careers' ) ),
					categories.unknown &&
						el( components.Notice, { status: 'warning', isDismissible: false }, __( 'No job has this category.', 'performant-careers' ) ),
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
} )( window.wp.blocks, window.wp.blockEditor, window.wp.components, window.wp.data, window.wp.element, window.wp.i18n, window.wp.serverSideRender );
