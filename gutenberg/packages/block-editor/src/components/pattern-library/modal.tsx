import type { ReactNode } from 'react';
import {
	Button as WCButton,
	Modal,
	RangeControl,
	SearchControl,
} from '@wordpress/components';
import { useViewportMatch } from '@wordpress/compose';
import {
	Fragment,
	useEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { __, _n, isRTL, sprintf } from '@wordpress/i18n';
import {
	arrowLeft,
	arrowRight,
	backup,
	close,
	grid,
	home,
	Icon,
	page,
	symbol,
} from '@wordpress/icons';
import { inertValue } from '@wordpress/react-inert-value';
import { Stack, Tabs, Text } from '@wordpress/ui';
import useInsertionPoint from '../inserter/hooks/use-insertion-point';
import { PatternsFilter } from '../inserter/block-patterns-tab/patterns-filter';
import {
	allPatternsCategory,
	INSERTER_PATTERN_TYPES,
	isPatternFiltered,
	sitePatternsCategory,
} from '../inserter/block-patterns-tab/utils';
import { NoFavorites } from './favorites';
import { PatternGrid } from './grid';
import {
	COMPONENTS_GROUP,
	FAVORITES_GROUP,
	PAGES_GROUP,
	RECENT_GROUP,
	sortGroups,
} from './groups';
import { heart } from './icons';
import { NoResults } from './no-results';
import { PatternGridPlaceholder } from './placeholder';
import { PatternPreview } from './preview';
import { useAnnounceResults } from './tab';
import { usePatternLibrary } from './use-pattern-library';
import { useReplacement } from './use-replacement';
import type { ParsedBlockPattern } from '../../store/types';
import type { InsertPattern } from '../inserter/types';
import type { PatternKind } from './types';

const PREVIEW_SIZES = { min: 200, max: 560, initial: 320 };

interface NavItem {
	name: string;
	label: string;
	kind?: PatternKind;
	patterns: ParsedBlockPattern[];
}

const ICONS: Record< string, typeof grid > = {
	[ allPatternsCategory.name ]: grid,
	[ sitePatternsCategory.name ]: home,
	[ FAVORITES_GROUP ]: heart,
	[ RECENT_GROUP ]: backup,
	[ COMPONENTS_GROUP ]: symbol,
	[ PAGES_GROUP ]: page,
};

const getHeading = ( kind?: PatternKind ) => {
	switch ( kind ) {
		case 'section':
			return __( 'Sections' );
		case 'part':
			return __( 'Site parts' );
		default:
			return undefined;
	}
};

function Header( {
	title,
	onClose,
	children,
}: {
	title: ReactNode;
	onClose: () => void;
	children?: ReactNode;
} ) {
	return (
		<Stack
			className="block-editor-pattern-library-modal__header"
			align="center"
			gap="lg"
		>
			{ title }
			{ children }
			<WCButton
				className="block-editor-pattern-library-modal__close"
				icon={ close }
				label={ __( 'Close' ) }
				size="compact"
				onClick={ onClose }
			/>
		</Stack>
	);
}

/**
 * All patterns, with room to compare them. Several can be inserted at once,
 * unless one is chosen to start or to replace something.
 *
 * @param props
 * @param props.rootClientId     Where patterns are inserted.
 * @param props.replacedClientId A block to replace, instead of inserting. Its
 *                               content is kept.
 * @param props.starters         Names of the patterns that can start an empty
 *                               post, when it is opened for that.
 * @param props.footer           What to show below the patterns.
 * @param props.onClose          Closes the modal.
 */
export default function PatternLibraryModal( {
	rootClientId,
	replacedClientId,
	starters,
	footer,
	onClose,
}: {
	rootClientId?: string | null;
	replacedClientId?: string;
	starters?: string[];
	footer?: ReactNode;
	onClose: () => void;
} ) {
	const [ destinationRootClientId, onInsertBlocks ] = useInsertionPoint( {
		rootClientId,
		shouldFocusBlock: true,
	} );
	const onInsert: InsertPattern = ( blocks, patternName, ...args ) =>
		onInsertBlocks( blocks, { patternName }, ...args );
	const {
		isLoading,
		patterns: allPatterns,
		categories,
		groups: allGroups,
		favorites,
		recent,
		addRecent,
		search,
		insert,
		gridProps,
	} = usePatternLibrary( onInsert, destinationRootClientId );

	const { options, onChangeOptions, onToggleFavorite } = gridProps;
	const canStoreFavorites = !! onToggleFavorite;

	const groups = useMemo(
		() =>
			starters
				? allGroups.map( ( group ) =>
						group.name === PAGES_GROUP
							? {
									...group,
									// The others are for other post types.
									patterns: group.patterns.filter(
										( { name } ) =>
											starters.includes( name )
									),
								}
							: group
					)
				: allGroups,
		[ allGroups, starters ]
	);

	const replacement = useReplacement( replacedClientId );
	const [ chosen, setCurrent ] = useState< string >();
	// Other designs for the same thing are most likely in its category.
	const current =
		chosen ??
		replacement?.category ??
		( starters ? PAGES_GROUP : allPatternsCategory.name );
	const [ searchValue, setSearchValue ] = useState( '' );
	const [ size, setSize ] = useState( PREVIEW_SIZES.initial );
	const [ selected, setSelected ] = useState< string[] >( [] );
	const [ source, setSource ] = useState( 'all' );
	const [ syncStatus, setSyncStatus ] = useState( 'all' );
	const [ author, setAuthor ] = useState( 'all' );
	const [ previewed, setPreviewed ] = useState< ParsedBlockPattern | null >(
		null
	);
	// Otherwise the groups are one line above the list.
	const isWide = useViewportMatch( 'medium' );
	const scrollRef = useRef< HTMLDivElement >( null );

	const items: NavItem[] = useMemo( () => {
		const sitePatterns = allPatterns.filter(
			( { type } ) => type === INSERTER_PATTERN_TYPES.user
		);
		const recentPatterns = recent
			.map( ( name ) => allPatterns.find( ( p ) => p.name === name ) )
			.filter( ( pattern ) => !! pattern );
		return [
			{
				...allPatternsCategory,
				patterns: Array.from(
					new Set(
						sortGroups( groups ).flatMap(
							( group ) => group.patterns
						)
					)
				),
			},
			...( sitePatterns.length
				? [ { ...sitePatternsCategory, patterns: sitePatterns } ]
				: [] ),
			...( canStoreFavorites
				? [
						{
							name: FAVORITES_GROUP,
							label: __( 'Favorites' ),
							kind: 'favorite' as const,
							patterns: allPatterns.filter( ( { name } ) =>
								favorites.includes( name )
							),
						},
					]
				: [] ),
			...( recentPatterns.length
				? [
						{
							name: RECENT_GROUP,
							label: __( 'Recently used' ),
							kind: 'recent' as const,
							patterns: recentPatterns,
						},
					]
				: [] ),
			...groups,
		];
	}, [ allPatterns, groups, favorites, recent, canStoreFavorites ] );
	const item = items.find( ( { name } ) => name === current ) ?? items[ 0 ];

	// The author only matters while user patterns are listed, so the filter does
	// not linger unseen where it is not shown.
	const currentAuthor =
		item.name === sitePatternsCategory.name ||
		source === INSERTER_PATTERN_TYPES.user
			? author
			: 'all';
	const patterns = useMemo( () => {
		const filtered = item.patterns.filter(
			( pattern ) =>
				pattern.name !== replacement?.patternName &&
				! isPatternFiltered(
					pattern,
					source,
					// All components are synced.
					item.name === COMPONENTS_GROUP ? 'all' : syncStatus,
					currentAuthor
				)
		);
		const found = searchValue ? search( filtered, searchValue ) : filtered;
		if ( ! replacement ) {
			return found;
		}
		// Designs that keep everything come first.
		return [
			...found.filter( ( pattern ) => ! replacement.getNote( pattern ) ),
			...found.filter( replacement.getNote ),
		];
	}, [
		item,
		replacement,
		search,
		source,
		syncStatus,
		currentAuthor,
		searchValue,
	] );
	useAnnounceResults( searchValue, patterns.length );
	const isFiltered = [ source, syncStatus, currentAuthor ].some(
		( filter ) => filter !== 'all'
	);
	const clearFilters = () => {
		setSource( 'all' );
		setSyncStatus( 'all' );
		setAuthor( 'all' );
	};

	const show = ( name: string ) => {
		setCurrent( name );
		scrollRef.current?.scrollTo( 0, 0 );
	};
	const toggle = ( { name }: ParsedBlockPattern ) =>
		setSelected( ( names ) =>
			names.includes( name )
				? names.filter( ( other ) => other !== name )
				: [ ...names, name ]
		);
	const insertAndClose = ( inserted: ParsedBlockPattern[] ) => {
		insert( inserted );
		onClose();
	};
	const replaceAndClose = ( pattern: ParsedBlockPattern ) => {
		replacement!.replace( pattern, options[ pattern.name ] );
		addRecent( [ pattern.name ] );
		onClose();
	};
	let modalTitle: string = __( 'Patterns' );
	if ( replacement ) {
		modalTitle = __( 'Change design' );
	} else if ( starters ) {
		modalTitle = __( 'Choose a pattern' );
	}
	const getSelectProps = () => {
		if ( replacement ) {
			return {
				onSelect: replaceAndClose,
				getBlocks: replacement.getBlocks,
				getNote: replacement.getNote,
			};
		}
		if ( starters ) {
			return {
				onSelect: ( pattern: ParsedBlockPattern ) =>
					insertAndClose( [ pattern ] ),
			};
		}
		return { selected, onSelect: toggle };
	};
	const selectedPatterns = selected
		.map( ( name ) => allPatterns.find( ( p ) => p.name === name ) )
		.filter( ( pattern ) => !! pattern );

	// The preview covers the list, which stays as it was. Focus goes along.
	const backRef = useRef< HTMLButtonElement >( null );
	const openerRef = useRef< Element | null >( null );
	const openPreview = ( pattern: ParsedBlockPattern ) => {
		openerRef.current = scrollRef.current!.ownerDocument.activeElement;
		setPreviewed( pattern );
	};
	useEffect( () => {
		if ( previewed ) {
			backRef.current?.focus();
		} else {
			( openerRef.current as HTMLElement | null )?.focus();
		}
	}, [ previewed ] );

	return (
		<Modal
			className="block-editor-pattern-library-modal"
			contentLabel={ modalTitle }
			__experimentalHideHeader
			isFullScreen
			onRequestClose={ onClose }
		>
			<div
				className="block-editor-pattern-library-modal__page"
				inert={ inertValue( !! previewed ) }
			>
				<Header
					title={
						<Text variant="heading-lg" render={ <h1 /> }>
							{ modalTitle }
						</Text>
					}
					onClose={ onClose }
				>
					<SearchControl
						className="block-editor-pattern-library-modal__search"
						label={ __( 'Search patterns' ) }
						placeholder={ __( 'Search patterns' ) }
						value={ searchValue }
						onChange={ ( value ) => {
							setSearchValue( value );
							// A search looks everywhere.
							show( allPatternsCategory.name );
						} }
					/>
					<PatternsFilter
						category={ item }
						scrollContainerRef={ scrollRef }
						patternSourceFilter={ source }
						patternSyncFilter={ syncStatus }
						patternAuthorFilter={ currentAuthor }
						setPatternSourceFilter={ setSource }
						setPatternSyncFilter={ setSyncStatus }
						setPatternAuthorFilter={ setAuthor }
					/>
					<RangeControl
						className="block-editor-pattern-library-modal__size"
						label={ __( 'Preview size' ) }
						hideLabelFromVision
						withInputField={ false }
						showTooltip={ false }
						min={ PREVIEW_SIZES.min }
						max={ PREVIEW_SIZES.max }
						step={ 40 }
						value={ size }
						onChange={ ( value ) =>
							setSize( value ?? PREVIEW_SIZES.initial )
						}
					/>
				</Header>
				<Tabs.Root
					className="block-editor-pattern-library-modal__body"
					orientation={ isWide ? 'vertical' : 'horizontal' }
					value={ item.name }
					onValueChange={ ( name ) => {
						setSearchValue( '' );
						show( name );
					} }
				>
					<div className="block-editor-pattern-library-modal__nav">
						<Tabs.List>
							{ items.map(
								( { name, label, kind, ...rest }, index ) => {
									const heading = getHeading( kind );
									return (
										<Fragment key={ name }>
											{ isWide &&
												heading &&
												kind !==
													items[ index - 1 ]
														?.kind && (
													<Text
														variant="heading-sm"
														render={
															<span role="presentation" />
														}
														className="block-editor-pattern-library-modal__nav-heading"
													>
														{ heading }
													</Text>
												) }
											<Tabs.Tab
												value={ name }
												aria-label={ label }
											>
												{ ICONS[ name ] && (
													<Icon
														className="block-editor-pattern-library-modal__nav-icon"
														icon={ ICONS[ name ] }
														size={ 20 }
													/>
												) }
												{ label }
												{ ! isLoading && (
													<span className="block-editor-pattern-library__count">
														{ rest.patterns.length }
													</span>
												) }
											</Tabs.Tab>
										</Fragment>
									);
								}
							) }
						</Tabs.List>
					</div>
					<div
						ref={ scrollRef }
						className="block-editor-pattern-library-modal__content"
					>
						{ isLoading && (
							<PatternGridPlaceholder minColumnWidth={ size } />
						) }
						{ items.map( ( { name, label } ) => (
							<Tabs.Panel
								key={ name }
								value={ name }
								tabIndex={ -1 }
							>
								{ name === FAVORITES_GROUP &&
									! item.patterns.length && <NoFavorites /> }
								{ patterns.length ? (
									<PatternGrid
										label={
											name === allPatternsCategory.name
												? __( 'Patterns' )
												: label
										}
										{ ...gridProps }
										patterns={ patterns }
										minColumnWidth={ size }
										{ ...getSelectProps() }
										onPreview={ openPreview }
									/>
								) : (
									item.patterns.length > 0 && (
										<NoResults
											onClearFilters={
												isFiltered
													? clearFilters
													: undefined
											}
										/>
									)
								) }
							</Tabs.Panel>
						) ) }
					</div>
				</Tabs.Root>
				{ selectedPatterns.length > 0 && (
					<Stack
						className="block-editor-pattern-library-modal__footer"
						align="center"
						gap="md"
					>
						<Text variant="heading-md">
							{ sprintf(
								/* translators: %d: number of patterns. */
								_n(
									'%d selected',
									'%d selected',
									selectedPatterns.length
								),
								selectedPatterns.length
							) }
						</Text>
						<Text className="block-editor-pattern-library-modal__selection">
							{ selectedPatterns
								.map( ( { title } ) => title )
								.join( ', ' ) }
						</Text>
						<WCButton
							variant="tertiary"
							__next40pxDefaultSize
							onClick={ () => setSelected( [] ) }
						>
							{ __( 'Clear' ) }
						</WCButton>
						<WCButton
							variant="primary"
							__next40pxDefaultSize
							onClick={ () => insertAndClose( selectedPatterns ) }
						>
							{ sprintf(
								/* translators: %d: number of patterns. */
								_n(
									'Insert %d pattern',
									'Insert %d patterns',
									selectedPatterns.length
								),
								selectedPatterns.length
							) }
						</WCButton>
					</Stack>
				) }
				{ footer && (
					<div className="block-editor-pattern-library-modal__footer">
						{ footer }
					</div>
				) }
			</div>
			{ previewed && (
				// Escape goes back to the list first.
				// eslint-disable-next-line jsx-a11y/no-static-element-interactions
				<div
					className="block-editor-pattern-library-modal__page"
					onKeyDown={ ( event ) => {
						if ( event.key === 'Escape' ) {
							event.stopPropagation();
							setPreviewed( null );
						}
					} }
				>
					<Header
						title={
							<WCButton
								ref={ backRef }
								size="compact"
								icon={ isRTL() ? arrowRight : arrowLeft }
								onClick={ () => setPreviewed( null ) }
							>
								{ __( 'All patterns' ) }
							</WCButton>
						}
						onClose={ onClose }
					/>
					<PatternPreview
						pattern={ previewed }
						categories={ categories }
						options={ options[ previewed.name ] }
						onChangeOptions={ onChangeOptions }
						isFavorite={ favorites.includes( previewed.name ) }
						onToggleFavorite={ onToggleFavorite }
						getBlocks={ replacement?.getBlocks }
					>
						{ replacement && (
							<>
								<WCButton
									variant="primary"
									__next40pxDefaultSize
									onClick={ () =>
										replaceAndClose( previewed )
									}
								>
									{ __( 'Use this design' ) }
								</WCButton>
								<Text className="block-editor-pattern-library__hint">
									{ replacement.getNote( previewed ) }
								</Text>
							</>
						) }
						{ ! replacement && selectedPatterns.length > 0 && (
							// Inserting only this one would drop the others.
							<WCButton
								variant="primary"
								__next40pxDefaultSize
								onClick={ () => {
									toggle( previewed );
									setPreviewed( null );
								} }
							>
								{ selected.includes( previewed.name )
									? __( 'Remove from selection' )
									: __( 'Add to selection' ) }
							</WCButton>
						) }
						{ ! replacement && ! selectedPatterns.length && (
							<WCButton
								variant="primary"
								__next40pxDefaultSize
								onClick={ () =>
									insertAndClose( [ previewed ] )
								}
							>
								{ __( 'Insert' ) }
							</WCButton>
						) }
					</PatternPreview>
				</div>
			) }
		</Modal>
	);
}
