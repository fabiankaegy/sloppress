import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';

/** What plugins add to one post. Both hold markup, keyed by name. */
export interface Row {
	cells: Record< string, string >;
	actions: Record< string, string >;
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
	newUrl: string;
	classicUrl: string;
	/** Whether a plugin adds filters above the classic list. */
	hasFilters: boolean;
	/** Whether there are so many posts that only the order by date is fast. */
	isLarge: boolean;
	/** The REST bases of the taxonomies that are small enough to filter by. */
	filters: string[];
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
