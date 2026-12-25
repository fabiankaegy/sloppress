/**
 * The state of a block that someone designs, such as a query without results.
 *
 * It is the `custom` part of the selected style state, or the `space` of the block, such as
 * `@narrow`. That ends when another block is
 * selected, but here people also select what is in the block, to say what does not show in
 * the state. So it goes on as long as the selection is in the block.
 *
 * A block that only shows in some states, such as the message of a form with an error, brings
 * its state along when someone selects it, for example in the list view.
 */
import { hasBlockSupport } from '@wordpress/blocks';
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
 * Whether a block has a layout, and with it a space of its own. A block without one, such as an
 * image, follows the space of the block around it.
 *
 * @param blockName Name of the block type.
 * @return Whether it has.
 */
export const supportsSpace = ( blockName: string ) =>
	hasBlockSupport( blockName, 'layout' ) || blockName === 'core/media-text';

/**
 * Returns the size of the space that a block has styles for right now: its own one, or the one
 * that someone designs for a block around it.
 *
 * @param state    Editor state.
 * @param clientId The block.
 * @return Name of the size, such as `@narrow`, if there is one.
 */
export function getSelectedSpace( state: State, clientId: string ) {
	// Almost always, nobody designs one.
	if ( ! state.selectedBlockStyleState?.value?.space ) {
		return undefined;
	}
	const designed = getDesignedState( state, clientId );
	const block = state.blocks.byClientId.get( clientId );
	return designed?.name.startsWith( '@' ) &&
		( designed.clientId === clientId ||
			( block && ! supportsSpace( block.name ) ) )
		? designed.name
		: undefined;
}

/**
 * Returns the state that a block needs to show, when it or a block around it only shows in some.
 *
 * @param state    Editor state.
 * @param clientId The block.
 * @return The block that has the state, and the names of the states.
 */
function getNeededState( state: State, clientId: string ) {
	const { attributes, byClientId, parents } = state.blocks;
	let current: string | undefined = clientId;
	while ( current ) {
		const visibility = attributes.get( current )?.metadata
			?.blockVisibility as
			| { states?: Record< string, Record< string, unknown > > }
			| undefined;
		for ( const [ blockName, states ] of Object.entries(
			visibility?.states ?? {}
		) ) {
			const names = Object.keys( states ).filter(
				( name ) => states[ name ] === true
			);
			let owner = names.length ? parents.get( current ) : undefined;
			while ( owner && byClientId.get( owner )?.name !== blockName ) {
				owner = parents.get( owner );
			}
			if ( owner ) {
				return { clientId: owner, names };
			}
		}
		current = parents.get( current );
	}
	return null;
}

/**
 * Higher-order reducer that keeps the state while the selection stays in its block, and starts
 * the state that the selected block needs to show.
 *
 * @param reducer Original reducer.
 *
 * @return Enhanced reducer.
 */
export const withDesignedState =
	( reducer: Reducer< State > ): Reducer< State > =>
	( state, action ) => {
		const nextState = keepState( state, reducer( state, action ) );
		const selected = nextState.selection?.selectionStart?.clientId;
		if (
			! selected ||
			selected === state?.selection?.selectionStart?.clientId
		) {
			return nextState;
		}
		const needed = getNeededState( nextState, selected );
		const designed = getDesigned( nextState );
		return ! needed ||
			( designed?.clientId === needed.clientId &&
				needed.names.includes( designed.name ) )
			? nextState
			: {
					...nextState,
					selectedBlockStyleState: {
						clientId: needed.clientId,
						showStateOnCanvas: true,
						value: {
							viewport:
								nextState.selectedBlockStyleState?.value
									?.viewport ?? 'default',
							pseudo: 'default',
							custom: needed.names[ 0 ],
						},
					},
				};
	};

function keepState( state: State | undefined, nextState: State ): State {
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
}
