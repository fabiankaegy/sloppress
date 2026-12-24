import clsx from 'clsx';
import type { KeyboardEvent } from 'react';
import { Button as WCButton, Composite } from '@wordpress/components';
import {
	useInstanceId,
	useMergeRefs,
	usePrevious,
	useRefEffect,
	useResizeObserver,
} from '@wordpress/compose';
import {
	memo,
	useCallback,
	useEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { check, fullscreen, Icon, symbol } from '@wordpress/icons';
import { Text, VisuallyHidden } from '@wordpress/ui';
import InserterDraggableBlocks from '../inserter-draggable-blocks';
import { FavoriteButton } from './favorites';
import { getPatternBlocks, getPreviewBlocks, isComponent } from './groups';
import { GAP, getColumnCount, getColumns, getRowSpan } from './masonry';
import { PatternOptions } from './options';
import { getRatio, PatternThumbnail } from './thumbnail';
import type { ParsedBlockPattern } from '../../store/types';
import type { GetPatternBlocks, OptionValues, PatternGridProps } from './types';

// Tells the drag source that it is a pattern. With the type of a user pattern it
// would replace the blocks with an instance that has no options.
const DRAGGED_PATTERN = {};

// Two columns fit next to each other in the inserter.
export const MIN_COLUMN_WIDTH = 140;

interface Position {
	/** Starts at 1, as in CSS. */
	column: number;
	/** How many of the thin rows the card takes. */
	rows?: number;
}

const getStyle = ( { column, rows }: Position ) => ( {
	gridColumnStart: column,
	gridRowEnd: rows && `span ${ rows }`,
} );

interface ItemProps extends Position {
	id: string;
	pattern: ParsedBlockPattern;
	options?: OptionValues;
	/** Not set when patterns are inserted right away. */
	isSelected?: boolean;
	/** Which of several selected patterns it is, from 1. */
	order?: number;
	isDraggable?: boolean;
	onDragged: PatternGridProps[ 'onDragStart' ];
	onDropped: PatternGridProps[ 'onDropped' ];
	getBlocks: GetPatternBlocks;
	onSelect: ( pattern: ParsedBlockPattern ) => void;
	note?: string;
	onHover: ( pattern: ParsedBlockPattern | null ) => void;
	onResize: ( key: string, height: number ) => void;
}

function useHeight( key: string, onResize: ItemProps[ 'onResize' ] ) {
	return useMergeRefs( [
		// The first time it has to be known before the browser paints, or all
		// cards would jump.
		useRefEffect< HTMLElement >(
			( element ) => onResize( key, element.offsetHeight ),
			[ key, onResize ]
		),
		// The size on the screen is wrong while the modal scales in.
		useResizeObserver( ( [ { target } ] ) =>
			onResize( key, ( target as HTMLElement ).offsetHeight )
		),
	] );
}

const getCaptionKey = ( name: string ) => `caption:${ name }`;

/**
 * One option of the list. It covers the caption too, so that a click or a drag
 * works anywhere on the card.
 */
const Item = memo( function PatternItem( {
	id,
	pattern,
	options,
	column,
	rows,
	isSelected,
	order,
	note,
	isDraggable,
	onDragged,
	onDropped,
	getBlocks,
	onSelect,
	onHover,
	onResize,
}: ItemProps ) {
	const { name, title, description } = pattern;
	const ref = useHeight( name, onResize );
	const previewBlocks = useMemo(
		() => getBlocks( pattern, options ),
		[ getBlocks, pattern, options ]
	);
	const draggedBlocks = useMemo(
		() => ( isDraggable ? getPatternBlocks( pattern, options ) : [] ),
		[ isDraggable, pattern, options ]
	);
	const descriptionId = `${ id }-description`;
	const details = [
		isComponent( pattern ) && __( 'Synced pattern.' ),
		description,
		note && `${ note }.`,
		order &&
			sprintf(
				/* translators: %d: place of a pattern among the selected ones. */
				__( 'Number %d of the selection.' ),
				order
			),
	].filter( Boolean );

	return (
		<InserterDraggableBlocks
			isEnabled={ !! isDraggable }
			blocks={ draggedBlocks }
			pattern={ DRAGGED_PATTERN }
		>
			{ ( { draggable, onDragStart, onDragEnd } ) => (
				<div
					className="block-editor-pattern-grid__item"
					style={ getStyle( { column, rows } ) }
					draggable={ draggable }
					onMouseEnter={ () => onHover( pattern ) }
					onMouseLeave={ () => onHover( null ) }
					onFocus={ () => onHover( pattern ) }
					onBlur={ () => onHover( null ) }
					onDragStart={ ( event ) => {
						onDragStart?.( event );
						onDragged?.();
					} }
					onDragEnd={ ( event ) => {
						onDragEnd?.( event );
						if ( event.dataTransfer.dropEffect !== 'none' ) {
							onDropped?.( pattern );
						}
					} }
				>
					<Composite.Item
						id={ id }
						render={
							<div
								role="option"
								aria-label={ title }
								aria-describedby={
									details.length ? descriptionId : undefined
								}
								aria-selected={ isSelected }
							/>
						}
						className={ clsx( 'block-editor-pattern-grid__option', {
							'is-selected': isSelected,
						} ) }
						onClick={ () => onSelect( pattern ) }
					>
						<div
							ref={ ref }
							className="block-editor-pattern-grid__media"
						>
							<PatternThumbnail
								pattern={ pattern }
								blocks={ previewBlocks }
								options={ options }
								isReplacement={ getBlocks !== getPreviewBlocks }
							/>
						</div>
						{ !! details.length && (
							<VisuallyHidden id={ descriptionId }>
								{ details.join( ' ' ) }
							</VisuallyHidden>
						) }
					</Composite.Item>
				</div>
			) }
		</InserterDraggableBlocks>
	);
} );

/**
 * The footer of a card. Buttons cannot be in a `listbox`, so it lies on top of
 * the option.
 */
const Caption = memo( function PatternCaption( {
	pattern,
	options,
	column,
	rows,
	isSelected,
	order,
	note,
	isActive,
	isHovered,
	isFavorite,
	onActivate,
	onHover,
	onChangeOptions,
	onToggleFavorite,
	onPreview,
	onResize,
}: Pick<
	ItemProps,
	| 'pattern'
	| 'options'
	| keyof Position
	| 'isSelected'
	| 'order'
	| 'note'
	| 'onHover'
	| 'onResize'
> &
	Pick<
		PatternGridProps,
		'onChangeOptions' | 'onToggleFavorite' | 'onPreview'
	> & {
		isActive: boolean;
		isHovered: boolean;
		isFavorite: boolean;
		onActivate: ( name: string ) => void;
	} ) {
	const { name, title } = pattern;
	const ref = useHeight( getCaptionKey( name ), onResize );
	// Only the card that the list is at can be reached with the keyboard.
	// Otherwise there would be hundreds of stops between two parts of the page.
	const tabIndex = isActive ? 0 : -1;

	return (
		<div
			ref={ ref }
			role="group"
			aria-label={ title }
			className={ clsx( 'block-editor-pattern-grid__caption', {
				'is-hovered': isHovered,
			} ) }
			style={ getStyle( { column, rows } ) }
			onFocus={ () => onActivate( name ) }
			// Only the buttons react to the mouse.
			onMouseEnter={ () => onHover( pattern ) }
			onMouseLeave={ () => onHover( null ) }
		>
			{ /* The option has the state, and the title as its name. */ }
			{ isSelected !== undefined && (
				<span
					aria-hidden
					className={ clsx( 'block-editor-pattern-grid__checkbox', {
						'is-checked': isSelected,
					} ) }
				>
					{ isSelected &&
						( order ?? <Icon icon={ check } size={ 20 } /> ) }
				</span>
			) }
			{ isComponent( pattern ) && (
				<Icon
					className="block-editor-pattern-grid__synced-icon"
					icon={ symbol }
					size={ 20 }
				/>
			) }
			<Text
				render={ <span aria-hidden /> }
				className="block-editor-pattern-grid__title"
				variant="body-md"
			>
				{ title }
			</Text>
			{ onToggleFavorite && (
				<FavoriteButton
					isFavorite={ isFavorite }
					onToggle={ () => onToggleFavorite( name ) }
					tabIndex={ tabIndex }
				/>
			) }
			{ onChangeOptions && (
				<PatternOptions
					pattern={ pattern }
					values={ options }
					onChange={ onChangeOptions }
					isCompact
					tabIndex={ tabIndex }
				/>
			) }
			{ onPreview && (
				<WCButton
					icon={ fullscreen }
					label={ __( 'Preview' ) }
					size="small"
					tabIndex={ tabIndex }
					onClick={ () => onPreview( pattern ) }
				/>
			) }
			{ /* The option has it as its description. */ }
			{ note && (
				<Text
					render={ <span aria-hidden /> }
					className="block-editor-pattern-grid__note"
					variant="body-sm"
				>
					{ note }
				</Text>
			) }
		</div>
	);
} );

/**
 * A list of patterns as cards, with previews in their own shape.
 *
 * @param props
 * @param props.patterns         The patterns.
 * @param props.label            Accessible name of the list.
 * @param props.minColumnWidth   The narrowest that a column gets.
 * @param props.options          Chosen options, by the name of the pattern.
 * @param props.onChangeOptions  Called when an option of a pattern changes.
 * @param props.onSelect         Called with the pattern that was clicked.
 * @param props.selected         Names of the selected patterns.
 * @param props.onPreview        Adds a button to look at a pattern closely.
 * @param props.favorites        Names of the favorite patterns.
 * @param props.onToggleFavorite Adds a pattern to them, or removes it.
 * @param props.isDraggable      Whether patterns can be dragged to the canvas.
 * @param props.onHover          Called with the pattern under the mouse.
 * @param props.onDragStart      Called when a pattern starts to be dragged.
 * @param props.onDropped        Called after a pattern was dragged to the canvas.
 * @param props.getBlocks        Returns the blocks to show for a pattern.
 * @param props.getNote          Returns something to know before choosing one.
 */
export function PatternGrid( {
	patterns,
	label,
	minColumnWidth,
	options,
	onChangeOptions,
	onSelect,
	selected,
	onPreview,
	favorites,
	onToggleFavorite,
	isDraggable,
	onHover,
	onDragStart,
	onDropped,
	getBlocks = getPreviewBlocks,
	getNote,
}: PatternGridProps ) {
	const prefix = `${ useInstanceId( PatternGrid, 'pattern-grid' ) }-`;
	const [ width, setWidth ] = useState( 0 );
	const [ heights, setHeights ] = useState< Record< string, number > >( {} );
	const [ activeName, setActiveName ] = useState< string | null >( null );
	const [ hoveredName, setHoveredName ] = useState< string | null >( null );

	const ref = useResizeObserver( ( [ { contentRect } ] ) =>
		setWidth( contentRect.width )
	);
	const onResize = useCallback(
		( key: string, height: number ) =>
			setHeights( ( current ) =>
				current[ key ] === height
					? current
					: { ...current, [ key ]: height }
			),
		[]
	);

	const onHoverCard = useCallback(
		( pattern: ParsedBlockPattern | null ) => {
			setHoveredName( pattern?.name ?? null );
			onHover?.( pattern );
		},
		[ onHover ]
	);
	// The order only matters when there are several.
	const getOrder = ( { name }: ParsedBlockPattern ) =>
		selected && selected.length > 1 && selected.includes( name )
			? selected.indexOf( name ) + 1
			: undefined;

	const columns = getColumnCount( width, minColumnWidth );
	const columnWidth = ( width + GAP ) / columns - GAP;
	// Decided with the heights that are known at the start. A card that jumps to
	// another column while previews load would be worse than uneven columns.
	const [ ratios, columnOf ] = useMemo( () => {
		const known = patterns.map( getRatio );
		return [ known, getColumns( known, columns ) ];
	}, [ patterns, columns ] );
	// Only numbers, so that a card renders again when its own size changes, and
	// not when others above it do.
	const getPosition = ( { name }: ParsedBlockPattern, index: number ) => ( {
		column: columnOf[ index ] + 1,
		rows: getRowSpan(
			heights[ name ] ?? columnWidth * ratios[ index ],
			heights[ getCaptionKey( name ) ] ?? 0
		),
	} );

	// The first card is the way into the list, until another one was active.
	const currentName = patterns.some( ( { name } ) => name === activeName )
		? activeName
		: patterns[ 0 ]?.name;

	// A card can leave the list by one of its own buttons. The focus then goes
	// to the card that takes its place.
	const listRef = useRef< HTMLDivElement >( null );
	const previousPatterns = usePrevious( patterns ) ?? patterns;
	useEffect( () => {
		const index = previousPatterns.findIndex(
			( { name } ) => name === activeName
		);
		const { ownerDocument } = listRef.current!;
		if (
			index !== -1 &&
			ownerDocument.activeElement === ownerDocument.body &&
			! patterns.some( ( { name } ) => name === activeName )
		) {
			const next = patterns[ Math.min( index, patterns.length - 1 ) ];
			ownerDocument
				.getElementById( `${ prefix }${ next.name }` )
				?.focus();
		}
	}, [ patterns, previousPatterns, activeName, prefix ] );

	// Up and down stay in the column. The next card in the list is most often in
	// another one.
	const onKeyDown = ( event: KeyboardEvent ) => {
		if ( event.key !== 'ArrowUp' && event.key !== 'ArrowDown' ) {
			return;
		}
		event.preventDefault();
		const step = event.key === 'ArrowDown' ? 1 : -1;
		const start = patterns.findIndex(
			( { name } ) => name === currentName
		);
		let index = start + step;
		while ( patterns[ index ] && columnOf[ index ] !== columnOf[ start ] ) {
			index += step;
		}
		if ( patterns[ index ] ) {
			listRef
				.current!.ownerDocument.getElementById(
					`${ prefix }${ patterns[ index ].name }`
				)
				?.focus();
		}
	};

	// Until the width is known, cards would be in the wrong place.
	const cards = width ? patterns : [];
	const gridStyle = {
		gridTemplateColumns: `repeat(${ columns }, minmax(0, 1fr))`,
	};

	return (
		<div className="block-editor-pattern-grid" ref={ ref }>
			<Composite
				ref={ listRef }
				role="listbox"
				aria-label={ label }
				aria-multiselectable={ selected ? true : undefined }
				className="block-editor-pattern-grid__list"
				style={ gridStyle }
				onKeyDownCapture={ onKeyDown }
				activeId={ `${ prefix }${ currentName }` }
				setActiveId={ ( id ) =>
					setActiveName( id ? id.slice( prefix.length ) : null )
				}
			>
				{ cards.map( ( pattern, index ) => (
					<Item
						key={ pattern.name }
						id={ `${ prefix }${ pattern.name }` }
						pattern={ pattern }
						options={ options[ pattern.name ] }
						{ ...getPosition( pattern, index ) }
						isSelected={ selected?.includes( pattern.name ) }
						order={ getOrder( pattern ) }
						note={ getNote?.( pattern ) }
						isDraggable={ isDraggable }
						onDragged={ onDragStart }
						onDropped={ onDropped }
						getBlocks={ getBlocks }
						onSelect={ onSelect }
						onHover={ onHoverCard }
						onResize={ onResize }
					/>
				) ) }
			</Composite>
			<div
				className="block-editor-pattern-grid__captions"
				style={ gridStyle }
			>
				{ cards.map( ( pattern, index ) => (
					<Caption
						key={ pattern.name }
						pattern={ pattern }
						options={ options[ pattern.name ] }
						{ ...getPosition( pattern, index ) }
						isSelected={ selected?.includes( pattern.name ) }
						order={ getOrder( pattern ) }
						note={ getNote?.( pattern ) }
						isActive={ pattern.name === currentName }
						isHovered={ pattern.name === hoveredName }
						isFavorite={ favorites.includes( pattern.name ) }
						onActivate={ setActiveName }
						onHover={ onHoverCard }
						onToggleFavorite={ onToggleFavorite }
						onChangeOptions={ onChangeOptions }
						onPreview={ onPreview }
						onResize={ onResize }
					/>
				) ) }
			</div>
		</div>
	);
}
