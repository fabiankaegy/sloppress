import { useDispatch, useRegistry, useSelect } from '@wordpress/data';
import type { SelectFunction } from '@wordpress/data';
import { useContext, useLayoutEffect } from '@wordpress/element';
import BlockContext from '../components/block-context';
import { store as blockEditorStore } from '../store';
import { contentStatesKey } from '../store/private-keys';
import type { DesignedState } from '../store/designed-state';
import type { BlockAttributes } from '../store/types';
import {
	getContentStates,
	getNamesOfContentStates,
	hasContentStates,
	hasStylesWithoutFields,
	isHiddenInPost,
	isInContentState,
} from '../utils/content-states';
import { getBoundFields, isFieldEmpty } from '../utils/bound-fields';
import { unlock } from '../lock-unlock';
import type { BlockListBlockFeatureProps } from './types';

const NOTHING: string[] = [];

/**
 * Returns the states that the post has while someone designs one. When all fields of a block are empty,
 * that is the state of each of them.
 *
 * @param select   The select function of the registry.
 * @param designed The state that someone designs.
 *
 * @return The names, with a space between them.
 */
function getNamesOfDesignedState(
	select: SelectFunction,
	designed: DesignedState | null
) {
	if ( ! designed || designed.isOfPost || designed.name !== '-empty' ) {
		return designed?.isOfPost ? designed.name : '';
	}
	const keys = getBoundFields( select, designed.clientId ).map(
		( { args } ) => args?.key
	);
	return getContentStates()
		.filter( ( { metaKey } ) => metaKey && keys.includes( metaKey ) )
		.map( ( { name } ) => name )
		.join( ' ' );
}

/**
 * Says on the canvas which states the post of a block is in, and hides the block as on the site. The
 * state that someone designs counts too, also when the post is not in it.
 *
 * Mirror of `_wp_render_content_states()`.
 *
 * @param props          Block props, with the `style` and `metadata` attributes.
 * @param props.clientId The client ID of the block.
 * @param props.style    The styles of the block.
 * @param props.metadata The metadata of the block.
 *
 * @return Props for the wrapper of the block.
 */
function useBlockProps( {
	clientId,
	style,
	metadata,
}: BlockListBlockFeatureProps ) {
	const blockContext = useContext( BlockContext );
	const { postId, postType, isFirstInList } = blockContext as {
		postId?: number;
		postType?: string;
		isFirstInList?: boolean;
	};
	const attributes = { style, metadata } as BlockAttributes;
	const canBeEmpty = hasStylesWithoutFields( attributes );
	const { states, designedNames, isEmpty } = useSelect(
		( select ) => {
			const { getSettings, getDesignedState } = unlock(
				select( blockEditorStore )
			);
			const designed = getDesignedState( clientId );
			const fields =
				canBeEmpty && postId ? getBoundFields( select, clientId ) : [];
			return {
				isEmpty:
					fields.length > 0 &&
					fields.every( ( field ) =>
						isFieldEmpty( select, field, blockContext )
					),
				// The same array as long as the post is in the same states.
				states:
					postId && postType
						? getSettings()[ contentStatesKey ]?.selectStates(
								select,
								postType,
								postId
							)
						: undefined,
				// One text, because a new array would be a change.
				designedNames: getNamesOfDesignedState( select, designed ),
			};
		},
		[ clientId, postId, postType, canBeEmpty, blockContext ]
	);
	const all = [
		...( states ?? NOTHING ),
		...( isFirstInList ? [ '-first' ] : [] ),
		...( designedNames ? designedNames.split( ' ' ) : [] ),
	];
	const isHidden = isHiddenInPost( attributes, all );
	return {
		'data-wp-state':
			[
				...getNamesOfContentStates( attributes ).filter( ( name ) =>
					isInContentState( name, all )
				),
				// A state of the block, and not of the post.
				...( isEmpty ? [ '-empty' ] : [] ),
			]
				.map( ( name ) => name.slice( 1 ) )
				.join( ' ' ) || undefined,
		// Without a post, as in a template, there would be no other way to find the block. While someone
		// designs a state, the canvas looks like the site, and the panel lists what is hidden.
		className: isHidden
			? `is-hidden-in-state${
					postId || designedNames ? '' : ' is-without-post'
				}`
			: undefined,
	};
}

/**
 * Remembers which post the selected block shows. The sidebar needs it, and is not around the block.
 *
 * @param props          Component props.
 * @param props.clientId The selected block.
 */
function SelectedPost( { clientId }: { clientId: string } ) {
	const { postId, postType } = useContext( BlockContext ) as {
		postId?: number;
		postType?: string;
	};
	const registry = useRegistry();
	const { setSelectedPost } = unlock( useDispatch( blockEditorStore ) );
	useLayoutEffect( () => {
		const current = unlock(
			registry.select( blockEditorStore )
		).getSelectedPost();
		// Most of the time, the next block shows the same one.
		if (
			getContentStates().length > 0 &&
			( current.postId !== postId || current.postType !== postType )
		) {
			setSelectedPost( { postId, postType } );
		}
	}, [ clientId, postId, postType, registry, setSelectedPost ] );
	return null;
}

export default {
	edit: SelectedPost,
	useBlockProps,
	attributeKeys: [ 'style', 'metadata' ],
	hasSupport: () => true,
	isMatch: ( attributes: Record< string, unknown > ) =>
		hasContentStates( attributes as BlockAttributes ) ||
		hasStylesWithoutFields( attributes as BlockAttributes ),
};
