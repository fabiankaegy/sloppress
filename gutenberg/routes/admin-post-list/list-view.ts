import { loadView } from '@wordpress/views';
import type { Form, View, SupportedLayouts } from '@wordpress/dataviews';
import type { Taxonomy } from '@wordpress/core-data';
import {
	getActiveViewOverrides,
	viewToQuery,
	type ViewListEntry,
} from '../post-list/view-utils';
import type { ScreenData } from './screen-data';

/** The query arguments of the screen's URL, as the classic list has them. */
export interface ListSearch {
	post_type?: string;
	post_status?: string;
	author?: string;
	s?: string;
	paged?: string;
	/** The slug of a registered view that the arguments above cannot open. */
	view?: string;
	/** The ID of the post that is open over the list, or `new`. */
	edit?: string;
}

interface ListConfig {
	default_view?: View;
	default_layouts?: SupportedLayouts;
	view_list?: ViewListEntry[];
}

/**
 * Returns the taxonomies that have a column in the list.
 *
 * @param taxonomies The taxonomies of the post type.
 * @return The taxonomies with a column.
 */
export function getColumnTaxonomies(
	taxonomies: Taxonomy[] | null | undefined
): Taxonomy[] {
	return ( taxonomies ?? [] ).filter(
		( taxonomy ) => taxonomy.visibility?.show_admin_column
	);
}

export function getStatus( entry: ViewListEntry ) {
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
 * Returns the configuration of the list's view: the columns of the classic list
 * in the layouts of the app.
 *
 * @param config     The view configuration of the post type.
 * @param screen     The data of the screen.
 * @param taxonomies The taxonomies of the post type.
 * @param search     The query arguments of the URL.
 * @return The configuration for `useView()` and `loadView()`.
 */
export function getViewParams(
	config: ListConfig,
	screen: ScreenData,
	taxonomies: Taxonomy[] | null | undefined,
	search: ListSearch
) {
	const { table, grid } = ( config.default_layouts ?? {} ) as Record<
		string,
		Partial< View > | undefined
	>;
	const defaultView = {
		...config.default_view,
		// Other layouts, such as the list with a preview, need a second pane.
		type: config.default_view?.type === 'grid' ? 'grid' : 'table',
		fields: [
			...new Set( [
				...( config.default_view?.fields ?? [] ),
				// The configuration of other post types has these, unless a plugin
				// removes them. Pages share theirs with the site editor.
				...( screen.postType === 'page'
					? [
							...getColumnTaxonomies( taxonomies ).map(
								( { rest_base: base } ) => base
							),
							'date',
						]
					: [] ),
				...screen.columns
					.filter( ( { isHidden } ) => ! isHidden )
					.map( ( { id } ) => id ),
			] ),
		],
	} as View;

	return {
		kind: 'postType',
		name: screen.postType,
		slug: 'admin',
		defaultView,
		defaultLayouts: {
			// Most posts have no image, and an empty box is only in the way.
			table: {
				showMedia: false,
				...table,
				layout: { density: 'compact', ...table?.layout },
			},
			grid: grid ?? {},
		} as SupportedLayouts,
		activeViewOverrides: getActiveViewOverrides(
			config.view_list,
			getActiveSlug( search, config.view_list )
		),
		queryParams: {
			page: Math.max( 1, parseInt( search.paged ?? '', 10 ) || 1 ),
			search: search.s ?? '',
		},
	};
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

/**
 * Returns the REST query of a view. `wp_admin_app_post_list_posts_path()` in
 * PHP preloads the same query.
 *
 * @param view        The view.
 * @param defaultView The default view of the post type.
 * @param screen      The data of the screen.
 * @param taxonomies  The taxonomies of the post type.
 * @return The query arguments.
 */
export function getListQuery(
	view: View,
	defaultView: View,
	screen: ScreenData,
	taxonomies: Taxonomy[] | null | undefined
) {
	const query = viewToQuery( view, screen.postType, taxonomies ?? [] );
	if ( ! view.filters?.some( ( { field } ) => field === 'status' ) ) {
		// `viewToQuery()` leaves out the statuses of plugins.
		query.status = screen.statuses;
	}
	if ( isSortedByRelevance( view, defaultView ) ) {
		query.orderby = 'relevance';
	}

	// The author field has these operators, which `viewToQuery()` leaves out.
	const author = view.filters?.find( ( { field } ) => field === 'author' );
	if ( author?.value?.length ) {
		if ( author.operator === 'isAny' ) {
			query.author = author.value.join();
		} else if ( author.operator === 'isNone' ) {
			query.author_exclude = author.value.join();
		}
	}
	return query;
}

/**
 * Returns the REST query of the posts that a URL shows, outside of React.
 *
 * @param params     The configuration that `getViewParams()` returns.
 * @param screen     The data of the screen.
 * @param taxonomies The taxonomies of the post type.
 * @return The query arguments.
 */
export async function loadListQuery(
	params: ReturnType< typeof getViewParams >,
	screen: ScreenData,
	taxonomies: Taxonomy[] | null | undefined
) {
	return getListQuery(
		await loadView( params ),
		params.defaultView,
		screen,
		taxonomies
	);
}

/**
 * Returns the settings of a post for quick edit, which puts the title before them.
 * Cards are the content of a post. The featured image needs the media library,
 * whose scripts are not on the screen.
 *
 * @param form The form of the post type.
 * @return The form without the content.
 */
export function getQuickEditForm( form: Form ): Form {
	return {
		...form,
		fields: form.fields?.filter( ( field ) => {
			const { id, layout } =
				typeof field === 'string'
					? { id: field, layout: undefined }
					: field;
			return (
				id !== 'title' &&
				id !== 'featured_media' &&
				layout?.type !== 'card'
			);
		} ),
	};
}
