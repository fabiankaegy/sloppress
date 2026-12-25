/**
 * The state of a block that someone designs, such as a query without results.
 *
 * It is the `custom` part of the selected style state, or the `space` of the block, such as
 * `@narrow`. That ends when another block is
 * selected, but here people also select what is in the block, to say what does not show in
 * the state. So it goes on as long as the selection is in the block.
 */
import { createSelector } from '@wordpress/data';
import type { Reducer, State } from './types';

export interface DesignedState {
	/** The block that is in the state. */
	clientId: string;
	/** Name of the state, such as `-no-results`, or of the space, such as `@narrow`. */
	name: string;
}

const isWithin = ( state: State, clientId: string, owner: string ) => {
	let current: string | undefined = clientId;
	while ( current && current !== owner ) {
		current = state.blocks.parents.get( current );
	}
	return current === owner;
};

const getDesigned = ( state?: State ) => {
	const { clientId, value } = state?.selectedBlockStyleState ?? {};
	const name =
		value?.custom && value.custom !== 'default'
			? value.custom
			: value?.space;
	return clientId && name ? { clientId, name } : null;
};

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
		return designed && isWithin( state, clientId, designed.clientId )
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
 * Higher-order reducer that keeps the state while the selection stays in its block.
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
		const { clientId } = state.selectedBlockStyleState;
		const selected = nextState.selection.selectionStart?.clientId;
		return selected &&
			nextState.blocks.byClientId.has( clientId ) &&
			isWithin( nextState, selected, clientId )
			? {
					...nextState,
					selectedBlockStyleState: state.selectedBlockStyleState,
				}
			: nextState;
	};
