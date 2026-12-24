import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';

/** What plugins change in the row of one post. */
export interface Row {
	/** The markup of cells, keyed by the name of the column. */
	cells: Record< string, string >;
	/** The markup of row actions, keyed by name. */
	actions: Record< string, string >;
	/** The IDs of the actions that a plugin removes. */
	removedActions: string[];
}

/** The names of terms, keyed by the REST base of their taxonomy, and by ID. */
export type TermNames = Record< string, Record< number, string > >;

/** What `wp_admin_app_post_list_data()` prints: what the REST API does not have. */
export interface ScreenData {
	postType: string;
	userId: number;
	/** The columns of plugins, and the comments column. */
	columns: { id: string; label: string; isHidden: boolean }[];
	/** Whether a plugin changes the row actions. */
	hasRowActions: boolean;
	/** The bulk actions of plugins. */
	bulkActions: { id: string; label: string }[];
	bulkUrl: string;
	/** The views of plugins, which open the classic list. */
	views: { label: string; url: string }[];
	/** The IDs of what plugins remove with the hooks of the classic list. */
	removed: { columns: string[]; views: string[]; bulkActions: string[] };
	/** Whether the post type has quick edit. */
	hasQuickEdit: boolean;
	newUrl: string;
	classicUrl: string;
	/** Whether a plugin adds filters above the classic list. */
	hasFilters: boolean;
	/** The statuses of the posts in the view of all posts, separated by commas. */
	statuses: string;
	/** Whether there are so many posts that only the order by date is fast. */
	isLarge: boolean;
	/** The REST bases of the taxonomies that are small enough to filter by. */
	filters: string[];
	/** Whether posts are edited in a form, which opens over the list. */
	usesForm: boolean;
	/** What plugins add to the posts that the screen shows first. */
	rows: Record< string, Row >;
	/** The names of the terms of these posts. */
	terms: TermNames;
}

/**
 * Requests what plugins add to the given posts.
 *
 * @param postType The post type.
 * @param ids      The IDs of the posts.
 * @return The rows, keyed by post ID.
 */
export function fetchRows(
	postType: string,
	ids: number[]
): Promise< Record< string, Row > > {
	return apiFetch( {
		url: addQueryArgs( 'edit.php', {
			post_type: postType,
			admin_app: 'rows',
			ids: ids.join( ',' ),
		} ),
	} );
}
