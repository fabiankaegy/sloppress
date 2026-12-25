import { useSelect } from '@wordpress/data';
import { store as blockEditorStore } from '../../store';
import { contentStatesKey } from '../../store/private-keys';
import { isInContentState } from '../../utils/content-states';
import { unlock } from '../../lock-unlock';

/**
 * Finds the post to edit in a list of posts while someone designs a state of them, so that the canvas
 * shows a real one: the current one, another one of the list, or any other one of the site.
 *
 * @param clientId The block that lists the posts.
 * @param postType Their post type.
 * @param postIds  Their IDs, in the order of the list.
 * @param chosenId The current one.
 *
 * @return The ID of the post, or undefined when nobody designs a state, or no post is in it.
 */
export default function useContentStatePost(
	clientId: string,
	postType: string | undefined,
	postIds: number[],
	chosenId: number | undefined
): number | undefined {
	return useSelect(
		( select ) => {
			const { getDesignedStateOfPosts, getSettings } = unlock(
				select( blockEditorStore )
			);
			const name = getDesignedStateOfPosts( clientId );
			const setting = name && getSettings()[ contentStatesKey ];
			if ( ! setting || ! postType ) {
				return undefined;
			}
			if ( name === '-first' ) {
				return postIds[ 0 ];
			}
			const states: ( string[] | undefined )[] = postIds.map( ( id ) =>
				setting.selectStates( select, postType, id )
			);
			if ( states.includes( undefined ) ) {
				return undefined;
			}
			const inState = postIds
				.map( ( id, index ) => ( { id, states: states[ index ]! } ) )
				.filter( ( post ) => isInContentState( name, post.states ) );
			if ( inState.some( ( { id } ) => id === chosenId ) ) {
				return chosenId;
			}
			// With fewer other states, it is easier to see what is about this one.
			inState.sort( ( a, b ) => a.states.length - b.states.length );
			return (
				inState[ 0 ]?.id ??
				setting.selectExample( select, postType, name ) ??
				undefined
			);
		},
		[ clientId, postType, postIds, chosenId ]
	);
}
