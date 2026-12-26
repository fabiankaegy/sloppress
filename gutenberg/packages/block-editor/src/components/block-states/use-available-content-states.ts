import { useSelect } from '@wordpress/data';
import { store as blockEditorStore } from '../../store';
import { contentStatesKey } from '../../store/private-keys';
import {
	getContentState,
	getContentStates,
	getContentStateTaxonomies,
	getNamesOfContentStates,
	getTermState,
} from '../../utils/content-states';
import type { ContentState } from '../../utils/content-states';
import { unlock } from '../../lock-unlock';
import getBlocksOfPost from './get-blocks-of-post';

const NOTHING: ContentState[] = [];

/**
 * Checks if a block shows many posts: in a list of posts, in a template, and in a pattern. For the
 * text of a single post, someone can change the block itself.
 *
 * @param select   The select function.
 * @param clientId The block.
 */
const isForManyPosts = (
	select: ( store: typeof blockEditorStore ) => object,
	clientId: string
) => {
	const { getBlockName, getPostScope, getSelectedPost, getSettings } = unlock(
		select( blockEditorStore )
	);
	const { postId, postType } = getSelectedPost();
	const scope = getPostScope( clientId );
	return scope
		? getBlockName( scope ) === 'core/post-template'
		: ! postId &&
				!! ( postType || getSettings()[ contentStatesKey ]?.isPattern );
};

/**
 * Returns the states of its post that the selected block can look different in. The states of terms
 * are the ones that a block of the same post has a design for, because a site can have many terms.
 *
 * @param clientId The selected block.
 */
export default function useAvailableContentStates( clientId?: string ) {
	return useSelect(
		( select ) => {
			const all = getContentStates();
			if ( ! clientId || ! all.length ) {
				return NOTHING;
			}
			const {
				getBlockAttributes,
				getPostScope,
				getSelectedBlockStyleState,
				getSelectedPost,
				getSettings,
			} = unlock( select( blockEditorStore ) );
			const { postType } = getSelectedPost();
			const hasMany = isForManyPosts( select, clientId );
			const setting = getSettings()[ contentStatesKey ];
			const own = getNamesOfContentStates(
				getBlockAttributes( clientId ) ?? undefined
			);
			const terms = new Set< string >( [
				...( hasMany
					? getBlocksOfPost( select, clientId ).flatMap(
							( { attributes } ) =>
								getNamesOfContentStates( attributes )
						)
					: own ),
				getSelectedBlockStyleState( clientId )?.custom ?? '',
			] );
			return [
				...all.filter(
					( { name, postTypes } ) =>
						own.includes( name ) ||
						( hasMany &&
							( ! postType || postTypes.includes( postType ) ) &&
							( name !== '-first' ||
								getPostScope( clientId ) !== '' ) )
				),
				...[ ...terms ]
					.sort()
					.filter( ( name ) => getContentState( name )?.anyOf )
					.map( ( name ) =>
						getTermState( name, ( taxonomy, term ) =>
							setting?.selectTermName( select, taxonomy, term )
						)!
					),
			];
		},
		[ clientId ]
	);
}

/**
 * Returns the taxonomies whose terms can be a state of the selected block, and the dialog to choose
 * some.
 *
 * @param clientId The selected block.
 */
export function useTermStates( clientId: string ) {
	const { TermsDialog, postType, hasMany } = useSelect(
		( select ) => {
			const { getSelectedPost, getSettings } = unlock(
				select( blockEditorStore )
			);
			return {
				TermsDialog: getSettings()[ contentStatesKey ]?.TermsDialog,
				postType: getSelectedPost().postType,
				hasMany: isForManyPosts( select, clientId ),
			};
		},
		[ clientId ]
	);
	return {
		TermsDialog,
		taxonomies:
			hasMany && TermsDialog ? getContentStateTaxonomies( postType ) : [],
	};
}
