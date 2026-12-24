import type { ComponentType } from 'react';
import { BlockControls } from '@wordpress/block-editor';
import type { BlockEditProps } from '@wordpress/blocks';
import { createHigherOrderComponent } from '@wordpress/compose';
import { useSelect } from '@wordpress/data';
import { addFilter } from '@wordpress/hooks';
import { PostTitleActionsControls } from '../components/post-title-actions';
import { store as editorStore } from '../store';

type TitleEditProps = BlockEditProps< Record< string, unknown > > & {
	name: string;
	context: { postId?: number | string; postType?: string };
};

function PostTitleControls( { context }: Pick< TitleEditProps, 'context' > ) {
	const isCurrentPost = useSelect(
		( select ) => {
			const { getCurrentPostId, getCurrentPostType } =
				select( editorStore );
			return (
				context.postId === getCurrentPostId() &&
				context.postType === getCurrentPostType()
			);
		},
		[ context.postId, context.postType ]
	);
	return (
		isCurrentPost && (
			<BlockControls group="other">
				<PostTitleActionsControls />
			</BlockControls>
		)
	);
}

/**
 * Adds the actions of the title to the toolbar of the Title block.
 */
const withPostTitleActions = createHigherOrderComponent(
	( BlockEdit: ComponentType< TitleEditProps > ) =>
		( props: TitleEditProps ) => (
			<>
				<BlockEdit key="edit" { ...props } />
				{ props.name === 'core/post-title' && props.isSelected && (
					<PostTitleControls context={ props.context } />
				) }
			</>
		),
	'withPostTitleActions'
);

addFilter(
	'editor.BlockEdit',
	'core/editor/with-post-title-actions',
	withPostTitleActions
);
