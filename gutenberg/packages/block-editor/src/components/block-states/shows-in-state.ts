import { cleanEmptyObject } from '../../hooks/utils';
import type { BlockAttributes } from '../../store/types';

type StatesVisibility = Record< string, Record< string, boolean > | undefined >;

export const getStatesVisibility = ( attributes?: BlockAttributes ) => {
	const visibility = attributes?.metadata?.blockVisibility;
	return (
		typeof visibility === 'object'
			? ( visibility as { states?: StatesVisibility } ).states
			: undefined
	) as StatesVisibility | undefined;
};

/**
 * Returns the attributes of a block that say whether it shows in a state of a block
 * around it, or of its post.
 *
 * @param attributes Attributes of the block.
 * @param ownerName  Name of the block type that has the state, or `post`.
 * @param name       Name of the state.
 * @param shows      `false` hides the block in the state, and `true` shows it only then.
 */
export function setShowsInState(
	attributes: BlockAttributes | undefined,
	ownerName: string,
	name: string,
	shows?: boolean
) {
	const metadata = attributes?.metadata;
	const visibility = metadata?.blockVisibility;
	const states = getStatesVisibility( attributes );
	return {
		metadata: cleanEmptyObject( {
			...metadata,
			blockVisibility: {
				...( typeof visibility === 'object' && visibility ),
				states: {
					...states,
					[ ownerName ]: {
						...states?.[ ownerName ],
						[ name ]: shows,
					},
				},
			},
		} ),
	};
}
