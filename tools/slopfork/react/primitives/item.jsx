/** `Repeat` in the editor: people edit a list of items in place, and the toolbar has what changes the list. */

import { createContext, use, useEffect, useLayoutEffect, useRef, useState } from 'react';
import { BlockControls, store as blockEditorStore, useBlockEditContext, useBlockEditingMode } from '@wordpress/block-editor';
import { getBlockType } from '@wordpress/blocks';
import { ToolbarButton, ToolbarDropdownMenu, ToolbarGroup } from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { __, sprintf } from '@wordpress/i18n';
import { plus } from '@wordpress/icons';
import { Block, updateFile, useValue } from './block';
import { ItemSettings } from './controls';

/** The item around a primitive: its `path`, whether it is the current one and has the cursor itself, and functions for its keys. */
export const Item = createContext( null );

export const useItem = () => use( Item );

/** Only the current item has its controls in the toolbar. */
export function ItemControls( props ) {
	const item = use( Item );
	return item && ! item.hasControls ? null : <BlockControls { ...props } />;
}

const FIRST = [ [], [ {} ] ];

const isEmpty = ( item ) => ! Object.values( item ?? {} ).some( ( value ) => value !== undefined && value !== '' && value !== false );

/** Puts files in the first item without one, and in new ones after that. Files that upload arrive one by one, and more than once. */
function addValues( items, position, key, values ) {
	return values.reduce( ( list, value ) => {
		const isKnown = list.findIndex( ( item ) => value.id && item[ key ]?.id === value.id );
		const next = list.findIndex( ( item, index ) => index >= position && ! item[ key ] );
		if ( isKnown >= 0 || next >= 0 ) {
			const at = isKnown >= 0 ? isKnown : next;
			return list.with( at, { ...list[ at ], [ key ]: updateFile( list[ at ][ key ], value ) } );
		}
		return [ ...list, { [ key ]: value } ];
	}, items );
}

