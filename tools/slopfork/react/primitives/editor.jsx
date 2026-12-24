/**
 * `@wordpress/block-primitives` in the editor, where primitives are what people edit.
 *
 * The build bundles this into the editor script of an app, and never into what the site loads.
 */

import { createElement, Fragment, use, useCallback, useLayoutEffect, useMemo, useRef, useState, useSyncExternalStore } from 'react';
import { InnerBlocks, RichText as EditableText, store as blockEditorStore, useBlockEditContext, useBlockProps, useInnerBlocksProps } from '@wordpress/block-editor';
import { getBlockSupport, getBlockType, hasBlockSupport, registerBlockType } from '@wordpress/blocks';
import { useDispatch, useSelect } from '@wordpress/data';
import { addFilter } from '@wordpress/hooks';
import { RichTextData } from '@wordpress/rich-text';
import { Block, useValue } from './block';
import { AttributeControls, withFields } from './controls';
import { join, skips, useSkippedProps } from './inner-props';
import { iconProps } from './icon-props';
import { useItem } from './item';
import { useKeyboard } from './keyboard';
import { TextsInLink } from './link';
import { UNKNOWN, UnknownTexts, withUnknown } from './unknown';

export { DateTime } from './date-time';
export { Icon } from './icon';
export { Repeat } from './item';
export { Link } from './link';
export { Audio, Image, Video } from './media';
export { NextPage, PageNumbers, Pagination, PreviousPage } from './pagination';
export { Query } from './query';

/**
 * The blocks of all apps: the names of those with a component, and the current `edit` of those in the editor.
 *
 * The site only gives components the attributes of blocks with a component. An `edit` can change while
 * someone works on it, because `reload.js` runs the script of the app again.
 */
const { withComponent, edits, listeners } = ( window.__wpReactBlocks ??= { withComponent: new Set(), edits: new Map(), listeners: new Set() } );

function subscribe( listener ) {
	listeners.add( listener );
	return () => listeners.delete( listener );
}

const NONE = [];

/** A text that is only a live value, such as the title of a post in a card. */
const LIVE_VALUE = /^<data [^>]*class="wp-bit"[^>]*>[^<]*<\/data>$/;

/** On the site, rich text is HTML, and only the editor has the values that the block does not know in one attribute. */
const toHtml = ( { [ UNKNOWN ]: unknown, ...attributes } ) => Object.fromEntries( Object.entries( attributes ).map( ( [ name, value ] ) => [ name, value instanceof RichTextData ? value.toHTMLString() : value ] ) );

