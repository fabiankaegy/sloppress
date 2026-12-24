import { isValidByEnum, isValidByType } from './parser/get-block-attributes';
import type { BlockType } from '../types';

/**
 * Returns what the comment of a block has, but the block type does not know: attributes without
 * a definition, and values that do not fit theirs.
 *
 * An attribute with `source: 'unknown'` holds them, so that they stay with the block until it is
 * saved, also in a copy of it.
 *
 * @param blockType         Block type.
 * @param commentAttributes Attributes from the block comment.
 *
 * @return The attributes, or undefined if there are none.
 */
export function getUnknownAttributes(
	blockType: BlockType,
	commentAttributes: Record< string, unknown >
): Record< string, unknown > | undefined {
	const unknown = Object.entries( commentAttributes ).filter(
		( [ key, value ] ) => {
			const schema = Object.hasOwn( blockType.attributes, key )
				? blockType.attributes[ key ]
				: undefined;
			return (
				! schema ||
				( schema.source === undefined &&
					! (
						isValidByType( value, schema.type ) &&
						isValidByEnum( value, schema.enum )
					) )
			);
		}
	);
	return unknown.length ? Object.fromEntries( unknown ) : undefined;
}

/**
 * Adds these attributes to those for the block comment again. A value that the block has now
 * replaces an unknown one.
 *
 * @param blockType  Block type.
 * @param attributes Attributes from in-memory block data.
 * @param known      Attributes for the block comment.
 *
 * @return Attributes for the block comment.
 */
export function addUnknownAttributes(
	blockType: BlockType,
	attributes: Record< string, unknown >,
	known: Record< string, unknown >
): Record< string, unknown > {
	const name = Object.entries( blockType.attributes ?? {} ).find(
		( [ , { source } ] ) => source === 'unknown'
	)?.[ 0 ];
	// The first `known` is for the order, and the second one for the values.
	return name && attributes[ name ]
		? { ...known, ...( attributes[ name ] as object ), ...known }
		: known;
}
