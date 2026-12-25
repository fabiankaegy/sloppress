import {
	Button as WCButton,
	DropdownMenu,
	MenuGroup,
	MenuItem as WCMenuItem,
	__experimentalTreeGrid as TreeGrid,
	__experimentalTreeGridCell as TreeGridCell,
	__experimentalTreeGridRow as TreeGridRow,
} from '@wordpress/components';
import { memo, useEffect, useLayoutEffect, useRef } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { check, dragHandle, moreVertical, plus } from '@wordpress/icons';
import { Icon } from '@wordpress/ui';
import type { DragEvent, KeyboardEvent, ReactNode } from 'react';
import { getIcon } from './kinds';
import { canGoTo, canNest, getRows, type Position, type Row } from './tree';
import type { MenuItem } from './types';

const getClassName = ( ...names: ( string | false )[] ) =>
	names.filter( Boolean ).join( ' ' );

export interface Action {
	id: string;
	label: string;
	href?: string;
	disabled?: boolean;
	isDestructive?: boolean;
}

/** A place in the menu: next to an item, or in its submenu. */
export interface Place {
	uid: string;
	position: Position;
}

/** What gets the focus: the row of an item, or the button with its actions. */
export interface Focus {
	uid: string;
	part: 'row' | 'actions';
}

interface RowProps {
	row: Row;
	isSelected: boolean;
	/** Whether someone selected it with others. Undefined while nobody selects several. */
	isChecked?: boolean;
	/** Whether someone drags this item, or the one that it is in. */
	isDragging: boolean;
	dropPosition?: Position;
	/** The items that someone drags, if they can go next to this one. */
	droppable: MenuItem[] | null;
	focus?: Focus;
	getActions: ( row: Row ) => Action[][];
	onSelect: ( row: Row ) => void;
	/** Selects the item with others, or all items up to it. */
	onCheck: ( row: Row, isRange: boolean ) => void;
	/** Opens the picker below the item. */
	onAddBelow: ( row: Row ) => void;
	onAction: ( id: string, row: Row ) => void;
	onDrag: ( row: Row | null ) => void;
	onDragOver: ( drop: Place | null ) => void;
	onDrop: () => void;
}

/**
 * Returns where an item goes that is above a row: next to it, or into its submenu in the middle.
 * Nothing when it can not go there, such as a search field into a submenu.
 *
 * @param event The event of the row.
 * @param row   The row.
 * @param items The items that someone drags.
 */
function getPosition(
	event: DragEvent< HTMLElement >,
	row: Row,
	items: MenuItem[]
): Position | null {
	const { top, height } = event.currentTarget.getBoundingClientRect();
	const y = ( event.clientY - top ) / height;
	if (
		y > 0.3 &&
		y < 0.7 &&
		items.every( ( item ) => canNest( item, row ) )
	) {
		return 'inside';
	}
	if ( ! items.every( ( item ) => canGoTo( item, row.level ) ) ) {
		return null;
	}
	return y < 0.5 ? 'before' : 'after';
}

