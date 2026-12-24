import type { ListSearch, View, ViewListEntry } from './types';

export function getStatus( entry: Pick< ViewListEntry, 'view' > ) {
	return entry.view?.filters?.find( ( { field } ) => field === 'status' )
		?.value;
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
 * Returns the view after the user changed it.
 *
 * @param changed The view from `DataViews`.
 * @param view    The view before.
 * @return The view.
 */
export function getChangedView( changed: View, view: View ): View {
	return {
		...changed,
		sort: changed.sort ?? view.sort,
		// The layout with the preview has its own, and the others get these back.
		...( changed.type === 'list' &&
			view.type !== 'list' && { tableFields: view.fields } ),
	} as View;
}
