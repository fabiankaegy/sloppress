import { select } from '@wordpress/data';
import type { Block } from '@wordpress/blocks';
import type { RichTextValue } from '@wordpress/rich-text';
import { blockEditorStore } from '../block-editor-store';
import { unlock } from '../lock-unlock';

const cache = new WeakMap< Block, Array< RichTextValue | undefined > >();

/**
 * Returns the values of all rich texts in a block. Only the block editor can find them.
 *
 * @param block The block.
 */
export default function getRichTextValuesCached(
	block: Block
): Array< RichTextValue | undefined > {
	if ( ! cache.has( block ) ) {
		cache.set(
			block,
			unlock( select( blockEditorStore ) ).getRichTextValues( [ block ] )
		);
	}
	// Set above when missing.
	return cache.get( block )!;
}
