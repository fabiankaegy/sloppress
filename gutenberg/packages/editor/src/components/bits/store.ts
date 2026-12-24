import apiFetch from '@wordpress/api-fetch';
import { createReduxStore, register } from '@wordpress/data';
import { addQueryArgs } from '@wordpress/url';

type State = Record< string, string | null >;

type Action = { type: 'RECEIVE_VALUE'; query: string; value: string | null };

function receiveValue( query: string, value: string | null ): Action {
	return { type: 'RECEIVE_VALUE', query, value };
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
			return state[ query ];
		},
	},
	resolvers: {
		getServerValue:
			( query: string ) =>
			async ( { dispatch }: { dispatch: any } ) => {
				let value: string | null = null;
				try {
					( { value } = await apiFetch< { value: string | null } >( {
						path: addQueryArgs(
							'/wp-block-editor/v1/bit',
							JSON.parse( query )
						),
					} ) );
				} catch {
					// Without a value, the saved text shows.
				}
				dispatch.receiveValue( query, value );
			},
	},
} );

register( store );
