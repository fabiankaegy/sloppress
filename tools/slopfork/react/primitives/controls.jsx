/**
 * The controls of the block editor that an attribute can name as its `control`.
 *
 * They are where the blocks of WordPress have them: in the toolbar, in the panels for colors and
 * dimensions, or with the generated controls in the settings.
 */

import { useMemo, useState } from 'react';
import {
	BlockControls,
	BlockVerticalAlignmentControl,
	HeadingLevelDropdown,
	InspectorControls,
	JustifyContentControl,
	__experimentalBlockAlignmentMatrixControl as BlockAlignmentMatrixControl,
	__experimentalColorGradientSettingsDropdown as ColorDropdown,
	__experimentalSpacingSizesControl as SpacingSizesControl,
	__experimentalUseMultipleOriginColorsAndGradients as useColorsAndGradients,
	useBlockEditingMode,
} from '@wordpress/block-editor';
import { getBlockType } from '@wordpress/blocks';
import { ComboboxControl, FormTokenField, PanelBody, QueryControls, RangeControl, SelectControl, TextControl, ToggleControl, __experimentalToolsPanelItem as ToolsPanelItem } from '@wordpress/components';
import { useDebounce } from '@wordpress/compose';
import { store as coreStore } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { decodeEntities } from '@wordpress/html-entities';

const TOOLBAR = {
	contentPosition: ( { definition, value, onChange } ) => <BlockAlignmentMatrixControl label={ definition.label } value={ value } onChange={ onChange } />,
	headingLevel: ( { definition, value, onChange } ) => <HeadingLevelDropdown options={ definition.enum } value={ value } onChange={ onChange } />,
	justification: ( { value, onChange } ) => <JustifyContentControl value={ value } onChange={ onChange } />,
	verticalAlignment: ( { value, onChange } ) => <BlockVerticalAlignmentControl value={ value } onChange={ onChange } />,
};

/** Values are ready for `style`, but the controls have the value or the name of a preset. */
function Color( { clientId, attribute, definition, value, onChange } ) {
	const settings = useColorsAndGradients();
	const palette = settings.colors.flatMap( ( { colors } ) => colors );
	const toVariable = ( { slug } ) => `var(--wp--preset--color--${ slug })`;
	const handleChange = ( next ) => {
		const preset = palette.find( ( { color } ) => color === next );
		onChange( preset ? toVariable( preset ) : next );
	};
	return (
		<InspectorControls group="color">
			<ColorDropdown
				settings={ [ { label: definition.label, colorValue: palette.find( ( item ) => toVariable( item ) === value )?.color ?? value, onColorChange: handleChange, enableAlpha: true, clearable: true, resetAllFilter: () => ( { [ attribute ]: undefined } ) } ] }
				panelId={ clientId }
				__experimentalIsRenderedInSidebar
				{ ...settings }
			/>
		</InspectorControls>
	);
}

function Spacing( { clientId, attribute, definition, value, onChange } ) {
	const clear = () => onChange( undefined );
	return (
		<InspectorControls group="dimensions">
			<ToolsPanelItem label={ definition.label } hasValue={ () => value !== undefined } onDeselect={ clear } resetAllFilter={ () => ( { [ attribute ]: undefined } ) } isShownByDefault panelId={ clientId }>
				<SpacingSizesControl
					label={ definition.label }
					sides={ [ 'top' ] }
					showSideInLabel={ false }
					values={ { top: value?.replace( /^var\(--wp--preset--spacing--(.+)\)$/, 'var:preset|spacing|$1' ) } }
					onChange={ ( { top } ) => onChange( top?.replace( /^var:preset\|spacing\|(.+)$/, 'var(--wp--preset--spacing--$1)' ) ) }
				/>
			</ToolsPanelItem>
		</InspectorControls>
	);
}

const PANELS = { color: Color, spacing: Spacing };

const NONE = [];

/** Returns the posts or terms that a search finds, and those that are selected. */
function useRecords( kind, name, selected ) {
	const [ search, setSearch ] = useState( '' );
	const ids = selected.join();
	const records = useSelect(
		( select ) => {
			const get = ( query ) => select( coreStore ).getEntityRecords( kind, name, { ...query, _fields: kind === 'taxonomy' ? 'id,name' : 'id,title' } ) ?? NONE;
			return [ ids ? get( { include: ids, per_page: 100 } ) : NONE, get( { search, per_page: 20 } ) ];
		},
		[ kind, name, ids, search ]
	);
	const byId = useMemo( () => {
		const labels = new Map();
		for ( const { id, name: term, title } of records.flat() ) {
			const label = decodeEntities( term ?? title.rendered );
			// Several can have the same name, or none.
			labels.set( id, label && ! [ ...labels ].some( ( [ other, text ] ) => other !== id && text === label ) ? label : `${ label } #${ id }`.trim() );
		}
		return labels;
	}, [ records ] );
	return [ byId, useDebounce( setSearch, 250 ) ];
}

/** The attribute has the id of one, or an array with those of several. */
const createPicker = ( kind, name, isMultiple ) =>
	function Picker( { data, field, onChange } ) {
		const value = field.getValue( { item: data } );
		const [ records, onSearch ] = useRecords( kind, name, [ value ?? [] ].flat() );
		const change = ( next ) => onChange( { [ field.id ]: next } );
		if ( ! isMultiple ) {
			return <ComboboxControl label={ field.label } value={ value } options={ [ ...records ].map( ( [ id, label ] ) => ( { value: id, label } ) ) } onFilterValueChange={ onSearch } onChange={ ( next ) => change( next ?? undefined ) } allowReset />;
		}
		const ids = new Map( [ ...records ].map( ( [ id, label ] ) => [ label, id ] ) );
		return (
			<FormTokenField
				label={ field.label }
				value={ ( value ?? [] ).map( ( id ) => records.get( id ) ).filter( Boolean ) }
				suggestions={ [ ...ids.keys() ] }
				onInputChange={ onSearch }
				onChange={ ( labels ) => change( labels.map( ( label ) => ids.get( label ) ).filter( Boolean ) ) }
				__experimentalExpandOnFocus
				help=""
			/>
		);
	};