const ItemRow = memo( function UnmemoizedItemRow( {
	row,
	isSelected,
	isChecked,
	isDragging,
	dropPosition,
	droppable,
	focus,
	getActions,
	onSelect,
	onCheck,
	onAddBelow,
	onAction,
	onDrag,
	onDragOver,
	onDrop,
}: RowProps ) {
	const isSelecting = isChecked !== undefined;
	const { item, level, index, siblings } = row;
	const { info } = item;
	const ref = useRef< HTMLTableRowElement >( null );

	useEffect( () => {
		if ( isSelected ) {
			ref.current?.scrollIntoView( { block: 'nearest' } );
		}
	}, [ isSelected ] );
	useEffect( () => {
		if ( focus ) {
			ref.current
				?.querySelector< HTMLElement >(
					focus.part === 'actions' ? '[aria-haspopup]' : 'button'
				)
				?.focus();
		}
	}, [ focus ] );

	const onDragAbove = droppable
		? ( event: DragEvent< HTMLElement > ) => {
				event.preventDefault();
				const position = getPosition( event, row, droppable );
				onDragOver( position && { uid: item.uid, position } );
			}
		: undefined;

	return (
		<TreeGridRow
			ref={ ref }
			level={ level + 1 }
			positionInSet={ index + 1 }
			setSize={ siblings.length }
			className={ getClassName(
				'admin-app__menu-item',
				isSelected && 'is-selected',
				isSelecting && 'is-selecting',
				!! isChecked && 'is-checked',
				isDragging && 'is-dragging',
				!! dropPosition && `is-drop-${ dropPosition }`
			) }
			style={ { '--level': level } as React.CSSProperties }
			draggable
			onDragStart={ ( event ) => {
				event.dataTransfer.effectAllowed = 'move';
				event.dataTransfer.setData( 'text/plain', info.label );
				onDrag( row );
			} }
			onDragEnd={ () => onDrag( null ) }
			onDragEnter={ onDragAbove }
			onDragOver={ onDragAbove }
			onDrop={
				droppable
					? ( event ) => {
							event.preventDefault();
							onDrop();
						}
					: undefined
			}
		>
			<TreeGridCell className="admin-app__menu-item-main">
				{ ( props ) => (
					<button
						{ ...props }
						type="button"
						aria-current={ isSelected || undefined }
						role={ isSelecting ? 'checkbox' : undefined }
						aria-checked={ isChecked }
						onClick={ ( event ) => {
							if (
								isSelecting ||
								event.shiftKey ||
								event.metaKey ||
								event.ctrlKey
							) {
								onCheck( row, event.shiftKey );
							} else {
								onSelect( row );
							}
						} }
						onKeyDown={ ( event: KeyboardEvent ) => {
							// The first time, Enter selects the item.
							if (
								event.key === 'Enter' &&
								isSelected &&
								! isSelecting &&
								! event.shiftKey
							) {
								event.preventDefault();
								onAddBelow( row );
							} else if (
								event.key === 'Delete' ||
								event.key === 'Backspace'
							) {
								event.preventDefault();
								onAction( 'remove', row );
							}
						} }
					>
						<Icon
							className="admin-app__menu-item-handle"
							icon={ dragHandle }
						/>
						{ isSelecting ? (
							<span className="admin-app__picker-checkbox">
								{ isChecked && <Icon icon={ check } /> }
							</span>
						) : (
							<Icon icon={ getIcon( item ) } />
						) }
						<span className="admin-app__menu-item-label">
							{ info.label }
						</span>
						{ info.status && (
							<span className="admin-app__menu-item-status">
								{ info.status }
							</span>
						) }
						<span className="admin-app__menu-item-kind">
							{ info.kindLabel }
						</span>
					</button>
				) }
			</TreeGridCell>
			<TreeGridCell className="admin-app__menu-item-add">
				{ ( props ) => (
					<WCButton
						{ ...props }
						size="small"
						icon={ plus }
						label={ sprintf(
							/* translators: %s: Name of a page or link. */
							__( 'Add below %s' ),
							info.label
						) }
						onClick={ () => onAddBelow( row ) }
					/>
				) }
			</TreeGridCell>
			<TreeGridCell>
				{ ( props ) => (
					<DropdownMenu
						icon={ moreVertical }
						label={ sprintf(
							/* translators: %s: Name of a page or link. */
							__( 'Actions for %s' ),
							info.label
						) }
						toggleProps={ { ...props, size: 'small' } }
						popoverProps={ { placement: 'bottom-end' } }
					>
						{ ( { onClose } ) =>
							getActions( row )
								.filter( ( group ) => group.length )
								.map( ( group, key ) => (
									<MenuGroup key={ key }>
										{ group.map( ( action ) => (
											<WCMenuItem
												key={ action.id }
												href={ action.href }
												disabled={ action.disabled }
												isDestructive={
													action.isDestructive
												}
												onClick={ () => {
													onClose();
													onAction( action.id, row );
												} }
											>
												{ action.label }
											</WCMenuItem>
										) ) }
									</MenuGroup>
								) )
						}
					</DropdownMenu>
				) }
			</TreeGridCell>
		</TreeGridRow>
	);
} );

/**
 * Returns the number of the row that a place is before, and its level.
 *
 * @param rows  The rows of the menu.
 * @param place The place.
 */
function getPlaceInRows( rows: Row[], place: Place ) {
	const { uid, position } = place;
	const index = rows.findIndex( ( { item } ) => item.uid === uid );
	const { level } = rows[ index ];
	if ( position === 'before' ) {
		return { index, level };
	}
	let next = index + 1;
	while ( rows[ next ]?.level > level ) {
		next++;
	}
	return { index: next, level: position === 'inside' ? level + 1 : level };
}

