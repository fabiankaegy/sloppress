import { createBlock, getBlockType } from '@wordpress/blocks';
import type { Block } from '@wordpress/blocks';
import { useDispatch, useSelect } from '@wordpress/data';
import { useMemo } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';
import { store as blockEditorStore } from '../../store';
import { getParsedPattern } from '../../store/utils';
import { unlock } from '../../lock-unlock';
import { carryContent } from './carry-content';
import { carrySlots } from './carry-slots';
import { getContentBlocks, getPatternRef, isComponent } from './groups';
import type { BlockPattern, ParsedBlockPattern } from '../../store/types';
import type { OptionValues } from './types';

// What inserting a pattern adds to its first block.
const getMetadata = ( { attributes }: Block ) =>
	attributes.metadata as
		{ patternName?: string; categories?: string[] } | undefined;

/**
 * Returns the name of the pattern that a block is from, if any.
 *
 * @param block The block.
 */
function getPatternName( block: Block ) {
	const { name, attributes } = block;
	if ( name !== 'core/block' ) {
		return getMetadata( block )?.patternName;
	}
	return typeof attributes.ref === 'number'
		? `core/block/${ attributes.ref }`
		: ( attributes.ref as string | undefined );
}

/**
 * Says what kinds of blocks have no place for their content.
 *
 * @param lost The blocks.
 */
function getNote( lost: Block[] ) {
	if ( ! lost.length ) {
		return;
	}
	const counts = new Map< string, number >();
	for ( const { name } of lost ) {
		const title = getBlockType( name )!.title;
		counts.set( title, ( counts.get( title ) ?? 0 ) + 1 );
	}
	return sprintf(
		/* translators: %s: names of blocks, for example "Heading, Image (2)". */
		__( 'No place for: %s' ),
		Array.from( counts, ( [ title, count ] ) =>
			count > 1 ? `${ title } (${ count })` : title
		).join( ', ' )
	);
}

/**
 * Replaces a block with another pattern, and keeps the content.
 *
 * @param clientId The block. Without one, there is nothing to replace.
 */
export function useReplacement( clientId?: string ) {
	const { replaceBlocks } = useDispatch( blockEditorStore );
	const { createSuccessNotice } = useDispatch( noticesStore );

	const { block, current } = useSelect(
		( select ): { block?: Block; current?: BlockPattern } => {
			const { getBlock, getPatternBySlug } = unlock(
				select( blockEditorStore )
			);
			const selected: Block | null = clientId && getBlock( clientId );
			const name = selected && getPatternName( selected );
			return {
				block: selected ?? undefined,
				// Patterns may still be loading when the list opens.
				current: name && getPatternBySlug( name ),
			};
		},
		[ clientId ]
	);

	return useMemo( () => {
		if ( ! clientId || ! block ) {
			return;
		}
		const from =
			block.name === 'core/block' ? block.innerBlocks : [ block ];
		const original = current
			? getContentBlocks( getParsedPattern( current ) )
			: [];

		const getReplacement = (
			pattern: ParsedBlockPattern,
			options?: OptionValues
		) => {
			const isInstance = isComponent( pattern );
			const carried = carrySlots(
				isInstance
					? ( block.attributes.slots as string | undefined )
					: undefined,
				from,
				getContentBlocks( pattern )
			);
			const { blocks, overrides, lost } = carryContent(
				carried.from,
				original,
				carried.to,
				isInstance
			);
			return {
				blocks: isInstance
					? [
							createBlock( 'core/block', {
								ref: getPatternRef( pattern ),
								options,
								content: Object.keys( overrides ).length
									? overrides
									: undefined,
								slots: carried.slots,
							} ),
						]
					: blocks,
				lost,
			};
		};

		const notes = new Map< string, string | undefined >();
		return {
			patternName: getPatternName( block ),
			category:
				getMetadata( block )?.categories?.[ 0 ] ??
				current?.categories?.[ 0 ],
			getBlocks: (
				pattern: ParsedBlockPattern,
				options?: OptionValues
			) => getReplacement( pattern, options ).blocks,
			/**
			 * Says what a pattern has no place for, if anything.
			 *
			 * @param pattern The pattern.
			 */
			getNote: ( pattern: ParsedBlockPattern ) => {
				const { name } = pattern;
				if ( ! notes.has( name ) ) {
					notes.set(
						name,
						getNote( getReplacement( pattern ).lost )
					);
				}
				return notes.get( name );
			},
			replace: (
				pattern: ParsedBlockPattern,
				options?: OptionValues
			) => {
				const { blocks, lost } = getReplacement( pattern, options );
				replaceBlocks( clientId, blocks, null, 0, {
					patternName: pattern.name,
				} );
				createSuccessNotice(
					lost.length
						? sprintf(
								/* translators: %d: number of blocks. */
								_n(
									'Design changed. There was no place for the content of %d block.',
									'Design changed. There was no place for the content of %d blocks.',
									lost.length
								),
								lost.length
							)
						: __( 'Design changed.' ),
					{ type: 'snackbar', id: 'inserter-notice' }
				);
			},
		};
	}, [ clientId, block, current, replaceBlocks, createSuccessNotice ] );
}
