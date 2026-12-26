/**
 * The state of a block that someone designs, such as a query without results.
 *
 * It is the `custom` part of the selected style state. That ends when another block is
 * selected, but here people also select what is in the block, to say what does not show in
 * the state. So it goes on as long as the selection is in the block.
 */
import { createSelector } from '@wordpress/data';
import { getContentState, getPostScope } from '../utils/content-states';
import type { Reducer, State } from './types';

export interface DesignedState {
	/** The block that is in the state. */
	clientId: string;
	/** Name of the state, such as `-no-results`. */
	name: string;
	/** Whether it is a state of the post that the block shows, and not of the block. */
	isOfPost?: boolean;
}

const isWithin = ( state: State, clientId: string, owner: string ) => {
	let current: string | undefined = clientId;
	while ( current && current !== owner ) {
		current = state.blocks.parents.get( current );
	}
	return current === owner;
};

const getDesigned = ( state?: State ): DesignedState | null => {
	const { clientId, value } = state?.selectedBlockStyleState ?? {};
	return clientId && value?.custom && value.custom !== 'default'
		? {
				clientId,
				name: value.custom,
				isOfPost: !! getContentState(
					value.custom,
					state?.blocks.byClientId.get( clientId )?.name
				),
			}
		: null;
};

// A state of a post is one of all blocks that show the post.
const isInDesigned = (
	state: State,
	clientId: string,
	designed: DesignedState
) =>
	designed.isOfPost
		? getPostScope( state, clientId ) ===
			getPostScope( state, designed.clientId )
		: isWithin( state, clientId, designed.clientId );

/**
 * Returns the state that someone designs, if a block is in it, or in the block that is.
 *
 * @param state    Editor state.
 * @param clientId The block.
 *
 * @return The block that is in the state, and the name of the state.
 */
export const getDesignedState = createSelector(
	( state: State, clientId: string ): DesignedState | null => {
		const designed = getDesigned( state );
		return designed && isInDesigned( state, clientId, designed )
			? designed
			: null;
	},
	( state: State ) =>
		// Without a state, nothing else matters.
		state.selectedBlockStyleState
			? [ state.selectedBlockStyleState, state.blocks.parents ]
			: [ undefined ]
);

/**
 * Returns the state of a post that someone designs in a list of posts.
 *
 * @param state    Editor state.
 * @param clientId The block that lists the posts.
 *
 * @return The name of the state, if there is one.
 */
export const getDesignedStateOfPosts = ( state: State, clientId: string ) => {
	const designed = getDesigned( state );
	return designed?.isOfPost &&
		getPostScope( state, designed.clientId ) === clientId
		? designed.name
		: undefined;
};

/**
 * Higher-order reducer that keeps the state while the selection stays in its block. A state of a
 * post moves on to the next block of the card, so that each one can look different in it.
 *
 * @param reducer Original reducer.
 *
 * @return Enhanced reducer.
 */
export const withDesignedState =
	( reducer: Reducer< State > ): Reducer< State > =>
	( state, action ) => {
		const nextState = reducer( state, action );
		if (
			! state?.selectedBlockStyleState ||
			nextState.selectedBlockStyleState ||
			nextState.selection === state.selection ||
			! getDesigned( state )
		) {
			return nextState;
		}
		const { clientId, value } = state.selectedBlockStyleState;
		const designed = getDesigned( state )!;
		const selected = nextState.selection.selectionStart?.clientId;
		// When the block is gone, the one that is selected next can go on with the state of the post.
		const isKept =
			selected &&
			( designed.isOfPost
				? getPostScope( nextState, selected ) ===
					getPostScope( state, clientId )
				: nextState.blocks.byClientId.has( clientId ) &&
					isWithin( nextState, selected, clientId ) );
		if ( ! isKept ) {
			return nextState;
		}
		return {
			...nextState,
			selectedBlockStyleState: designed.isOfPost
				? {
						clientId: selected,
						showStateOnCanvas: true,
						value: { ...value, pseudo: 'default' },
					}
				: state.selectedBlockStyleState,
		};
	};
