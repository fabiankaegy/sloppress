import { useInstanceId } from '@wordpress/compose';
import { useSelect } from '@wordpress/data';
import { useMemo } from '@wordpress/element';
import { getChildLayoutStyles } from '../../hooks/layout-child';
import { useStyleOverride } from '../../hooks/utils';
import type { Layout } from '../../layouts/types';
import { store as blockEditorStore } from '../../store';
import { contentStatesKey } from '../../store/private-keys';
import type { BlockAttributes } from '../../store/types';
import {
	getStatesOfSingleBlock,
	isInContentState,
} from '../../utils/content-states';
import { unlock } from '../../lock-unlock';

interface ListedPost {
	postType: string;
	postId: number;
	isFirstInList: boolean;
}

interface Spans {
	columnSpan?: number;
	rowSpan?: number;
}

/**
 * Returns the sizes that a card has in the states of its post, in the order of their styles.
 *
 * @param card            The card.
 * @param card.name       Name of the block type.
 * @param card.attributes Attributes of the block.
 */
const getSpansInStates = ( {
	name: blockName,
	attributes,
}: {
	name: string;
	attributes: BlockAttributes;
} ) =>
	getStatesOfSingleBlock( blockName, attributes.style ).flatMap(
		( { name } ) => {
			const layout = (
				attributes.style as
					Record< string, { layout?: Spans } | undefined > | undefined
			 )?.[ name ]?.layout;
			return layout?.columnSpan || layout?.rowSpan
				? [ { name, ...layout } ]
				: [];
		}
	);

/**
 * Gives the items of a list the size that their card has in a state, such as two columns for the
 * first one. The card has it in its styles, but the item around it is what is in the grid.
 *
 * Mirror of `_wp_get_class_of_list_item()`.
 *
 * @param clientId     The block that lists the posts.
 * @param layout       Its layout.
 * @param posts        The posts.
 * @param activePostId The one that people edit.
 *
 * @return The classes of the items that have another size, by the ID of the post.
 */
export default function useListItemSpans(
	clientId: string,
	layout: Layout | undefined,
	posts: ListedPost[] | undefined,
	activePostId: number | undefined
): Record< number, string > {
	const isGrid = layout?.type === 'grid';
	// Text, so that the result is the same as long as nothing changes.
	const spans = useSelect(
		( select ) => {
			if ( ! isGrid || ! posts ) {
				return '[]';
			}
			const { getBlocks, getDesignedStateOfPosts, getSettings } = unlock(
				select( blockEditorStore )
			);
			const inStates = getBlocks( clientId ).flatMap( getSpansInStates );
			if ( ! inStates.length ) {
				return '[]';
			}
			const designed = getDesignedStateOfPosts( clientId );
			return JSON.stringify(
				posts.flatMap( ( { postId, postType, isFirstInList } ) => {
					const states = [
						...( getSettings()[ contentStatesKey ]?.selectStates(
							select,
							postType,
							postId
						) ?? [] ),
						...( isFirstInList ? [ '-first' ] : [] ),
						...( designed && postId === activePostId
							? [ designed ]
							: [] ),
					];
					const span: Spans = {};
					for ( const { name, columnSpan, rowSpan } of inStates ) {
						if ( isInContentState( name, states ) ) {
							span.columnSpan = columnSpan ?? span.columnSpan;
							span.rowSpan = rowSpan ?? span.rowSpan;
						}
					}
					return span.columnSpan || span.rowSpan
						? [ [ postId, span ] ]
						: [];
				} )
			);
		},
		[ isGrid, posts, clientId, activePostId ]
	);
	const instanceId = useInstanceId( useListItemSpans );
	const { columnCount, minimumColumnWidth } = layout ?? {};
	const { classes, css } = useMemo( () => {
		const rules: Record< string, string > = {};
		const classNames: Record< number, string > = {};
		for ( const [ postId, { columnSpan, rowSpan } ] of JSON.parse(
			spans
		) as [ number, Spans ][] ) {
			const className = `wp-container-content-list-${ instanceId }-${
				columnSpan ?? 0
			}-${ rowSpan ?? 0 }`;
			const rule = getChildLayoutStyles( {
				selector: `.${ className }`,
				layout: {
					columnSpan:
						columnSpan && columnCount
							? Math.min( columnSpan, columnCount )
							: columnSpan,
					rowSpan,
				},
				parentLayout: { columnCount, minimumColumnWidth },
			} );
			classNames[ postId ] = className;
			// A list with a fixed number of columns has only one on a phone.
			rules[ className ] =
				columnCount && ! minimumColumnWidth
					? `@media not all and (max-width: 600px) { ${ rule } }`
					: rule;
		}
		return { classes: classNames, css: Object.values( rules ).join( '' ) };
	}, [ spans, instanceId, columnCount, minimumColumnWidth ] );
	useStyleOverride( { css } );
	return classes;
}
