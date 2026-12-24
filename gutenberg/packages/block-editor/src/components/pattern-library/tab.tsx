import type { Block } from '@wordpress/blocks';
import { speak } from '@wordpress/a11y';
import { useDebounce } from '@wordpress/compose';
import { useCallback, useEffect, useMemo, useState } from '@wordpress/element';
import { __, _n, _x, sprintf } from '@wordpress/i18n';
import { Tabs, Text } from '@wordpress/ui';
import { NoFavorites } from './favorites';
import { filterPatterns, getShownFilters, NO_FILTERS } from './filter-rules';
import { NoResults } from './no-results';
import { PatternGridPlaceholder } from './placeholder';
import {
	COMPONENTS_GROUP,
	FAVORITES_GROUP,
	getPatternBlocks,
	PAGES_GROUP,
	RECENT_GROUP,
	sortGroups,
} from './groups';
import { MIN_COLUMN_WIDTH, PatternGrid } from './grid';
import { usePatternLibrary } from './use-pattern-library';
import type { InsertPattern, PatternCategory } from '../inserter/types';
import type { ParsedBlockPattern } from '../../store/types';
import type { PatternFiltersState } from './filters';
import type { PatternGroup, PatternKind } from './types';

// Two rows, so that the rest is not far.
const MAX_RECENT = 4;

interface Filter {
	name: string;
	label: string;
	groups: PatternGroup[];
}

const getFilters = (
	groups: PatternGroup[],
	favorites: ParsedBlockPattern[] | undefined,
	recent: ParsedBlockPattern[],
	initialCategory?: PatternCategory | null
) => {
	const hasKind = ( kind: PatternKind ) =>
		groups.some( ( group ) => group.kind === kind );
	const filters: Filter[] = [
		{
			name: 'all',
			label: _x( 'All', 'patterns' ),
			groups: [
				...( recent.length
					? [
							{
								name: RECENT_GROUP,
								label: __( 'Recently used' ),
								kind: 'recent' as const,
								patterns: recent,
							},
						]
					: [] ),
				...sortGroups( groups ),
			],
		},
		favorites && {
			name: FAVORITES_GROUP,
			label: __( 'Favorites' ),
			groups: favorites.length
				? [
						{
							name: FAVORITES_GROUP,
							label: __( 'Favorites' ),
							kind: 'favorite' as const,
							patterns: favorites,
						},
					]
				: [],
		},
		hasKind( 'component' ) && {
			name: COMPONENTS_GROUP,
			label: __( 'Components' ),
			groups: groups.filter( ( { kind } ) => kind === 'component' ),
		},
		hasKind( 'page' ) && {
			name: PAGES_GROUP,
			label: __( 'Pages' ),
			groups: groups.filter( ( { kind } ) => kind === 'page' ),
		},
		hasKind( 'section' ) && {
			name: 'sections',
			label: __( 'Sections' ),
			groups: groups.filter( ( { kind } ) => kind === 'section' ),
		},
	].filter( ( filter ) => !! filter );

	const initialGroup = groups.find(
		( { name } ) => name === initialCategory?.name
	);
	if (
		initialGroup &&
		! filters.some( ( { name } ) => name === initialGroup.name )
	) {
		filters.push( { ...initialGroup, groups: [ initialGroup ] } );
	}
	return filters;
};

/**
 * Announces how many patterns a search found.
 *
 * @param searchValue What was searched for.
 * @param count       Number of results.
 */
export function useAnnounceResults( searchValue: string, count: number ) {
	const debouncedSpeak = useDebounce( speak, 500 );
	useEffect( () => {
		if ( searchValue ) {
			debouncedSpeak(
				sprintf(
					/* translators: %d: number of results. */
					_n( '%d result found.', '%d results found.', count ),
					count
				)
			);
		}
	}, [ searchValue, count, debouncedSpeak ] );
}

/**
 * The patterns in the inserter.
 *
 * @param props
 * @param props.rootClientId     Where patterns are inserted.
 * @param props.onInsert         Inserts blocks.
 * @param props.onPreview        Shows where blocks would go, or hides it again.
 * @param props.searchValue      Lists what matches, in place of the groups.
 * @param props.filtersState     The filters that are set next to the search.
 * @param props.initialCategory  The category to show at first.
 * @param props.onSelectCategory Called when other patterns are shown.
 */
