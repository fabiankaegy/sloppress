import apiFetch from '@wordpress/api-fetch';
import { createReduxStore, register } from '@wordpress/data';
import { addQueryArgs } from '@wordpress/url';

/**
 * The parts of an item by their name, as HTML.
 */
export type ServerItem = Record< string, unknown >;

type Value = string | ServerItem[] | null;

type State = Record< string, Value >;

type Action = { type: 'RECEIVE_VALUE'; query: string; value: Value };

function receiveValue( query: string, value: Value ): Action {
	return { type: 'RECEIVE_VALUE', query, value };
}

function request( query: string ) {
	return async ( { dispatch }: { dispatch: any } ) => {
		let value: Value = null;
		try {
			const response = await apiFetch< {
				value: string | null;
				items?: ServerItem[];
			} >( {
				path: addQueryArgs(
					'/wp-block-editor/v1/bit',
					JSON.parse( query )
				),
			} );
			value = response.items ?? response.value;
		} catch {
			// Without a value, the saved text shows.
		}
		dispatch.receiveValue( query, value );
	};
}

/**
 * The values that only the server knows, by the query that requested them.
 */
export const store = createReduxStore( 'core/bits', {
	reducer( state: State = {}, action: Action ) {
		return action.type === 'RECEIVE_VALUE'
			? { ...state, [ action.query ]: action.value }
			: state;
	},
	actions: { receiveValue },
	selectors: {
		/**
		 * Returns the HTML of a value.
		 *
		 * @param state   The state.
		 * @param query   The request, as JSON.
		 * @param version Changes when the value has to be requested again. The
		 *                last value stays until then.
		 *
		 * @return The HTML, null when there is no value, or undefined while it
		 *         loads.
		 */
		getServerValue(
			state: State,
			query: string,
			// eslint-disable-next-line @typescript-eslint/no-unused-vars -- For the resolver.
			version?: unknown
		) {
			return state[ query ] as string | null | undefined;
		},
		/**
		 * Returns the items of a list.
		 *
		 * @param state The state.
		 * @param query The request, as JSON.
		 *
		 * @return The items, null when there are none, or undefined while they
		 *         load.
		 */
		getServerItems( state: State, query: string ) {
			return state[ query ] as ServerItem[] | null | undefined;
		},
	},
	resolvers: { getServerValue: request, getServerItems: request },
} );

register( store );
