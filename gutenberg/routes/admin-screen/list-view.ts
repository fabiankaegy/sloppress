import type { ViewGrid, ViewTable } from '@wordpress/dataviews';
import type { List } from './types';

/**
 * Returns the view that the server rendered the list for.
 *
 * @param list The list.
 * @return The view.
 */
export function getView( list: List ): ViewTable {
	const { args, columns, rows, filters } = list;
	return {
		type: 'table',
		titleField: list.titleField,
		// Avatars can be off, and a plugin can add its own images.
		mediaField:
			list.isSortable || rows.some( ( row ) => row.image || row.switch )
				? 'image'
				: undefined,
		showLevels: rows.some( ( { level } ) => level > 0 ),
		fields: columns
			.filter( ( { isHidden } ) => ! isHidden )
			.map( ( { id } ) => id ),
		layout: {
			styles: {
				...Object.fromEntries(
					columns
						.filter( ( { isNumber } ) => isNumber )
						.map( ( { id } ) => [ id, { align: 'end' as const } ] )
				),
				...list.styles,
			},
		},
		search: args.s ?? '',
		page: Math.max( 1, Number( args.paged ?? 1 ) || 1 ),
		perPage: list.perPage ?? Math.max( rows.length, 1 ),
		sort: list.sort ?? undefined,
		filters: filters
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
 * Returns the URL of the list after its view changed. It has the same arguments as
 * the one of the classic list.
 *
 * @param file    The name of the file.
 * @param list    The list.
 * @param oldView The view before.
 * @param newView The view now.
 * @return The URL.
 */
export function getViewUrl(
	file: string,
	list: List,
	oldView: ViewTable | ViewGrid,
	newView: ViewTable | ViewGrid
): string {
	const args = new URLSearchParams( list.args );
	const set = ( name: string, value?: string | number | null ) =>
		value ? args.set( name, String( value ) ) : args.delete( name );

	set( 's', newView.search );
	set( 'paged', ( newView.page ?? 1 ) > 1 ? newView.page : undefined );
	if ( newView.type !== oldView.type ) {
		// WordPress remembers it.
		const mode = newView.type === 'grid' ? 'grid' : 'list';
		set( 'mode', mode );
		if ( list.perPages && list.perPage ) {
			// The page with the item that was the first one.
			const first = ( ( oldView.page ?? 1 ) - 1 ) * list.perPage;
			const page = Math.floor( first / list.perPages[ mode ] ) + 1;
			set( 'paged', page > 1 ? page : undefined );
		}
	}
	const { sort } = newView;
	if (
		sort &&
		( sort.field !== oldView.sort?.field ||
			sort.direction !== oldView.sort?.direction )
	) {
		const orderby =
			sort.field === list.titleField
				? list.titleOrderby
				: list.columns.find( ( { id } ) => id === sort.field )?.orderby;
		set( 'orderby', orderby );
		set( 'order', sort.direction );
	}
	for ( const { name } of list.filters ) {
		set(
			name,
			newView.filters?.find( ( { field } ) => field === name )?.value
		);
	}
	const query = args.toString();
	return query ? `${ file }?${ query }` : file;
}
