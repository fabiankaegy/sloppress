/**
 * Returns the name that somebody gave to the block.
 *
 * @param attributes
 */
export function getOwnName( attributes: Record< string, any > | null ) {
	const name = attributes?.metadata?.name;
	return typeof name === 'string' && name ? name : undefined;
}
