import { store as blockEditorStore } from '../../store';
import type { TreeBlock } from '../../store/types';
import { unlock } from '../../lock-unlock';

/**
 * Returns the blocks that show the same post, in the order of the page.
 *
 * @param select   The select function.
 * @param clientId One of them.
 */
export default function getBlocksOfPost(
	select: ( store: typeof blockEditorStore ) => object,
	clientId: string
): TreeBlock[] {
	const { getBlocks, getPostScope } = unlock( select( blockEditorStore ) );
	const scope = getPostScope( clientId );
	const collect = ( blocks: TreeBlock[] ): TreeBlock[] =>
		blocks.flatMap( ( block ) => [
			...( getPostScope( block.clientId ) === scope ? [ block ] : [] ),
			...collect( block.innerBlocks ),
		] );
	return collect( getBlocks( scope ) );
}
