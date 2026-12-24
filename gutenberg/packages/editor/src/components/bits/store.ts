import apiFetch from '@wordpress/api-fetch';
import {
	getBlockBindingsSource,
	store as blocksStore,
} from '@wordpress/blocks';
import type { BlockBindingsSourceField } from '@wordpress/blocks';
import { createReduxStore, dispatch, register, select } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { addQueryArgs } from '@wordpress/url';
import { unlock } from '../../lock-unlock';

export const SITE_FACTS = 'core/site-facts';

/**
 * A value that every text of the site can use, such as a phone number.
 */
export type SiteFact = {
	key: string;
	label: string;
	type: Exclude< BlockBindingsSourceField[ 'type' ], 'id' | 'raw' >;
	/**
	 * Plain text. A date is written as `YYYY-MM-DD`.
	 */
	value: string | null;
	/**
	 * Whether someone removed it. Texts that use it still show its last value.
	 */
	removed?: boolean;
};

type State = {
	values: Record< string, string | null >;
	siteFacts?: SiteFact[];
};

type Action =
	| { type: 'RECEIVE_VALUE'; query: string; value: string | null }
	| { type: 'RECEIVE_SITE_FACTS'; siteFacts: SiteFact[] };

function receiveValue( query: string, value: string | null ): Action {
	return { type: 'RECEIVE_VALUE', query, value };
}

/**
 * Keeps the facts of the site, and offers them to the writer.
 *
 * @param siteFacts The facts.
 */
function receiveSiteFacts( siteFacts: SiteFact[] ) {
	return ( {
		dispatch: dispatchOwn,
		registry,
	}: {
		dispatch: any;
		registry: any;
	} ) => {
		const source = getBlockBindingsSource( SITE_FACTS );
		const fields = siteFacts.map(
			( { key, label, type, removed } ): BlockBindingsSourceField => ( {
				label,
				type,
				args: { key },
				removed,
				// As `WP_Block_Bindings_Source::get_fields()` has them.
				settings:
					type === 'date'
						? {
								format: {
									label: __( 'Date format' ),
									type: 'string',
									default: '',
								},
							}
						: {},
			} )
		);
		const getId = ( {
			label,
			type,
			args,
			removed,
		}: BlockBindingsSourceField ) =>
			[ label, type, args.key, !! removed ].join( '\n' );
		if (
			source &&
			fields.map( getId ).join( '\n' ) !==
				source.fields?.map( getId ).join( '\n' )
		) {
			unlock( registry.dispatch( blocksStore ) ).addBlockBindingsSource( {
				...source,
				name: SITE_FACTS,
				fields,
			} );
		}
		dispatchOwn( { type: 'RECEIVE_SITE_FACTS', siteFacts } );
	};
}

/**
 * The values that only the server knows, by the query that requested them.
 */
export const store = createReduxStore( 'core/bits', {
	reducer( state: State = { values: {} }, action: Action ) {
		switch ( action.type ) {
			case 'RECEIVE_VALUE':
				return {
					...state,
					values: { ...state.values, [ action.query ]: action.value },
				};
			case 'RECEIVE_SITE_FACTS':
				return { ...state, siteFacts: action.siteFacts };
		}
		return state;
	},
	actions: { receiveValue, receiveSiteFacts },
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
			return state.values[ query ];
		},

		/**
		 * Returns the facts of the site.
		 *
		 * @param state The state.
		 *
		 * @return The facts, or undefined while they load.
		 */
		getSiteFacts( state: State ) {
			return state.siteFacts;
		},
	},
	resolvers: {
		getServerValue:
			( query: string ) =>
			async ( { dispatch: dispatchOwn }: { dispatch: any } ) => {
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
				dispatchOwn.receiveValue( query, value );
			},

		getSiteFacts:
			() =>
			async ( { dispatch: dispatchOwn }: { dispatch: any } ) => {
				try {
					dispatchOwn.receiveSiteFacts(
						await apiFetch< SiteFact[] >( {
							path: '/wp-block-editor/v1/site-facts',
						} )
					);
				} catch {
					// The editor keeps what it knows.
				}
			},
	},
} );

register( store );

// Someone may have changed a fact in another tab, such as in the settings.
document.addEventListener( 'visibilitychange', () => {
	const { hasStartedResolution } = select( store ) as any;
	if (
		document.visibilityState === 'visible' &&
		hasStartedResolution( 'getSiteFacts', [] )
	) {
		( dispatch( store ) as any ).invalidateResolution( 'getSiteFacts', [] );
	}
} );
