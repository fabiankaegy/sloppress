import type { Filter, SupportedLayouts, ViewGrid } from '@wordpress/dataviews';
import {
	getUserModifications,
	resolveView,
} from '../../../packages/views/src/resolve-view';
import type { ViewOverrides } from '../../../packages/views/src/types';
import type { View } from '../../admin-post-list/types';
import type { TemplatesData } from './types';

/** The filters that the URL has. A preference does not keep them. */
const URL_FILTERS = [ 'area', 'author' ] as const;

/**
 * Returns what a view is made from.
 *
 * @param screen The data of the screen.
 */
export function getLayers( screen: TemplatesData ) {
	const area = screen.postType === 'wp_template_part' ? [ 'area' ] : [];
	const fields = [ ...area, ...( screen.defaultView.fields ?? [] ) ];
	// A card has the name. Most templates are from the theme, and it says next to the name when one is not.
	const cardFields = fields.filter( ( id ) => id !== 'author' );
	// With this one, a card has a frame, and the name and the menu are in its footer. The area needs no label.
	const cardLayout = { aspectRatio: 'auto', badgeFields: area };
	const grid = screen.defaultLayouts?.grid as Partial< ViewGrid > | undefined;
	return {
		defaultView: {
			sort: { field: 'title', direction: 'asc' },
			// A list of everything is long, and people look for what a template is for.
			...( screen.groups.length > 1 && {
				groupBy: { field: 'group', direction: 'asc', showLabel: false },
			} ),
			...screen.defaultView,
			fields: screen.defaultView.type === 'grid' ? cardFields : fields,
			showDescription: screen.defaultView.type !== 'grid',
			layout: { ...screen.defaultView.layout, ...cardLayout },
		} as View,
		// The list with a preview needs a second pane.
		defaultLayouts: {
			table: {
				showMedia: false,
				showDescription: true,
				fields,
				...( screen.defaultLayouts?.table as Partial< View > ),
			},
			grid: {
				showMedia: true,
				showDescription: false,
				fields: cardFields,
				...grid,
				layout: { ...grid?.layout, ...cardLayout },
			},
		} as SupportedLayouts,
		persistedView: screen.persistedView ?? undefined,
	};
}

/**
 * Returns the view that the screen opens with.
 *
 * @param screen The data of the screen.
 */
export function getView( screen: TemplatesData ): View {
	const { s, paged } = screen.search;
	const view = resolveView( {
		...getLayers( screen ),
		search: s,
		page: Math.max( 1, parseInt( paged ?? '', 10 ) || 1 ),
	} );
	return {
		...view,
		filters: [
			...( view.filters ?? [] ),
			...URL_FILTERS.flatMap( ( field ): Filter[] => {
				const value = screen.search[ field ];
				return value ? [ { field, operator: 'is', value } ] : [];
			} ),
		],
	};
}

/**
 * Returns what the user changed of the default view, without what is in the URL.
 *
 * @param view   The view.
 * @param screen The data of the screen.
 */
export function getChanges(
	view: View,
	screen: TemplatesData
): ViewOverrides | undefined {
	return getUserModifications(
		{
			...view,
			filters: view.filters?.filter(
				( { field } ) =>
					! URL_FILTERS.some( ( name ) => name === field )
			),
		},
		getLayers( screen )
	);
}

/**
 * Returns the URL of a view.
 *
 * @param view The view.
 * @param url  The URL of the list.
 */
export function getViewUrl( view: View, url: string ) {
	const query = new URLSearchParams();
	const add = ( name: string, value: unknown ) =>
		value && query.set( name, String( value ) );
	for ( const name of URL_FILTERS ) {
		add(
			name,
			view.filters?.find( ( { field } ) => field === name )?.value
		);
	}
	add( 's', view.search );
	add( 'paged', ( view.page ?? 1 ) > 1 && view.page );
	return query.size ? `${ url }&${ query }` : url;
}

export const getEditUrl = ( postType: string, id: string ) =>
	`post.php?${ new URLSearchParams( {
		post_type: postType,
		template: id,
		action: 'edit',
	} ) }`;
