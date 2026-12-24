import { __ } from '@wordpress/i18n';
import {
	filterBySources,
	getPatternSource,
	hasSourceFilter,
} from '../../../packages/block-editor/src/components/pattern-library/filter-rules';
import { rankPatterns } from '../../../packages/block-editor/src/components/pattern-library/search-rules';
import { getNormalizedSearchTerms } from '../../../packages/block-editor/src/utils/search-ranking';
import type { Pattern, PatternCategory } from './types';

export { hasSourceFilter };

/** The groups say what a pattern is. What it is about is its category. The inserter has the same names. */
export const ALL = 'all-patterns';
export const FAVORITES = 'core/favorites';
export const COMPONENTS = 'components';
export const PAGES = 'core/starter-content';
export const SITE = 'my-patterns';

/** A name for the filter, for patterns without a known category. */
export const UNCATEGORIZED = 'uncategorized';

/** The sources that a list has without a filter. The others are of interest to few people. */
export const DEFAULT_SOURCES = [ 'user', 'theme' ];

export const getGroups = () => [
	{ name: ALL, label: __( 'All' ) },
	{ name: FAVORITES, label: __( 'Favorites' ) },
	{ name: COMPONENTS, label: __( 'Components' ) },
	{ name: PAGES, label: __( 'Pages' ) },
	{ name: SITE, label: __( 'Site patterns' ) },
];

export const getSource = ( { id, source }: Pattern ) =>
	getPatternSource( { name: id, source } );

/**
 * Returns what `wp_get_uses()` needs to know about a pattern. The list has the names of the inserter.
 *
 * @param pattern       The pattern.
 * @param pattern.id
 * @param pattern.title
 */
export const getUsedItem = ( { id, title }: Pattern ) => ( {
	type: 'wp_block',
	id: id.replace( /^core\/block\//, '' ),
	title: title || __( '(no title)' ),
} );

/**
 * Returns the patterns of a group.
 *
 * @param patterns  The patterns.
 * @param group     The name of the group.
 * @param favorites The IDs of the favorites.
 */
export function filterByGroup(
	patterns: Pattern[],
	group: string,
	favorites: string[]
) {
	return patterns.filter( ( pattern ) => {
		switch ( group ) {
			case FAVORITES:
				return favorites.includes( pattern.id );
			case COMPONENTS:
				return pattern.isSynced;
			case PAGES:
				return pattern.isPage;
			case SITE:
				return getSource( pattern ) === 'user';
		}
		return true;
	} );
}

/**
 * Returns the number of patterns in each group, as its list shows them at first.
 *
 * @param patterns  The patterns.
 * @param favorites The IDs of the favorites.
 * @param sources   The sources that the lists are limited to.
 */
export const getGroupCounts = (
	patterns: Pattern[],
	favorites: string[],
	sources: string[] | undefined
): Record< string, number > =>
	Object.fromEntries(
		getGroups().map( ( { name } ) => [
			name,
			filterBySources(
				filterByGroup( patterns, name, favorites ).map(
					( { id, source } ) => ( { name: id, source } )
				),
				sources,
				name
			).length,
		] )
	);

/**
 * Finds patterns like the inserter does. The best match is first.
 *
 * @param patterns   The patterns.
 * @param search     What to search for.
 * @param categories The categories, because people know their labels.
 */
export const searchPatterns = (
	patterns: Pattern[],
	search: string | undefined,
	categories: PatternCategory[]
) =>
	rankPatterns( patterns, search ?? '', ( pattern ) => ( {
		title: pattern.title,
		name: getSource( pattern ) === 'user' ? undefined : pattern.id,
		keywords: pattern.keywords,
		categories: categories
			.filter( ( { name } ) => pattern.categories.includes( name ) )
			.map( ( { label } ) => label ),
		description: pattern.description,
		getWords: () => ( {
			blocks: getNormalizedSearchTerms( pattern.blocks.join( ' ' ) ),
			text: getNormalizedSearchTerms( pattern.text ),
		} ),
	} ) );

/**
 * Returns the names of the known categories of a pattern.
 *
 * @param pattern    The pattern.
 * @param categories The categories.
 */
export function getCategoryNames(
	pattern: Pattern,
	categories: PatternCategory[]
) {
	const names = pattern.categories.filter( ( name ) =>
		categories.some( ( category ) => category.name === name )
	);
	return names.length ? names : [ UNCATEGORIZED ];
}
