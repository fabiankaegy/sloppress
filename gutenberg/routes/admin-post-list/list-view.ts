import type { SupportedLayouts } from '@wordpress/dataviews';
import { resolveView } from '../../packages/views/src/resolve-view';
import type { ListSearch, Screen, View, ViewListEntry } from './types';

export function getStatus( entry: Pick< ViewListEntry, 'view' > ) {
	return entry.view?.filters?.find( ( { field } ) => field === 'status' )
		?.value;
}

/**
 * Returns the view that a URL opens.
 *
 * @param search   The query arguments of the URL.
 * @param viewList The views of the post type.
 * @return The slug of the view.
 */
export function getActiveSlug(
	search: ListSearch,
	viewList: ViewListEntry[] = []
): string {
	if ( viewList.some( ( { slug } ) => slug === search.view ) ) {
		return search.view as string;
	}
	const entry = search.post_status
		? viewList.find( ( item ) => getStatus( item ) === search.post_status )
		: viewList.find( ( item ) => search.author && item.slug === 'mine' );
	return entry?.slug ?? 'all';
}

/**
 * Returns the query arguments of the URL that opens a view.
 *
 * @param entry    The view.
 * @param viewList The views of the post type.
 * @param postType The post type.
 * @param userId   The ID of the current user.
 * @return The query arguments.
 */
export function getEntrySearch(
	entry: ViewListEntry,
	viewList: ViewListEntry[],
	postType: string,
	userId: number
): ListSearch {
	const classic: ListSearch = {
		post_status: getStatus( entry ),
		author: entry.slug === 'mine' ? String( userId ) : undefined,
	};
	return {
		post_type: postType === 'post' ? undefined : postType,
		...( getActiveSlug( classic, viewList ) === entry.slug
			? classic
			: { view: entry.slug } ),
	};
}

/**
 * Returns the URL of the list for some query arguments.
 *
 * @param search The query arguments.
 * @return The URL, relative to the admin.
 */
export function getListUrl( search: ListSearch ): string {
	const query = new URLSearchParams(
		Object.entries( search ).filter( ( [ , value ] ) => value )
	).toString();
	return query ? `edit.php?${ query }` : 'edit.php';
}

/**
 * Returns a layout that the screen can show.
 *
 * @param type    The layout.
 * @param hasForm Whether there is a form to show next to a list.
 */
const getLayout = ( type: View[ 'type' ], hasForm: boolean ) =>
	type === 'grid' || ( type === 'list' && hasForm ) ? type : 'table';

/**
 * Returns the layers that the view of the list resolves from: the columns of the
 * classic list in the layouts of the app, the open tab, and the user's changes.
 *
 * @param screen The data of the screen.
 * @return The layers, for `resolveView()` and `getUserModifications()`.
 */
export function getViewLayers( screen: Screen ) {
	const { hasForm } = screen;
	const { table, grid, list } = ( screen.defaultLayouts ?? {} ) as Record<
		string,
		Partial< View > | undefined
	>;
	const defaultView = {
		...screen.defaultView,
		// The list with a preview is for a look at each post. A screen starts with all of them.
		type: getLayout( screen.defaultView.type, hasForm ),
		fields: [
			...new Set( [
				...( screen.defaultView.fields ?? [] ),
				// The configuration of posts has these, unless a plugin removes them.
				// Other post types share theirs with the site editor.
				...( screen.postType === 'post'
					? []
					: [ ...screen.columns, 'date' ] ),
				...screen.columns.filter( ( id ) =>
					screen.pluginColumns.includes( id )
				),
			] ),
		],
	} as View;
	const slug = getActiveSlug( screen.search, screen.viewList );
	const persistedView = screen.persistedView ?? undefined;
	const hasList = hasForm || ( screen.hasPreview && slug !== 'trash' );

	return {
		defaultView,
		defaultLayouts: {
			// Most posts have no image, and an empty box is only in the way.
			table: {
				showMedia: false,
				// Those from before the user looked at the list, which has less room.
				fields: persistedView?.tableFields ?? defaultView.fields,
				...table,
			},
			grid: grid ?? {},
			// The site does not show posts in the trash, so there is no preview.
			...( hasList && {
				list: {
					showMedia: true,
					...( ! hasForm && { fields: [ 'author', 'status' ] } ),
					...list,
				},
			} ),
		} as SupportedLayouts,
		activeViewOverrides: screen.viewList.find(
			( entry ) => entry.slug === slug
		)?.view,
		persistedView:
			persistedView?.type === 'list' && ! hasList
				? { ...persistedView, type: defaultView.type }
				: persistedView,
	};
}

/**
 * Returns the view of the list, for the URL and what the user changed.
 *
 * @param screen The data of the screen.
 */
export const getView = ( screen: Screen ) =>
	resolveView( {
		...getViewLayers( screen ),
		page: Math.max( 1, parseInt( screen.search.paged ?? '', 10 ) || 1 ),
		search: screen.search.s,
	} );

/**
 * Returns the view after the user changed it.
 *
 * @param changed     The view from `DataViews`.
 * @param view        The view before.
 * @param defaultView The view without changes.
 * @return The view.
 */
export function getChangedView(
	changed: View,
	view: View,
	defaultView: View
): View {
	return {
		...changed,
		sort: changed.sort ?? view.sort,
		// The layout with the preview has its own, and the others get these back. Those that
		// nobody changed are not saved, because a new column of a plugin would not show then.
		...( changed.type === 'list' &&
			view.type !== 'list' && {
				tableFields:
					String( view.fields ) === String( defaultView.fields )
						? undefined
						: view.fields,
			} ),
	} as View;
}

/**
 * Checks whether the best matches of a search come first, like in the classic
 * list. That is the case until the user picks an order.
 *
 * @param view        The view.
 * @param defaultView The default view of the post type.
 * @return Whether the list is in the order of relevance.
 */
export function isSortedByRelevance( view: View, defaultView: View ): boolean {
	return (
		!! view.search &&
		! view.showLevels &&
		view.sort?.field === defaultView.sort?.field &&
		view.sort?.direction === defaultView.sort?.direction
	);
}