export function RichText( { attribute, value, onChange, onClick, onKeyDown, onKeyUp, ...props } ) {
	const [ text, setValue ] = useValue( { attribute, value, onChange } );
	const textsInLink = use( TextsInLink );
	const item = useItem();
	const element = useRef( null );
	const { onMerge } = use( Block );
	const { name } = useBlockEditContext();
	// A block without a text is then the same as a new one, for example when Backspace leaves it.
	const isOptional = attribute && ! item && getBlockType( name ).attributes[ attribute ]?.default === undefined;
	const setText = ( next ) => setValue( isOptional && ! next?.length ? undefined : next );
	const { goOn, leaveGroup, removeEmpty } = useKeyboard( element );
	useLayoutEffect( () => {
		const entry = { isEmpty: ! text?.length, setText };
		textsInLink?.add( entry );
		return () => textsInLink?.delete( entry );
	} );
	// Pasted text can still have links.
	const handleChange = textsInLink ? ( next ) => setText( String( next ).replace( /<\/?a\b[^>]*>/g, '' ) ) : setText;
	const handleKeyDown = ( event ) => {
		const { key, shiftKey, nativeEvent } = event;
		const isEnter = key === 'Enter' && ! shiftKey;
		const isHandled = ! nativeEvent.isComposing && ( item ? ( isEnter && props.disableLineBreaks && ( item.addNext(), true ) ) || ( key === 'Backspace' && item.removeEmpty( attribute ) ) : isEnter && onMerge && leaveGroup() );
		if ( isHandled ) {
			event.preventDefault();
			event.stopPropagation();
		} else {
			onKeyDown?.( event );
		}
	};
	const handleClick = ( event ) => {
		// A click that puts the cursor into the title opens what belongs to it, but does not close it again.
		if ( event.target.closest( '[aria-expanded="true"], details[open] > summary' ) ) {
			event.preventDefault();
			event.stopPropagation();
		}
		onClick?.( event );
	};
	const handleKeyUp = ( event ) => {
		if ( event.key === ' ' ) {
			// It would click the `<button>` or `<summary>` around the text.
			event.preventDefault();
		}
		onKeyUp?.( event );
	};
	const isLive = LIVE_VALUE.test( String( text ?? '' ) );
	return (
		<>
			{ isLive && (
				// The color marks a value inside of a sentence. Here it would cover all of the text.
				<style href="wp-block-primitives-live-value" precedence="default">
					{ '.is-live-value:not(:hover, :focus) [data-rich-text-inner-html] { background: none; }' }
				</style>
			) }
			<EditableText
				ref={ element }
				identifier={ attribute && `${ item?.path ?? '' }${ attribute }` }
				withoutInteractiveFormatting={ !! textsInLink }
				// In a list, Enter adds an item, or a line. Blocks with the support `splitting` leave it to the block editor.
				__unstableOnSplitAtEnd={ item || onMerge ? undefined : goOn }
				onMerge={ item ? undefined : onMerge }
				onRemove={ removeEmpty }
				{ ...props }
				className={ isLive ? `${ props.className ?? '' } is-live-value` : props.className }
				value={ text ?? '' }
				onChange={ handleChange }
				onClick={ handleClick }
				onKeyDown={ handleKeyDown }
				onKeyUp={ handleKeyUp }
			/>
		</>
	);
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

function createEdit( Component, Controls ) {
	return function Edit( { name, attributes, setAttributes, context, clientId, isSelected, mergeBlocks } ) {
		const onMerge = hasBlockSupport( name, 'splitting' ) ? mergeBlocks : undefined;
		const [ hasPlace, setHasPlace ] = useState( false );
		const onMount = useCallback( () => setHasPlace( true ), [] );
		const innerBlocks = useInnerBlocks( clientId );
		const block = useMemo( () => ( { attributes, setAttributes, postId: context.postId, isSelected, onMerge } ), [ attributes, setAttributes, context.postId, isSelected, onMerge ] );
		const props = { attributes: useMemo( () => toHtml( attributes ), [ attributes ] ), setAttributes, context, innerBlocks };
		const root = useRef( null );
		const outerProps = useBlockProps( { ref: root } );
		const skippedProps = useSkippedProps( name, attributes );
		const isInner = skips( name, 'layout' );
		const layout = attributes.layout ?? getBlockSupport( name, [ 'layout', 'default' ] );
		const { children: result, ...innerProps } = useInnerBlocksProps( isInner ? {} : outerProps, {
			// People cannot add blocks where they would not see them.
			allowedBlocks: hasPlace ? undefined : NONE,
			// Blocks in a row move to the left and to the right.
			orientation: layout?.type === 'flex' && layout.orientation !== 'vertical' ? 'horizontal' : undefined,
			__unstableRenderItems( blocks, appender ) {
				// Like on the site, there is one item for each block. The button to add one is a part of the last.
				const children = ( blocks.length ? blocks : [ null ] ).map( ( item, index ) => (
					<Fragment key={ item?.key ?? 'empty' }>
						{ item }
						<Probe onMount={ onMount } />
						{ index >= blocks.length - 1 && appender }
					</Fragment>
				) );
				const all = isInner
					? { blockProps: outerProps, innerProps: { ...skippedProps, ...innerProps, className: join( skippedProps.className, innerProps.className ) } }
					: // The layout is also for blocks without inner blocks.
						{ blockProps: hasPlace ? innerProps : { ...outerProps, className: innerProps.className.replace( 'block-editor-block-list__layout', '' ) }, innerProps: skippedProps };
				return (
					<Block value={ { ...block, root, children } }>
						<Component { ...props } { ...all }>
							{ children }
						</Component>
					</Block>
				);
			},
		} );
		return (
			<>
				<AttributeControls name={ name } clientId={ clientId } attributes={ attributes } setAttributes={ setAttributes } />
				<UnknownTexts unknown={ attributes[ UNKNOWN ] } setAttributes={ setAttributes } />
				{ Controls && <Controls { ...props } clientId={ clientId } isSelected={ isSelected } /> }
				{ result }
			</>
		);
	};
}

/** Backspace at the start of a block with the support `splitting` adds its text to that of the block before. */
const createMerge = ( name ) => ( first, second ) => {
	const [ key ] = Object.entries( getBlockType( name ).attributes ).find( ( [ , { role, type } ] ) => role === 'content' && /^(string|rich-text)$/.test( type ) );
	return { [ key ]: `${ first[ key ] ?? '' }${ second[ key ] ?? '' }` };
};

/** Creates the icon of a block from a file. */
export const toIcon = ( svg ) => () => <span { ...iconProps( svg, 24, {} ) } />;

/**
 * Registers blocks whose component is also their `edit`.
 *
 * @param {Array}    blocks The name, the component, more settings, and the controls of each block.
 * @param {string[]} others Names of blocks that have a component, but not in the editor.
 */
export function register( blocks, others ) {
	others.forEach( ( name ) => withComponent.add( name ) );
	for ( const [ name, Component, { replaceEdit, splitting, ...settings }, Controls ] of blocks ) {
		withComponent.add( name );
		const isUpdate = edits.has( name );
		edits.set( name, createEdit( Component, Controls ) );
		if ( isUpdate ) {
			listeners.forEach( ( listener ) => listener() );
			continue;
		}
		const edit = ( props ) => createElement( useSyncExternalStore( subscribe, () => edits.get( name ) ), props );
		addFilter( 'blocks.registerBlockType', `react/${ name }`, ( original, block ) => {
			if ( block !== name ) {
				return original;
			}
			// To replace the editor of a block keeps everything else, above all `save`, so that posts are still valid.
			const attributes = withFields( original.attributes );
			return { ...original, ...( replaceEdit && { ...settings, edit } ), attributes: replaceEdit ? attributes : withUnknown( attributes ) };
		} );
		if ( ! replaceEdit && ! getBlockType( name ) ) {
			// PHP renders the block from its attributes, so that the HTML in posts never gets out of date.
			registerBlockType( name, { ...settings, edit, save: () => <InnerBlocks.Content />, ...( splitting && { merge: createMerge( name ) } ) } );
		}
	}
}
