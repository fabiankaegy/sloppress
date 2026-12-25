import { useDispatch, useSelect } from '@wordpress/data';
import { getBlockCustomStates } from '../../hooks/custom-states';
import type { BlockCustomState } from '../../hooks/custom-states';
import { store as blockEditorStore } from '../../store';
import type { DesignedState } from '../../store/designed-state';
import useAvailableContentStates from './use-available-content-states';
import { unlock } from '../../lock-unlock';

/**
 * Returns the state that someone designs, for a block that is in it, or in a block that is.
 *
 * @param clientId The block.
 *
 * @return The state with its label, and a function to select another one.
 */
export default function useDesignedState( clientId: string ) {
	const { designed, ownerName } = useSelect(
		( select ) => {
			const { getBlockEditingMode, getBlockName, getDesignedState } =
				unlock( select( blockEditorStore ) );
			const _designed: DesignedState | null =
				getDesignedState( clientId );
			return {
				designed:
					_designed &&
					getBlockEditingMode( _designed.clientId ) === 'default'
						? _designed
						: null,
				ownerName: _designed
					? ( getBlockName( _designed.clientId ) as string )
					: undefined,
			};
		},
		[ clientId ]
	);
	const { setSelectedBlockStyleState } = unlock(
		useDispatch( blockEditorStore )
	);
	const contentStates = useAvailableContentStates( designed?.clientId );
	const states: Omit< BlockCustomState, 'selector' >[] = ownerName
		? [
				...getBlockCustomStates( ownerName ),
				...contentStates.map( ( { name, label } ) => ( {
					name,
					label,
					isInner: false,
				} ) ),
			]
		: [];
	const state = states.find( ( { name } ) => name === designed?.name );

	return {
		/** The state, and which block is in it. */
		designed: designed &&
			state &&
			ownerName && {
				ownerId: designed.clientId,
				ownerName,
				isOwner: designed.clientId === clientId,
				isOfPost: designed.isOfPost,
				...state,
			},
		/** All states of the block that is in this one. */
		states,
		show: ( name: string = 'default' ) =>
			setSelectedBlockStyleState( designed!.clientId, { custom: name } ),
	};
}
