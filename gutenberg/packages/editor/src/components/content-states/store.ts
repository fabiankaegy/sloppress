import apiFetch from '@wordpress/api-fetch';
import { createReduxStore, register } from '@wordpress/data';
import { addQueryArgs } from '@wordpress/url';

/** Whether a post is in a state, or the times in seconds when that changes. */
type Answer = boolean | { from: number | null; until: number | null };

interface PostStates {
	id: number;
	states: Record< string, Answer >;
}

interface State {
	/** The names of the states by the ID of the post. */
	posts: Record< number, string[] >;
	/** Posts that are in a state, by the request. */
	examples: Record< string, number | null >;
}

type Action =
	| { type: 'RECEIVE_POSTS'; posts: State[ 'posts' ] }
	| { type: 'RECEIVE_EXAMPLE'; key: string; id: number | null };

const actions = {
	receivePosts: ( posts: State[ 'posts' ] ): Action => ( {
		type: 'RECEIVE_POSTS',
		posts,
	} ),
	receiveExample: ( key: string, id: number | null ): Action => ( {
		type: 'RECEIVE_EXAMPLE',
		key,
		id,
	} ),
};

const NOTHING: string[] = [];

/**
 * Returns the names of the states that apply.
 *
 * @param states The answers of the server.
 * @param now    The time in seconds.
 */
export const getNamesOfStates = (
	states: PostStates[ 'states' ],
	now: number
) =>
	Object.entries( states )
		.filter( ( [ , answer ] ) =>
			typeof answer === 'object'
				? ( answer.from ?? 0 ) <= now &&
					now < ( answer.until ?? Infinity )
				: answer
		)
		.map( ( [ name ] ) => name );

let waiting: Set< number > | undefined;
let request: Promise< State[ 'posts' ] > | undefined;

/**
 * Asks for the states of a post. All cards of a list ask at the same time, and share one request.
 *
 * @param id ID of the post.
 *
 * @return The states of all posts of the request.
 */
function fetchPost( id: number ) {
	if ( ! waiting || waiting.size === 100 ) {
		const ids = new Set< number >();
		waiting = ids;
		request = new Promise( ( resolve ) => setTimeout( resolve ) ).then(
			async () => {
				if ( waiting === ids ) {
					waiting = undefined;
				}
				// A post that can not be read has no states.
				const posts: State[ 'posts' ] = Object.fromEntries(
					[ ...ids ].map( ( post ) => [ post, NOTHING ] )
				);
				try {
					const response = await apiFetch< PostStates[] >( {
						path: addQueryArgs(
							'/wp-block-editor/v1/content-states',
							{
								include: [ ...ids ],
							}
						),
					} );
					response.forEach( ( { id: post, states } ) => {
						posts[ post ] = getNamesOfStates(
							states,
							Date.now() / 1000
						);
					} );
				} catch {
					// The canvas then shows the default look.
				}
				return posts;
			}
		);
	}
	waiting.add( id );
	return request!;
}

/**
 * The states of posts, which only the server knows.
 */
export const store = createReduxStore( 'core/content-states', {
	reducer(
		state: State = { posts: {}, examples: {} },
		action: Action
	): State {
		switch ( action.type ) {
			case 'RECEIVE_POSTS':
				return {
					...state,
					posts: { ...state.posts, ...action.posts },
				};
			case 'RECEIVE_EXAMPLE':
				return {
					...state,
					examples: { ...state.examples, [ action.key ]: action.id },
				};
		}
		return state;
	},
	actions,
	selectors: {
		/**
		 * Returns the names of the states that a post is in.
		 *
		 * @param state   The state.
		 * @param id      ID of the post.
		 * @param version Changes when the server has to be asked again. The last answer stays until
		 *                then.
		 *
		 * @return The names, or undefined while they load.
		 */
		getStates(
			state: State,
			id: number,
			// eslint-disable-next-line @typescript-eslint/no-unused-vars -- For the resolver.
			version?: string
		): string[] | undefined {
			return state.posts[ id ];
		},
		/**
		 * Returns a post that is in a state.
		 *
		 * @param state    The state.
		 * @param postType The post type.
		 * @param name     Name of the state.
		 *
		 * @return ID of the post, null when there is none, or undefined while it loads.
		 */
		getExample(
			state: State,
			postType: string,
			name: string
		): number | null | undefined {
			return state.examples[ `${ postType }/${ name }` ];
		},
	},
	resolvers: {
		getStates:
			( id: number ) =>
			async ( { dispatch }: { dispatch: any } ) => {
				const posts = await fetchPost( id );
				// The same for all cards of the request, so only the first one changes something.
				dispatch.receivePosts( posts );
			},
		getExample:
			( postType: string, name: string ) =>
			async ( { dispatch }: { dispatch: any } ) => {
				let id: number | null = null;
				try {
					const response = await apiFetch< { id: number | null } >( {
						path: addQueryArgs(
							'/wp-block-editor/v1/content-states/example',
							{ post_type: postType, state: name }
						),
					} );
					id = response.id;
				} catch {
					// The canvas then shows the state with the current post.
				}
				dispatch.receiveExample( `${ postType }/${ name }`, id );
			},
	},
} );

register( store );
