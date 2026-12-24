/*
 * The rules of the filters, for every list of patterns. Nothing here has an
 * interface, a store, or a dependency, so that a list that is rendered on the
 * server can use the same rules.
 *
 * Which sources a list of all patterns has at first is in its default view, in
 * `_wp_get_entity_view_config_posttype_wp_block()`.
 */

export type PatternSource = 'user' | 'theme' | 'directory';

export interface PatternFilters {
	source: string;
	syncStatus: string;
	author: string;
}

/** What the rules look at, in the shape of the inserter or of the REST API. */
export interface FilteredPattern {
	name?: string;
	type?: string;
	source?: string;
	synced?: boolean;
	syncStatus?: string;
	isCurrentUserPattern?: boolean;
}

export const NO_FILTERS: PatternFilters = {
	source: 'all',
	syncStatus: 'all',
	author: 'all',
};

/**
 * Returns where a pattern is from: a user of the site, its theme or a plugin, or
 * WordPress and the pattern directory.
 *
 * @param pattern        The pattern.
 * @param pattern.name   Its name.
 * @param pattern.type   Its type.
 * @param pattern.source Its source, as in the REST API.
 */
export function getPatternSource( {
	name,
	type,
	source,
}: FilteredPattern ): PatternSource {
	if (
		type === 'user' ||
		type === 'wp_block' ||
		name?.startsWith( 'core/block/' )
	) {
		return 'user';
	}
	return source === 'core' || source?.startsWith( 'pattern-directory' )
		? 'directory'
		: 'theme';
}

/**
 * Leaves out the filters that a list in the inserter has no control for, so that
 * they do not linger unseen.
 *
 * @param filters  The filters.
 * @param category Name of the category or group that is listed.
 */
export function getShownFilters(
	filters: PatternFilters,
	category?: string
): PatternFilters {
	const isSite = category === 'sitePatterns';
	return {
		// These are all from the site, and all components are synced.
		source: isSite ? 'all' : filters.source,
		syncStatus: category === 'components' ? 'all' : filters.syncStatus,
		author: isSite || filters.source === 'user' ? filters.author : 'all',
	};
}

/**
 * Returns the patterns that match all filters.
 *
 * @param patterns           The patterns.
 * @param filters            The filters.
 * @param filters.source     A source, or `all`.
 * @param filters.syncStatus `fully`, `unsynced`, or `all`.
 * @param filters.author     `currentUser`, or `all`.
 */
export const filterPatterns = < T extends FilteredPattern >(
	patterns: T[],
	{ source, syncStatus, author }: PatternFilters
): T[] =>
	patterns.filter( ( pattern ) => {
		const patternSource = getPatternSource( pattern );
		// Patterns of themes and plugins can be synced too.
		const isSynced =
			patternSource === 'user'
				? pattern.syncStatus !== 'unsynced'
				: !! pattern.synced;
		return (
			( source === 'all' || source === patternSource ) &&
			( author !== 'currentUser' || !! pattern.isCurrentUserPattern ) &&
			( syncStatus === 'all' || ( syncStatus === 'fully' ) === isSynced )
		);
	} );

/**
 * Returns whether the source matters in a list that is filtered by it from the
 * start. Site patterns have only one, and a favorite was chosen, wherever it is
 * from.
 *
 * @param category Name of the category or group that is listed.
 */
export const hasSourceFilter = ( category: string ) =>
	category !== 'my-patterns' && category !== 'core/favorites';

/**
 * Returns the patterns that such a list shows. Its count is their number.
 *
 * @param patterns The patterns in the category or group.
 * @param sources  The sources to show. All of them if there are none.
 * @param category Name of the category or group.
 */
export const filterBySources = < T extends FilteredPattern >(
	patterns: T[],
	sources: string[] | undefined,
	category: string
): T[] =>
	sources?.length && hasSourceFilter( category )
		? patterns.filter( ( pattern ) =>
				sources.includes( getPatternSource( pattern ) )
			)
		: patterns;