/** The attribute is like `query` of the query loop of WordPress, for `getPosts()`. */
function Query( { data, field, onChange } ) {
	const query = field.getValue( { item: data } ) ?? {};
	const { categories, authors } = useSelect( ( select ) => {
		const { getEntityRecords, getUsers } = select( coreStore );
		return { categories: getEntityRecords( 'taxonomy', 'category', { per_page: 100 } ) ?? NONE, authors: getUsers( { who: 'authors', per_page: 100, _fields: 'id,name' } ) ?? NONE };
	}, [] );
	const change = ( next ) => onChange( { [ field.id ]: { ...query, ...next } } );
	const byName = Object.fromEntries( categories.map( ( category ) => [ category.name, category ] ) );
	const isPost = ( query.postType ?? 'post' ) === 'post';
	return (
		<QueryControls
			order={ query.order ?? 'desc' }
			orderBy={ query.orderBy ?? 'date' }
			onOrderChange={ ( order ) => change( { order } ) }
			onOrderByChange={ ( orderBy ) => change( { orderBy } ) }
			numberOfItems={ query.perPage ?? 5 }
			onNumberOfItemsChange={ ( perPage ) => change( { perPage } ) }
			categorySuggestions={ byName }
			selectedCategories={ categories.filter( ( { id } ) => query.categoryIds?.includes( id ) ) }
			onCategoryChange={ isPost ? ( tokens ) => change( { categoryIds: tokens.map( ( token ) => ( byName[ token ] ?? token ).id ).filter( Boolean ) } ) : undefined }
			authorList={ authors }
			selectedAuthorId={ query.author }
			onAuthorChange={ ( author ) => change( { author: Number( author ) || undefined } ) }
		/>
	);
}

const createRange = ( { minimum, maximum, step } ) =>
	function Range( { data, field, onChange } ) {
		return <RangeControl label={ field.label } value={ field.getValue( { item: data } ) } min={ minimum } max={ maximum } step={ step } onChange={ ( next ) => onChange( { [ field.id ]: next } ) } />;
	};

const FIELDS = {
	post: ( { type, postType = 'post' } ) => createPicker( 'postType', postType, type === 'array' ),
	query: () => Query,
	range: createRange,
	term: ( { type, taxonomy = 'category' } ) => createPicker( 'taxonomy', taxonomy, type === 'array' ),
};

/** Puts the controls that need more than a type with the generated ones, in the settings of the block. */
export const withFields = ( attributes ) =>
	Object.fromEntries( Object.entries( attributes ).map( ( [ name, definition ] ) => [ name, FIELDS[ definition.control ] ? { ...definition, autoGenerateControl: true, Edit: FIELDS[ definition.control ]( definition ) } : definition ] ) );

/** The settings of the current item in a list: the properties that have a `label`. */
export function ItemSettings( { title, properties, item, onChange } ) {
	const fields = Object.entries( properties ?? {} ).filter( ( [ , { label } ] ) => label );
	if ( ! fields.length ) {
		return null;
	}
	return (
		<InspectorControls>
			<PanelBody title={ title }>
				{ fields.map( ( [ name, { type, label, enum: options, default: initial } ] ) => {
					const value = item[ name ] ?? initial;
					const change = ( next ) => onChange( { [ name ]: next } );
					// Fields only have text, but numbers stay numbers.
					if ( options ) {
						return <SelectControl key={ name } label={ label } value={ value } options={ options.map( ( option ) => ( { value: option, label: String( option ) } ) ) } onChange={ ( next ) => change( options.find( ( option ) => String( option ) === next ) ) } />;
					}
					if ( type === 'boolean' ) {
						return <ToggleControl key={ name } label={ label } checked={ !! value } onChange={ change } />;
					}
					const isNumber = type === 'number' || type === 'integer';
					return <TextControl key={ name } type={ isNumber ? 'number' : 'text' } label={ label } value={ value ?? '' } onChange={ ( next ) => change( isNumber ? ( next === '' ? undefined : Number( next ) ) : next ) } />;
				} ) }
			</PanelBody>
		</InspectorControls>
	);
}

/** The controls that are not in the settings. */
export function AttributeControls( { name, clientId, attributes, setAttributes } ) {
	const isEditable = useBlockEditingMode() === 'default';
	const render = ( controls ) =>
		Object.entries( getBlockType( name ).attributes )
			.filter( ( [ , { control } ] ) => controls[ control ] )
			.map( ( [ key, definition ] ) => {
				const Control = controls[ definition.control ];
				return <Control key={ key } attribute={ key } clientId={ clientId } definition={ definition } value={ attributes[ key ] } onChange={ ( value ) => setAttributes( { [ key ]: value } ) } />;
			} );
	if ( ! isEditable ) {
		return null;
	}
	const toolbar = render( TOOLBAR );
	return (
		<>
			{ toolbar.length > 0 && <BlockControls group="block">{ toolbar }</BlockControls> }
			{ render( PANELS ) }
		</>
	);
}
