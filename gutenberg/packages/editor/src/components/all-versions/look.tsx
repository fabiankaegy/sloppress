import { BlockContextProvider, BlockPreview } from '@wordpress/block-editor';
import type { Block } from '@wordpress/blocks';
import { useLayoutEffect, useMemo, useRef } from '@wordpress/element';
import { watchDocument, type CopiedDocument } from './copy-document';
import type { PostContent } from './get-versions';

/**
 * Returns the context for blocks that show the data of a post. With the ID of a query, they can
 * not change it: whoever edits a card does not want to rename an article.
 */
export const useContentContext = ( content?: PostContent ) => {
	const { id, postType } = content ?? {};
	return useMemo(
		() => ( id ? { postId: id, postType, queryId: 0 } : {} ),
		[ id, postType ]
	);
};

/**
 * Renders the blocks out of sight, for versions whose blocks have other attributes than those in
 * the canvas. Their frames are copies of this one.
 *
 * @param props
 * @param props.name     What the blocks look like.
 * @param props.blocks   The blocks.
 * @param props.width    The width of the screen.
 * @param props.content  The post that they show.
 * @param props.onChange Gets the document once it is there, and nothing when it goes away.
 */
export default function Look( {
	name,
	blocks,
	width,
	content,
	onChange,
}: {
	name: string;
	blocks: Block[];
	width: number;
	content?: PostContent;
	onChange: ( name: string, copied?: CopiedDocument ) => void;
} ) {
	const ref = useRef< HTMLDivElement >( null );
	useLayoutEffect( () => {
		let frame = 0;
		let copied: CopiedDocument | undefined;
		const connect = () => {
			const target =
				ref.current?.querySelector( 'iframe' )?.contentDocument;
			if ( target?.querySelector( '.is-root-container [data-block]' ) ) {
				copied = watchDocument( target );
				onChange( name, copied );
			} else {
				frame = window.requestAnimationFrame( connect );
			}
		};
		connect();
		return () => {
			window.cancelAnimationFrame( frame );
			copied?.stop();
			onChange( name );
		};
	}, [ name, onChange ] );
	return (
		<div
			ref={ ref }
			className="editor-all-versions__look"
			style={ { width } }
			aria-hidden="true"
			inert
		>
			<BlockContextProvider value={ useContentContext( content ) }>
				<BlockPreview blocks={ blocks } viewportWidth={ width } />
			</BlockContextProvider>
		</div>
	);
}
