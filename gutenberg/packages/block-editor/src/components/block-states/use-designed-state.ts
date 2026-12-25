import { useDispatch, useSelect } from '@wordpress/data';
import { getContainerSizes } from '../../hooks/block-space';
import { supportsSpace } from '../../store/designed-state';
import { getBlockCustomStates } from '../../hooks/custom-states';
import { useSettings } from '../use-settings';
import { store as blockEditorStore } from '../../store';
import type { DesignedState } from '../../store/designed-state';
import { unlock } from '../../lock-unlock';

/**
 * Returns the parts of the selected style state for a state of a block, or for its space. A
 * block shows one of them at a time.
 *
 * @param name Name of the state, or `default`.
 * @return The parts.
 */
export const getStateValue = ( name: string ) =>
	name.startsWith( '@' )
		? { custom: 'default', space: name }
		: { custom: name, space: undefined };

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
	const [ viewportSettings ] = useSettings( 'viewport' );
	const states = ownerName
		? [
				...getBlockCustomStates( ownerName ),
				...( supportsSpace( ownerName )
					? getContainerSizes( viewportSettings ).map( ( size ) => ( {
							name: `@${ size.name }`,
							label: size.label,
							isInner: false,
							maxWidth: size.max,
						} ) )
					: [] ),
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
				...state,
			},
		/** All states of the block that is in this one. */
		states,
		show: ( name: string = 'default' ) =>
			setSelectedBlockStyleState(
				designed!.clientId,
				getStateValue( name )
			),
	};
}
