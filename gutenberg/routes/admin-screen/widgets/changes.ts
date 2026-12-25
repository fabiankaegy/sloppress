import type { WidgetInfo, Widgets } from './types';

export type WidgetsState = Pick< Widgets, 'areas' | 'widgets' >;

/** What is the case after a change. */
export type WidgetsChange =
	| {
			type: 'place';
			id: string;
			areaId: string;
			index: number;
			/** For a new one. */
			info?: WidgetInfo;
	  }
	| { type: 'remove'; ids: string[] }
	| { type: 'rename'; id: string; title: string };

/**
 * Changes where the widgets are, or what they are called.
 *
 * @param state  The areas and the widgets.
 * @param change The change.
 */
export function changeWidgets< State extends WidgetsState >(
	state: State,
	change: WidgetsChange
): State {
	if ( change.type === 'rename' ) {
		const { id, title } = change;
		return {
			...state,
			widgets: {
				...state.widgets,
				[ id ]: { ...state.widgets[ id ], title },
			},
		};
	}
	const ids = change.type === 'remove' ? change.ids : [ change.id ];
	const areas = state.areas.map( ( area ) => {
		const widgets = area.widgets.filter( ( id ) => ! ids.includes( id ) );
		if ( change.type === 'place' && change.areaId === area.id ) {
			widgets.splice( change.index, 0, change.id );
		}
		return { ...area, widgets };
	} );
	return {
		...state,
		areas,
		widgets:
			change.type === 'place' && change.info
				? { ...state.widgets, [ change.id ]: change.info }
				: state.widgets,
	};
}

/**
 * Returns where a widget is.
 *
 * @param state       The areas and the widgets.
 * @param state.areas
 * @param id          The ID of the widget.
 */
export function getPlace(
	{ areas }: Pick< WidgetsState, 'areas' >,
	id: string
) {
	const area = areas.find( ( { widgets } ) => widgets.includes( id ) );
	return area && { areaId: area.id, index: area.widgets.indexOf( id ) };
}

/**
 * Returns the request that saves where the widgets are, like the classic script sends it.
 *
 * @param areas The areas.
 * @param nonce The nonce.
 */
export const getOrderRequest = (
	areas: WidgetsState[ 'areas' ],
	nonce: string
): Record< string, string > => ( {
	action: 'widgets-order',
	savewidgets: nonce,
	...Object.fromEntries(
		areas.map( ( { id, widgets } ) => [
			`sidebars[${ id }]`,
			// WordPress wants the IDs of the elements, and only uses what is after the first underscore.
			widgets.map( ( widget ) => `widget-0_${ widget }` ).join( ',' ),
		] )
	),
} );
