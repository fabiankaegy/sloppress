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