export default function PatternLibraryTab( {
	rootClientId,
	onInsert,
	onPreview,
	searchValue,
	filtersState: [ patternFilters, setPatternFilters ],
	initialCategory,
	onSelectCategory,
}: {
	rootClientId?: string | null;
	onInsert: InsertPattern;
	onPreview: ( blocks: Block[] | null ) => void;
	searchValue: string;
	filtersState: PatternFiltersState;
	initialCategory?: PatternCategory | null;
	onSelectCategory?: () => void;
} ) {
	const {
		isLoading,
		patterns: allPatterns,
		groups: allGroups,
		favorites,
		recent,
		addRecent,
		search,
		insert,
		gridProps: libraryProps,
	} = usePatternLibrary( onInsert, rootClientId );
	const [ filter, setFilter ] = useState( initialCategory?.name ?? 'all' );

	const shownFilters = useMemo(
		() => getShownFilters( patternFilters ),
		[ patternFilters ]
	);
	const patterns = useMemo(
		() => filterPatterns( allPatterns, shownFilters ),
		[ allPatterns, shownFilters ]
	);
	const groups = useMemo(
		() =>
			allGroups
				.map( ( group ) => ( {
					...group,
					patterns: filterPatterns( group.patterns, shownFilters ),
				} ) )
				.filter( ( group ) => group.patterns.length ),
		[ allGroups, shownFilters ]
	);

	const canStoreFavorites = !! libraryProps.onToggleFavorite;
	const filters = useMemo(
		() =>
			getFilters(
				groups,
				canStoreFavorites
					? patterns.filter( ( { name } ) =>
							favorites.includes( name )
						)
					: undefined,
				recent
					.map( ( name ) =>
						patterns.find( ( p ) => p.name === name )
					)
					.filter( ( pattern ) => !! pattern )
					.slice( 0, MAX_RECENT ),
				initialCategory
			),
		[
			groups,
			patterns,
			favorites,
			recent,
			canStoreFavorites,
			initialCategory,
		]
	);
	const found = useMemo(
		() => ( searchValue ? search( allPatterns, searchValue ) : [] ),
		[ allPatterns, search, searchValue ]
	);
	const results = useMemo(
		() => filterPatterns( found, shownFilters ),
		[ found, shownFilters ]
	);
	useAnnounceResults( searchValue, results.length );

	// Only for who stops at a pattern, and not for each one on the way.
	const { options } = libraryProps;
	const schedulePreview = useDebounce( onPreview, 300 );
	const onHover = useCallback(
		( pattern: ParsedBlockPattern | null ) =>
			schedulePreview(
				pattern && getPatternBlocks( pattern, options[ pattern.name ] )
			),
		[ schedulePreview, options ]
	);
	const onSelect = ( pattern: ParsedBlockPattern, category?: string ) => {
		schedulePreview.cancel();
		insert( [ pattern ], category );
	};
	useEffect( () => () => onPreview( null ), [ onPreview ] );

	const clearFilters = () => setPatternFilters( NO_FILTERS );

	if ( isLoading ) {
		return (
			<div className="block-editor-pattern-library-tab is-loading">
				<PatternGridPlaceholder minColumnWidth={ MIN_COLUMN_WIDTH } />
			</div>
		);
	}
	if ( searchValue ? ! results.length : ! patterns.length ) {
		return (
			<NoResults
				hiddenCount={ searchValue ? found.length : allPatterns.length }
				onClearFilters={ clearFilters }
			/>
		);
	}

	const hiddenFavorites = allPatterns.filter( ( { name } ) =>
		favorites.includes( name )
	).length;
	const noFavorites = hiddenFavorites ? (
		<NoResults
			hiddenCount={ hiddenFavorites }
			onClearFilters={ clearFilters }
		/>
	) : (
		<NoFavorites />
	);

	const gridProps = {
		...libraryProps,
		minColumnWidth: MIN_COLUMN_WIDTH,
		isDraggable: true,
		onHover,
		// The drag shows where the pattern goes.
		onDragStart: () => schedulePreview.cancel(),
		onDropped: ( { name }: ParsedBlockPattern ) => addRecent( [ name ] ),
	};

	if ( searchValue ) {
		return (
			<div className="block-editor-pattern-library-tab">
				<PatternGrid
					{ ...gridProps }
					label={ __( 'Patterns' ) }
					patterns={ results }
					onSelect={ ( pattern ) => onSelect( pattern ) }
				/>
			</div>
		);
	}

	return (
		<Tabs.Root
			className="block-editor-pattern-library-tab"
			// A filter is gone when its last pattern is.
			value={
				filters.some( ( { name } ) => name === filter ) ? filter : 'all'
			}
			onValueChange={ ( value ) => {
				setFilter( value );
				onSelectCategory?.();
			} }
		>
			<Tabs.List
				variant="minimal"
				className="block-editor-pattern-library-tab__filters"
			>
				{ filters.map( ( { name, label } ) => (
					<Tabs.Tab key={ name } value={ name }>
						{ label }
					</Tabs.Tab>
				) ) }
			</Tabs.List>
			{ filters.map( ( { name, groups: shownGroups } ) => (
				<Tabs.Panel key={ name } value={ name } tabIndex={ -1 }>
					{ ! shownGroups.length && noFavorites }
					{ shownGroups.map( ( group ) => (
						<section
							key={ group.name }
							className="block-editor-pattern-library-tab__group"
						>
							<Text
								variant="heading-sm"
								render={ <h2 /> }
								className="block-editor-pattern-library-tab__group-title"
							>
								{ group.label }
								{ group.kind !== 'recent' && (
									<span className="block-editor-pattern-library__count">
										{ group.patterns.length }
									</span>
								) }
							</Text>
							<PatternGrid
								{ ...gridProps }
								label={ group.label }
								patterns={ group.patterns }
								onSelect={ ( pattern ) =>
									onSelect( pattern, group.name )
								}
							/>
						</section>
					) ) }
				</Tabs.Panel>
			) ) }
		</Tabs.Root>
	);
}
