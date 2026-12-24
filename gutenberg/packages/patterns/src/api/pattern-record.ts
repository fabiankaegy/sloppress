import { parse } from '@wordpress/blocks';
import type { Block } from '@wordpress/blocks';
import { store as coreStore } from '@wordpress/core-data';
import type { select as globalSelect } from '@wordpress/data';

interface PatternRecord {
	blocks?: Block[];
	content?: string | ( () => string ) | { raw?: string };
}

/**
 * Returns the record of a synced pattern, the same one that its instances show.
 *
 * @param select The function that `useSelect` passes on.
 * @param ref    ID or slug of the pattern.
 *
 * @return The record, or `undefined` while it loads.
 */
export function getPatternRecord(
	select: typeof globalSelect,
	ref: string | number
) {
	const { hasEntityRecord, getEditedEntityRecord, getEntityRecord } =
		select( coreStore );
	return (
		hasEntityRecord( 'postType', 'wp_block', ref )
			? getEditedEntityRecord( 'postType', 'wp_block', ref )
			: getEntityRecord( 'postType', 'wp_block', ref, {
					context: 'view',
				} )
	) as PatternRecord | undefined;
}

export function getRecordBlocks( {
	blocks,
	content,
}: PatternRecord = {} ): Block[] {
	const raw = typeof content === 'object' ? content.raw : content;
	return blocks ?? ( typeof raw === 'string' ? parse( raw ) : [] );
}
