import type { Screen } from './types';

/** The argument with the view, and the others that the links of WordPress have. */
const VIEW_ARGS: Record< string, string[] > = {
	'edit.php': [ 'post_status', 'post_type', 'all_posts' ],
	'edit-comments.php': [ 'comment_status', 'comment_type', 'p', 'user_id' ],
	'sites.php': [ 'status' ],
	'upload.php': [ 'attachment-filter' ],
};

/**
 * The name of the view that a tab opens, for the lists in `VIEW_ARGS`. The tabs of
 * plugins and of other lists have their URL.
 *
 * @param href The URL of the tab.
 */
export function getTabName( href: string ) {
	const [ path, query ] = href.split( '?' );
	const args = VIEW_ARGS[ path.slice( path.lastIndexOf( '/' ) + 1 ) ];
	const search = new URLSearchParams( query );
	return args &&
		Array.from( search.keys() ).every( ( name ) => args.includes( name ) )
		? ( search.get( args[ 0 ] ) ?? 'all' )
		: href;
}

/**
 * Returns the tabs below the title: the views of a list, or the parts of a screen.
 *
 * @param screen      The data of the screen.
 * @param screen.tabs
 * @param counts      The number of items by the name of the tab, with changes that the server has not made yet.
 */
export function getNavigation(
	{ tabs }: Pick< Screen, 'tabs' >,
	counts?: Record< string, number | null | undefined >
) {
	return tabs.length > 1
		? {
				items: tabs.map( ( { label, href, count } ) => ( {
					label,
					href,
					count: counts?.[ getTabName( href ) ] ?? count,
				} ) ),
				currentHref: tabs.find( ( { isCurrent } ) => isCurrent )?.href,
			}
		: undefined;
}
