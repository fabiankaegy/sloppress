/**
 * `@wordpress/block-primitives` in the editor, where primitives are what people edit.
 *
 * The build bundles this into the editor script of an app, and never into what the site loads.
 */

import { Fragment, use, useCallback, useLayoutEffect, useMemo, useState } from 'react';
import { BlockControls, HeadingLevelDropdown, InnerBlocks, RichText as EditableText, store as blockEditorStore, useBlockEditingMode, useBlockProps, useInnerBlocksProps } from '@wordpress/block-editor';
import { getBlockType, registerBlockType } from '@wordpress/blocks';
import { useDispatch, useSelect } from '@wordpress/data';
import { addFilter } from '@wordpress/hooks';
import { RichTextData } from '@wordpress/rich-text';
import { Block, useValue } from './block';
import { IsInLink } from './link';

export { Link } from './link';
export { Audio, Image, Video } from './media';

/** The blocks with a component, from all apps. The site only gives components the attributes of these. */
const withComponent = ( window.__wpReactBlocks ??= new Set() );

const NONE = [];

/** On the site, rich text is HTML. */
const toHtml = ( attributes ) => Object.fromEntries( Object.entries( attributes ).map( ( [ name, value ] ) => [ name, value instanceof RichTextData ? value.toHTMLString() : value ] ) );

export function RichText( { attribute, value, onChange, onKeyUp, ...props } ) {
	const [ text, setText ] = useValue( { attribute, value, onChange } );
	const isInLink = use( IsInLink );
	// Pasted text can still have links.
	const handleChange = isInLink ? ( next ) => setText( String( next ).replace( /<\/?a\b[^>]*>/g, '' ) ) : setText;
	const handleKeyUp = ( event ) => {
		if ( event.key === ' ' ) {
			// It would click the `<button>` or `<summary>` around the text.
			event.preventDefault();
		}
		onKeyUp?.( event );
	};
	return <EditableText identifier={ attribute } withoutInteractiveFormatting={ isInLink } { ...props } value={ text ?? '' } onChange={ handleChange } onKeyUp={ handleKeyUp } />;
}

/** Returns the prop `innerBlocks`. In the editor, each item also has `setAttributes()`. */
function useInnerBlocks( clientId ) {
	const { updateBlockAttributes } = useDispatch( blockEditorStore );
	const ids = useSelect( ( select ) => select( blockEditorStore ).getBlockOrder( clientId ), [ clientId ] );
	const attributes = useSelect( ( select ) => ids.map( select( blockEditorStore ).getBlockAttributes ), [ ids ] );
	const names = useSelect( ( select ) => ids.map( select( blockEditorStore ).getBlockName ), [ ids ] );
	return useMemo(
		() =>
			ids.map( ( id, index ) => ( {
				name: names[ index ],
				...( withComponent.has( names[ index ] ) && { attributes: toHtml( attributes[ index ] ), setAttributes: ( next ) => updateBlockAttributes( id, next ) } ),
			} ) ),
		[ ids, names, attributes, updateBlockAttributes ]
	);
}

/** Is next to each inner block, to find out if the component has a place for them. */
function Probe( { onMount } ) {
	useLayoutEffect( onMount, [ onMount ] );
	return null;
}

/** The controls of the block editor that an attribute can name as its `control`. */
const CONTROLS = {
	headingLevel: ( { definition, value, onChange } ) => <HeadingLevelDropdown options={ definition.enum } value={ value } onChange={ onChange } />,
};

/** The toolbar has the same controls in the same place as in the blocks of WordPress. */
function Toolbar( { name, attributes, setAttributes } ) {
	const isEditable = useBlockEditingMode() === 'default';
	const items = Object.entries( getBlockType( name ).attributes ).filter( ( [ , { control } ] ) => control );
	if ( ! isEditable || ! items.length ) {
		return null;
	}
	return (
		<BlockControls group="block">
			{ items.map( ( [ key, definition ] ) => {
				const Control = CONTROLS[ definition.control ];
				return <Control key={ key } definition={ definition } value={ attributes[ key ] } onChange={ ( value ) => setAttributes( { [ key ]: value } ) } />;
			} ) }
		</BlockControls>
	);
}

function createEdit( Component, Controls ) {
	return function Edit( { name, attributes, setAttributes, context, clientId, isSelected } ) {
		const [ hasPlace, setHasPlace ] = useState( false );
		const onMount = useCallback( () => setHasPlace( true ), [] );
		const innerBlocks = useInnerBlocks( clientId );
		const block = useMemo( () => ( { attributes, setAttributes, postId: context.postId, isSelected } ), [ attributes, setAttributes, context.postId, isSelected ] );
		const props = { attributes: useMemo( () => toHtml( attributes ), [ attributes ] ), setAttributes, context, innerBlocks };
		const outerProps = useBlockProps();
		const { children: result, ...innerProps } = useInnerBlocksProps( outerProps, {
			// People cannot add blocks where they would not see them.
			allowedBlocks: hasPlace ? undefined : NONE,
			__unstableRenderItems( blocks, appender ) {
				// Like on the site, there is one item for each block. The button to add one is a part of the last.
				const children = ( blocks.length ? blocks : [ null ] ).map( ( item, index ) => (
					<Fragment key={ item?.key ?? 'empty' }>
						{ item }
						<Probe onMount={ onMount } />
						{ index >= blocks.length - 1 && appender }
					</Fragment>
				) );
				return (
					<Block value={ block }>
						<Component { ...props } blockProps={ hasPlace ? innerProps : outerProps }>
							{ children }
						</Component>
					</Block>
				);
			},
		} );
		return (
			<>
				<Toolbar name={ name } attributes={ attributes } setAttributes={ setAttributes } />
				{ Controls && <Controls { ...props } clientId={ clientId } isSelected={ isSelected } /> }
				{ result }
			</>
		);
	};
}

/**
 * Registers blocks whose component is also their `edit`.
 *
 * @param {Array}    blocks The name, the component, more settings, and the controls of each block.
 * @param {string[]} others Names of blocks that have a component, but not in the editor.
 */
export function register( blocks, others ) {
	[ ...others, ...blocks.map( ( [ name ] ) => name ) ].forEach( ( name ) => withComponent.add( name ) );
	for ( const [ name, Component, { replaceEdit, ...settings }, Controls ] of blocks ) {
		const edit = createEdit( Component, Controls );
		if ( replaceEdit ) {
			// Everything else stays, above all `save`, so that posts are still valid.
			addFilter( 'blocks.registerBlockType', `react/${ name }`, ( original, block ) => ( block === name ? { ...original, ...settings, edit } : original ) );
		} else if ( ! getBlockType( name ) ) {
			// PHP renders the block from its attributes, so that the HTML in posts never gets out of date.
			registerBlockType( name, { ...settings, edit, save: () => <InnerBlocks.Content /> } );
		}
	}
}
