import type { Filter, SupportedLayouts } from '@wordpress/dataviews';
import {
	getUserModifications,
	resolveView,
} from '../../../packages/views/src/resolve-view';
import type { View, ViewOverrides } from '../../admin-post-list/types';
import { USED_BY } from '../used-by';
import { hasSourceFilter } from './groups';
import type { PatternsData } from './types';

/** The filters that the URL has. */
const URL_FILTERS = [ 'category', 'source' ] as const;

/**
 * Returns what a view is made from.
 *
 * @param screen The data of the screen.
 */
export const getLayers = ( screen: PatternsData ) => ( {
	defaultView: {
		...screen.defaultView,
		// What this screen shows without a filter, see `DEFAULT_SOURCES`.
		filters: screen.defaultView.filters?.filter(
			( { field } ) => field !== 'source'
		),
	} as View,
	defaultLayouts: screen.defaultLayouts as SupportedLayouts,
	persistedView: screen.persistedView ?? undefined,
} );

/**
 * Returns the view that the screen opens with.
 *
 * @param screen The data of the screen.
 */
export function getView( screen: PatternsData ): View {
	const { s, paged } = screen.search;
	const view = resolveView( {
		...getLayers( screen ),
		search: s,
		page: Math.max( 1, parseInt( paged ?? '', 10 ) || 1 ),
	} );
	const isInUrl = ( name: string ) =>
		screen.search[ name as ( typeof URL_FILTERS )[ number ] ];
	return {
		...view,
		filters: [
			...( view.filters ?? [] ).filter(
				( { field } ) => ! isInUrl( field )
			),
			...URL_FILTERS.flatMap( ( field ): Filter[] => {
				const value = screen.search[ field ];
				return value
					? [
							{
								field,
								operator: 'isAny',
								value: value.split( ',' ),
							},
						]
					: [];
			} ),
		],
	};
}

/**
 * Returns the view without filters that are of no use in a group. They stay in the preference.
 *
 * @param view  The view.
 * @param group The name of the group.
 */
export const getShownView = ( view: View, group: string ): View => ( {
	...view,
	filters: view.filters?.filter(
		( { field } ) => field !== 'source' || hasSourceFilter( group )
	),
} );

/**
 * Returns what the user changed of the default view. A category is only in the URL, and nobody
 * expects that the list still only has what is not used the next time.
 *
 * @param view   The view.
 * @param screen The data of the screen.
 */
export const getChanges = (
	view: View,
	screen: PatternsData
): ViewOverrides | undefined =>
	getUserModifications(
		{
			...view,
			filters: view.filters?.filter(
				( { field } ) => field !== 'category' && field !== USED_BY
			),
		},
		getLayers( screen )
	);

export const getFilterValue = ( view: View, name: string ) => {
	const value: unknown = view.filters?.find(
		( { field } ) => field === name
	)?.value;
	return Array.isArray( value ) && value.length
		? ( value as string[] )
		: undefined;
};

/**
 * Returns the URL of a view.
 *
 * @param view   The view.
 * @param screen The data of the screen.
 */
export function getViewUrl( view: View, screen: PatternsData ) {
	const query = new URLSearchParams();
	const add = ( name: string, value: unknown ) =>
		value && query.set( name, String( value ) );
	add( 'group', screen.search.group );
	add( 'category', getFilterValue( view, 'category' )?.join() );
	add( 's', view.search );
	add( 'paged', ( view.page ?? 1 ) > 1 && view.page );
	return query.size ? `${ screen.url }&${ query }` : screen.url;
}