export function Repeat( { attribute, value, onChange, label, orientation = 'vertical', optional = false, tagName: Tag, children, ...props } ) {
	const block = use( Block );
	const [ saved, save ] = useValue( { attribute, value, onChange } );
	// Without any item, there would be nothing to edit, unless people can add the first one with the toolbar.
	const items = saved?.length ? saved : FIRST[ optional ? 0 : 1 ];
	// Uploads end later, and must not undo what people did in the meantime.
	const latest = useRef( items );
	useLayoutEffect( () => {
		latest.current = items;
	}, [ items ] );
	const setItems = ( next ) => {
		latest.current = next;
		save( next );
	};
	const parent = use( Item );
	const { clientId, name: blockName } = useBlockEditContext();
	const { selectionChange } = useDispatch( blockEditorStore );
	const path = `${ parent?.path ?? '' }${ attribute ?? label ?? 'items' }`;
	const focused = useSelect( ( select ) => {
		const { attributeKey, clientId: id } = select( blockEditorStore ).getSelectionStart();
		return id === clientId ? attributeKey : undefined;
	}, [ clientId ] );
	// Texts tell the block editor where the cursor is. Other primitives call `select()`.
	const [ picked, setPicked ] = useState( { index: 0, focused } );
	const index = focused?.startsWith( `${ path }.` ) && focused !== picked.focused ? parseInt( focused.slice( path.length + 1 ), 10 ) : picked.index;
	// The cursor can also be in a list inside of the item, which has its own controls.
	const isInside = focused?.startsWith( `${ path }.` ) && focused.slice( path.length + 1 ).split( '.' ).length > 2;
	const current = Math.max( 0, Math.min( index, items.length - 1 ) );
	const canEdit = useBlockEditingMode() === 'default' && parent?.isCurrent !== false;

	const [ needsFocus, setNeedsFocus ] = useState( false );
	useEffect( () => {
		if ( needsFocus ) {
			setNeedsFocus( false );
			block.root.current?.querySelector( `[data-wp-block-attribute-key^="${ path }.${ current }."]` )?.focus();
		}
	}, [ needsFocus, block.root, path, current ] );

	/** Changes the list, and moves the cursor to the same text of another item. */
	const change = ( next, target, text = focused?.match( /[^.]+$/ )?.[ 0 ], offset = 0 ) => {
		setItems( next );
		setPicked( { index: target, focused } );
		if ( text && focused?.startsWith( `${ path }.` ) ) {
			selectionChange( clientId, `${ path }.${ target }.${ text }`, offset, offset );
		} else {
			setNeedsFocus( true );
		}
	};
	const insert = ( at, item = {} ) => change( items.toSpliced( at, 0, item ), at );
	const remove = ( at, text, offset ) => change( items.toSpliced( at, 1 ), Math.max( 0, at - 1 ), text, offset );
	const move = ( from, to ) => change( items.toSpliced( from, 1 ).toSpliced( to, 0, items[ from ] ), to );

	const name = label ?? __( 'Item' );
	const addLabel = sprintf( /* translators: %s: What to add, such as "Item". */ __( 'Add %s' ), name );
	const list = items.map( ( item, position ) => {
		const setAttributes = ( next ) => setItems( latest.current.with( position, { ...latest.current[ position ], ...next } ) );
		const context = {
			path: `${ path }.${ position }.`,
			isCurrent: position === current && parent?.isCurrent !== false,
			hasControls: position === current && parent?.isCurrent !== false && ! isInside,
			select: () => {
				parent?.select();
				setPicked( { index: position, focused } );
			},
			fill: ( key, values ) => values.length && setItems( addValues( latest.current, position, key, values ) ),
			addNext: () => insert( position + 1 ),
			// Like a list, an empty item goes away when people delete further.
			removeEmpty: ( text ) => items.length > 1 && isEmpty( item ) && ( remove( position, text, String( items[ position - 1 ]?.[ text ] ?? '' ).replace( /<[^>]*>/g, '' ).length ), true ),
		};
		return (
			<Item key={ position } value={ context }>
				<Block value={ { ...block, attributes: item, setAttributes } }>{ children( item, position ) }</Block>
			</Item>
		);
	} );
	const isRow = orientation === 'horizontal';
	return (
		<>
			{ canEdit && (
				<BlockControls group="block">
					<ToolbarGroup>
						{ /* It has a name, because the block has arrows that look the same. */ }
						{ items.length > 0 && (
							<ToolbarDropdownMenu
								icon={ null }
								text={ name }
								label={ sprintf( /* translators: %s: What the options are for, such as "Item". */ __( '%s options' ), name ) }
								controls={ [
									[
										{ title: isRow ? __( 'Move left' ) : __( 'Move up' ), onClick: () => move( current, current - 1 ), isDisabled: current === 0 },
										{ title: isRow ? __( 'Move right' ) : __( 'Move down' ), onClick: () => move( current, current + 1 ), isDisabled: current === items.length - 1 },
									],
									[
										{ title: __( 'Add before' ), onClick: () => insert( current ) },
										{ title: __( 'Add after' ), onClick: () => insert( current + 1 ) },
										{ title: __( 'Duplicate' ), onClick: () => insert( current + 1, items[ current ] ) },
									],
									[ { title: __( 'Delete' ), onClick: () => remove( current ), isDisabled: ! optional && items.length === 1 && isEmpty( items[ 0 ] ) } ],
								] }
							/>
						) }
						<ToolbarButton icon={ items.length ? plus : null } text={ items.length ? undefined : addLabel } label={ addLabel } onClick={ () => insert( current + 1 ) } />
					</ToolbarGroup>
				</BlockControls>
			) }
			{ canEdit && items.length > 0 && (
				<ItemSettings title={ name } properties={ getBlockType( blockName ).attributes[ attribute ]?.items?.properties } item={ items[ current ] } onChange={ ( next ) => setItems( latest.current.with( current, { ...latest.current[ current ], ...next } ) ) } />
			) }
			{ Tag && list.length ? <Tag { ...props }>{ list }</Tag> : list }
		</>
	);
}
