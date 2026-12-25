import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';
import { ADMIN_THEME_COLORS } from '../../../packages/admin-ui/src/admin-theme-colors';
import { buildAccentRamp } from '../../../packages/theme/src/color-ramps';
import { getColorString } from '../../../packages/theme/src/color-ramps/lib/color-utils';
import { DEFAULT_RAMPS } from '../../../packages/theme/src/color-ramps/lib/default-ramps';

function hexToHsl( hex: string ): [ number, number, number ] {
	const r = parseInt( hex.slice( 1, 3 ), 16 ) / 255;
	const g = parseInt( hex.slice( 3, 5 ), 16 ) / 255;
	const b = parseInt( hex.slice( 5, 7 ), 16 ) / 255;
	const max = Math.max( r, g, b );
	const min = Math.min( r, g, b );
	const l = ( max + min ) / 2;
	if ( max === min ) {
		return [ 0, 0, l * 100 ];
	}
	const d = max - min;
	const s = l > 0.5 ? d / ( 2 - max - min ) : d / ( max + min );
	let h = 0;
	if ( max === r ) {
		h = ( g - b ) / d + ( g < b ? 6 : 0 );
	} else if ( max === g ) {
		h = ( b - r ) / d + 2;
	} else {
		h = ( r - g ) / d + 4;
	}
	return [ h * 60, s * 100, l * 100 ];
}

function hslToRgbCoords(
	h: number,
	s: number,
	l: number
): [ number, number, number ] {
	const sNorm = s / 100;
	const lNorm = l / 100;
	const c = ( 1 - Math.abs( 2 * lNorm - 1 ) ) * sNorm;
	const x = c * ( 1 - Math.abs( ( ( h / 60 ) % 2 ) - 1 ) );
	const m = lNorm - c / 2;
	let r = 0;
	let g = 0;
	let b = 0;
	if ( h < 60 ) {
		[ r, g, b ] = [ c, x, 0 ];
	} else if ( h < 120 ) {
		[ r, g, b ] = [ x, c, 0 ];
	} else if ( h < 180 ) {
		[ r, g, b ] = [ 0, c, x ];
	} else if ( h < 240 ) {
		[ r, g, b ] = [ 0, x, c ];
	} else if ( h < 300 ) {
		[ r, g, b ] = [ x, 0, c ];
	} else {
		[ r, g, b ] = [ c, 0, x ];
	}
	return [ r + m, g + m, b + m ];
}

function legacyTriplet( h: number, s: number, l: number ): [ string, string ] {
	const [ r, g, b ] = hslToRgbCoords( h, s, l );
	const rgb = [ r, g, b ].map( ( n ) => Math.round( n * 255 ) ).join( ', ' );
	const hex = getColorString( `color(srgb ${ r } ${ g } ${ b })` );
	return [ hex, rgb ];
}

function parsePhpRamps(): Record< string, string[] > {
	const phpPath = fileURLToPath(
		new URL(
			'../../../../src/wp-includes/admin-design.php',
			import.meta.url
		)
	);
	const php = readFileSync( phpPath, 'utf8' );
	const tableMatch = php.match( /\$ramps\s*=\s*array\(([\s\S]*?)\n\t\);/ );
	if ( ! tableMatch ) {
		throw new Error( 'Could not find $ramps in admin-design.php' );
	}
	const result: Record< string, string[] > = {};
	const rowRe = /'([\w-]+)'\s*=>\s*array\(([^)]+)\)/g;
	for ( const match of tableMatch[ 1 ].matchAll( rowRe ) ) {
		result[ match[ 1 ] ] = Array.from(
			match[ 2 ].matchAll( /'([^']*)'/g ),
			( m: RegExpExecArray ) => m[ 1 ]
		);
	}
	return result;
}

describe( 'admin-design.php brand color ramps', () => {
	it( 'matches buildAccentRamp() for every core admin color scheme', () => {
		const phpRamps = parsePhpRamps();
		const expectedNames = Array.from( ADMIN_THEME_COLORS.keys() ).sort();
		expect( Object.keys( phpRamps ).sort() ).toEqual( expectedNames );

		for ( const [ name, { primary } ] of ADMIN_THEME_COLORS ) {
			const [ h, s, l ] = hexToHsl( primary );
			const [ baseHex, baseRgb ] = legacyTriplet( h, s, l );
			const [ d10Hex, d10Rgb ] = legacyTriplet(
				h,
				s,
				Math.max( 0, l - 5 )
			);
			const [ d20Hex, d20Rgb ] = legacyTriplet(
				h,
				s,
				Math.max( 0, l - 10 )
			);
			const { ramp } = buildAccentRamp(
				'primary',
				primary,
				DEFAULT_RAMPS.background
			);

			expect( phpRamps[ name ], `scheme ${ name }` ).toEqual( [
				baseHex,
				baseRgb,
				d10Hex,
				d10Rgb,
				d20Hex,
				d20Rgb,
				ramp.surface1,
				ramp.surface4,
				ramp.bgFill1,
				ramp.bgFill2,
				ramp.fgFill,
				ramp.fgSurface3,
				ramp.fgSurface4,
				ramp.stroke1,
				ramp.stroke3,
				ramp.stroke4,
			] );
		}
	} );
} );
