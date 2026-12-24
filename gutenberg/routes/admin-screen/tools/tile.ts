/**
 * Returns the color of something without an icon. It is always the same for a name.
 *
 * @param name The name.
 * @return The hue, from 0 to 359.
 */
export function getHue( name: string ): number {
	let hash = 0;
	for ( const character of name ) {
		hash = ( hash * 31 + character.codePointAt( 0 )! ) % 360;
	}
	return hash;
}

/**
 * Returns two letters for a name: the first ones of its first two words, or of its only one.
 *
 * @param name The name.
 */
export function getInitials( name: string ): string {
	const words = name.match( /[\p{L}\p{N}]+/gu ) ?? [];
	const letters =
		words.length > 1
			? words.slice( 0, 2 ).map( ( word ) => Array.from( word )[ 0 ] )
			: Array.from( words[ 0 ] ?? '' ).slice( 0, 2 );
	return letters.join( '' ).toUpperCase();
}
