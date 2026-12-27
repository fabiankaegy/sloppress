import { describe, expect, it } from 'vitest';
import { generateCustomProperties } from '../core/render';

const getCSS = ( palette: any, blockPalette?: any ) =>
	generateCustomProperties(
		{
			settings: {
				color: { palette },
				blocks: {
					'core/paragraph': { color: { palette: blockPalette } },
				},
			},
			styles: {},
		} as any,
		{ 'core/paragraph': { name: 'core/paragraph', selector: 'p' } } as any
	);
const base = { slug: 'base', name: 'Base', color: '#fff' };
const accent = { slug: 'accent', name: 'Accent', color: '#f00' };

// The same cases are in `wpThemeJson.php`.
describe( 'Colors with a value for dark mode', () => {
	it( 'has the dark ones after the light ones, and only those with a value', () => {
		expect(
			getCSS(
				{ theme: [ { ...base, dark: '#111' }, accent ] },
				{ theme: [ { ...base, color: '#eee', dark: '#222' } ] }
			)
		).toBe(
			':root{--wp--preset--color--base: #fff;--wp--preset--color--accent: #f00;}p{--wp--preset--color--base: #eee;}@supports (color: light-dark(red, red)){:where(:root){color-scheme: light dark;}:root{--wp--preset--color--base: light-dark(#fff, #111);}p{--wp--preset--color--base: light-dark(#eee, #222);}}'
		);
	} );

	it( 'adds nothing for other palettes', () => {
		expect( getCSS( { theme: [ accent ] } ) ).not.toContain(
			'color-scheme'
		);
	} );

	it( 'does not keep the dark value of a color that someone replaced', () => {
		expect(
			getCSS( {
				theme: [ { ...base, dark: '#111' } ],
				custom: [ { ...base, color: '#ff0' } ],
			} )
		).not.toContain( 'light-dark' );
	} );
} );