/**
 * The menu as a tree.
 *
 * @param props
 * @param props.label    The name of the menu.
 * @param props.rows     The rows.
 * @param props.selected The ID of the item that is selected.
 * @param props.dragged  The items that someone drags.
 * @param props.checked  What someone selected, to do something with all of it.
 * @param props.drop     Where it would go.
 * @param props.isOver   Whether it would go to the end of the menu.
 * @param props.onOver   Called when it is above the end of the menu.
 * @param props.focus    What gets the focus.
 * @param props.place    Where the picker is open, or null for the end.
 * @param props.picker   The picker, when it is open.
 * @param props.onAdd    Opens it at the end.
 */
export function MenuTree( {
	label,
	rows,
	selected,
	dragged,
	checked,
	drop,
	isOver,
	onOver,
	focus,
	place,
	picker,
	onAdd,
	...props
}: {
	label: string;
	rows: Row[];
	selected: string | null;
	dragged: MenuItem[] | null;
	/** What someone selected, to do something with all of it. */
	checked: ReadonlySet< string >;
	drop: Place | null;
	isOver: boolean;
	onOver: () => void;
	focus: Focus | null;
	place: Place | null;
	picker: ReactNode;
	onAdd: () => void;
} & Pick<
	RowProps,
	| 'getActions'
	| 'onSelect'
	| 'onCheck'
	| 'onAddBelow'
	| 'onAction'
	| 'onDrag'
	| 'onDragOver'
	| 'onDrop'
> ) {
	// An item can not go into itself.
	const draggedIds = new Set(
		dragged ? getRows( dragged ).map( ( { item } ) => item.uid ) : []
	);
	const onDragAbove = dragged
		? ( event: DragEvent< HTMLElement > ) => {
				if ( ! event.isDefaultPrevented() ) {
					event.preventDefault();
					onOver();
				}
			}
		: undefined;

	// What someone adds at the end shows above the picker.
	const ref = useRef< HTMLDivElement >( null );
	const isAddingAtEnd = !! picker && ! place;
	useLayoutEffect( () => {
		if ( isAddingAtEnd ) {
			ref.current?.scrollTo( 0, ref.current.scrollHeight );
		}
	}, [ isAddingAtEnd, rows ] );

	const elements = rows.map( ( row ) => (
		<ItemRow
			key={ row.item.uid }
			row={ row }
			isSelected={ ! checked.size && row.item.uid === selected }
			isChecked={ checked.size ? checked.has( row.item.uid ) : undefined }
			isDragging={ draggedIds.has( row.item.uid ) }
			droppable={ draggedIds.has( row.item.uid ) ? null : dragged }
			dropPosition={
				drop?.uid === row.item.uid ? drop.position : undefined
			}
			focus={ focus?.uid === row.item.uid ? focus : undefined }
			{ ...props }
		/>
	) );
	if ( picker && place ) {
		const { index, level } = getPlaceInRows( rows, place );
		elements.splice(
			index,
			0,
			<tr
				key="picker"
				role="row"
				aria-level={ level + 1 }
				className="admin-app__menu-picker"
				style={ { '--level': level } as React.CSSProperties }
			>
				<td role="gridcell">{ picker }</td>
			</tr>
		);
	}

	return (
		<div
			className="admin-app__menu"
			onDragEnter={ onDragAbove }
			onDragOver={ onDragAbove }
			onDrop={
				dragged
					? ( event ) => {
							if ( ! event.isDefaultPrevented() ) {
								event.preventDefault();
								props.onDrop();
							}
						}
					: undefined
			}
		>
			{ rows.length > 0 && (
				<div ref={ ref } className="admin-app__menu-rows">
					<TreeGrid aria-label={ label }>{ elements }</TreeGrid>
				</div>
			) }
			{ isAddingAtEnd ? (
				picker
			) : (
				<button
					type="button"
					className={ getClassName(
						'admin-app__menu-add',
						!! dragged && 'is-target',
						isOver && 'is-over'
					) }
					onClick={ onAdd }
				>
					<Icon icon={ plus } />
					{ dragged ? __( 'Move to the end' ) : __( 'Add item' ) }
				</button>
			) }
		</div>
	);
}
