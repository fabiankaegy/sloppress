import clsx from 'clsx';
import { Button as WCButton, Composite } from '@wordpress/components';
import {
	useInstanceId,
	usePrevious,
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
import { __ } from '@wordpress/i18n';
import { check, fullscreen, Icon, symbol } from '@wordpress/icons';
import { Text, VisuallyHidden } from '@wordpress/ui';
import InserterDraggableBlocks from '../inserter-draggable-blocks';
import { FavoriteButton } from './favorites';
import { getPatternBlocks, getPreviewBlocks, isComponent } from './groups';
import { getColumnCount, getMasonryLayout } from './masonry';
import { PatternOptions } from './options';
import { PatternThumbnail } from './thumbnail';
import type { ParsedBlockPattern } from '../../store/types';
import type { OptionValues, PatternGridProps } from './types';

// The same as `--wpds-dimension-gap-lg`.
const GAP = 16;

// Tells the drag source that it is a pattern. With the type of a user pattern it
// would replace the blocks with an instance that has no options.
const DRAGGED_PATTERN = {};

interface Position {
	insetInlineStart: string;
	top: number;
	width: string;
}

interface ItemProps extends Position {
	id: string;
	pattern: ParsedBlockPattern;
	options?: OptionValues;
	/** Room for the caption, which is not inside of the option. */
	captionHeight: number;
	/** Not set when patterns are inserted right away. */
	isSelected?: boolean;
	isDraggable?: boolean;
	onSelect: ( pattern: ParsedBlockPattern ) => void;
	onHover: ( name: string | null ) => void;
	onResize: ( key: string, height: number ) => void;
}

const useHeight = ( key: string, onResize: ItemProps[ 'onResize' ] ) =>
	useResizeObserver( ( [ { borderBoxSize } ] ) =>
		// The size on the screen is wrong while the modal scales in.
		onResize( key, borderBoxSize[ 0 ].blockSize )
	);

const getCaptionKey = ( name: string ) => `caption:${ name }`;

/**
 * One option of the list. It covers the caption too, so that a click or a drag
 * works anywhere on the card.
 */
const Item = memo( function PatternItem( {
	id,
	pattern,
	options,
	insetInlineStart,
	top,
	width,
	captionHeight,
	isSelected,
	isDraggable,
	onSelect,
	onHover,
	onResize,
}: ItemProps ) {
	const { name, title, description, viewportWidth } = pattern;
	const ref = useHeight( name, onResize );
	const previewBlocks = useMemo(
		() => getPreviewBlocks( pattern, options ),
		[ pattern, options ]
	);
	const draggedBlocks = useMemo(
		() => ( isDraggable ? getPatternBlocks( pattern, options ) : [] ),
		[ isDraggable, pattern, options ]
	);
	const descriptionId = `${ id }-description`;
	const details = [
		isComponent( pattern ) && __( 'Synced pattern.' ),
		description,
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
					style={ { insetInlineStart, top, width } }
					draggable={ draggable }
					onMouseEnter={ () => onHover( name ) }
					onMouseLeave={ () => onHover( null ) }
					onDragStart={ onDragStart }
					onDragEnd={ onDragEnd }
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
								style={ { paddingBottom: captionHeight } }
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
								name={ name }
								blocks={ previewBlocks }
								viewportWidth={
									viewportWidth as number | undefined
								}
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
	insetInlineStart,
	top,
	width,
	isSelected,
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
			style={ { insetInlineStart, top, width } }
			onFocus={ () => onActivate( name ) }
			// Only the buttons react to the mouse.
			onMouseEnter={ () => onHover( name ) }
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
					{ isSelected && <Icon icon={ check } size={ 20 } /> }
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
			<PatternOptions
				pattern={ pattern }
				values={ options }
				onChange={ onChangeOptions }
				isCompact
				tabIndex={ tabIndex }
			/>
			{ onPreview && (
				<WCButton
					icon={ fullscreen }
					label={ __( 'Preview' ) }
					size="small"
					tabIndex={ tabIndex }
					onClick={ () => onPreview( pattern ) }
				/>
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

	const columns = getColumnCount( width, minColumnWidth, GAP );
	const columnWidth = `(100% - ${ ( columns - 1 ) * GAP }px) / ${ columns }`;
	const layout = useMemo(
		() =>
			getMasonryLayout(
				patterns.map(
					( { name } ) =>
						( heights[ name ] ?? 0 ) +
						( heights[ getCaptionKey( name ) ] ?? 0 )
				),
				columns,
				GAP
			),
		[ patterns, heights, columns ]
	);
	// Strings and numbers, so that a card only renders again when it moves.
	const getPosition = ( index: number, offset = 0 ): Position => {
		const { column, top } = layout.items[ index ];
		return {
			insetInlineStart: `calc((${ columnWidth } + ${ GAP }px) * ${ column })`,
			top: top + offset,
			width: `calc(${ columnWidth })`,
		};
	};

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

	return (
		<div className="block-editor-pattern-grid" ref={ ref }>
			<Composite
				ref={ listRef }
				role="listbox"
				aria-label={ label }
				aria-multiselectable={ selected ? true : undefined }
				className="block-editor-pattern-grid__list"
				style={ { height: layout.height } }
				activeId={ `${ prefix }${ currentName }` }
				setActiveId={ ( id ) =>
					setActiveName( id ? id.slice( prefix.length ) : null )
				}
			>
				{ patterns.map( ( pattern, index ) => (
					<Item
						key={ pattern.name }
						id={ `${ prefix }${ pattern.name }` }
						pattern={ pattern }
						options={ options[ pattern.name ] }
						{ ...getPosition( index ) }
						captionHeight={
							heights[ getCaptionKey( pattern.name ) ] ?? 0
						}
						isSelected={ selected?.includes( pattern.name ) }
						isDraggable={ isDraggable }
						onSelect={ onSelect }
						onHover={ setHoveredName }
						onResize={ onResize }
					/>
				) ) }
			</Composite>
			{ patterns.map( ( pattern, index ) => (
				<Caption
					key={ pattern.name }
					pattern={ pattern }
					options={ options[ pattern.name ] }
					{ ...getPosition( index, heights[ pattern.name ] ?? 0 ) }
					isSelected={ selected?.includes( pattern.name ) }
					isActive={ pattern.name === currentName }
					isHovered={ pattern.name === hoveredName }
					isFavorite={ favorites.includes( pattern.name ) }
					onActivate={ setActiveName }
					onHover={ setHoveredName }
					onToggleFavorite={ onToggleFavorite }
					onChangeOptions={ onChangeOptions }
					onPreview={ onPreview }
					onResize={ onResize }
				/>
			) ) }
		</div>
	);
}
