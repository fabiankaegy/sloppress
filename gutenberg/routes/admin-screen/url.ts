import type { View } from '@wordpress/dataviews';
import type { ListTable } from './list-table';

export type Args = Record< string, string >;

/**
 * Splits a URL below the admin.
 *
 * @param url The URL, such as `/users.php?role=author`.
 * @return The path and the query arguments.
 */
export function parseUrl( url: string ): { path: string; args: Args } {
	const [ path, query ] = url.split( '?' );
	return {
		path,
		args: Object.fromEntries( new URLSearchParams( query ) ),
	};
}

/**
 * Returns the parts of a view that are in the URL of a list.
 *
 * @param table The list table.
 * @param args  The query arguments of the URL.
 * @return The parts of the view.
 */
export function getViewFromArgs(
	table: ListTable,
	args: Args
): Pick< View, 'search' | 'page' | 'perPage' | 'sort' | 'filters' > {
	return {
		search: args.s ?? '',
		page: Math.max( 1, Number( args.paged ?? 1 ) ),
		perPage: table.perPage ?? Math.max( table.rows.length, 1 ),
		sort: table.sort,
		filters: table.filters
			.filter(
				( { name, defaultValue } ) =>
					args[ name ] && args[ name ] !== defaultValue
			)
			.map( ( { name } ) => ( {
				field: name,
				operator: 'is' as const,
				value: args[ name ],
			} ) ),
	};
}

/**
 * Returns the query arguments of a list after its view changed.
 *
 * @param table   The list table.
 * @param args    The query arguments of the current URL.
 * @param oldView The view before.
 * @param newView The view now.
 * @return The query arguments.
 */
export function getArgsFromView(
	table: ListTable,
	args: Args,
	oldView: View,
	newView: View
): Args {
	const newArgs: Record< string, string | undefined > = {
		...args,
		s: newView.search || undefined,
		paged:
			newView.page && newView.page > 1
				? String( newView.page )
				: undefined,
	};
	const { sort } = newView;
	const column = table.columns.find( ( { id } ) => id === sort?.field );
	if (
		sort &&
		column?.orderby &&
		( sort.field !== oldView.sort?.field ||
			sort.direction !== oldView.sort?.direction )
	) {
		newArgs.orderby = column.orderby;
		newArgs.order = sort.direction;
	}
	for ( const { name } of table.filters ) {
		const filter = newView.filters?.find( ( { field } ) => field === name );
		newArgs[ name ] = filter?.value ? String( filter.value ) : undefined;
	}
	return Object.fromEntries(
		Object.entries( newArgs ).filter(
			( entry ): entry is [ string, string ] => entry[ 1 ] !== undefined
		)
	);
}
