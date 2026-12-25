import { __, sprintf } from '@wordpress/i18n';
import type { FontStyle } from './types';

const getWeights = (): Record< string, string > => ( {
	100: __( 'Thin' ),
	200: __( 'Extra light' ),
	300: __( 'Light' ),
	400: __( 'Regular' ),
	normal: __( 'Regular' ),
	500: __( 'Medium' ),
	600: __( 'Semi bold' ),
	700: __( 'Bold' ),
	bold: __( 'Bold' ),
	800: __( 'Extra bold' ),
	900: __( 'Black' ),
} );

/**
 * Returns the name of a style, such as "Bold italic".
 *
 * @param face        The style.
 * @param face.style  The value for CSS.
 * @param face.weight The value for CSS.
 */
export function getStyleName( {
	style,
	weight,
}: Pick< FontStyle, 'style' | 'weight' > ): string {
	const [ from, to ] = weight.split( ' ' );
	const name = to
		? sprintf(
				/* translators: 1: The lightest weight of a font, such as 100. 2: The boldest one, such as 900. */
				__( 'Variable, %1$s to %2$s' ),
				from,
				to
			)
		: ( getWeights()[ weight ] ?? weight );
	if ( style === 'normal' ) {
		return name;
	}
	if ( style !== 'italic' ) {
		return `${ name } ${ style }`;
	}
	return name === getWeights()[ 400 ]
		? __( 'Italic' )
		: sprintf(
				/* translators: %s: The weight of a font, such as "Bold". */
				__( '%s italic' ),
				name
			);
}

/**
 * Checks whether two lists have the same styles.
 *
 * @param a The keys of the styles.
 * @param b Other ones.
 */
export const isSameStyles = ( a: string[], b: string[] ) =>
	a.length === b.length && a.every( ( key ) => b.includes( key ) );
