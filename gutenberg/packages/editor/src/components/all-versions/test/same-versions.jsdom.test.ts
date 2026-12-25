import { describe, expect, it } from 'vitest';
import type { Version, VersionGroup } from '../get-versions';
import { getScale } from '../get-scale';
import {
	getSameVersions,
	isIdentical,
	looksSame,
	type Snapshot,
} from '../same-versions';

const text = ( overrides: Partial< Snapshot[ number ] > = {} ): Snapshot => [
	{
		name: 'P',
		look: 'black',
		center: 0,
		width: 300,
		isFull: false,
		sizes: [ 20 ],
		...overrides,
	},
];

const getGroup = ( name: string, ...keys: string[] ): VersionGroup => ( {
	name,
	label: name,
	versions: keys.map( ( key ) => ( { key } ) as Version ),
} );

describe( 'looksSame', () => {
	it( 'ignores what fluid sizes change a little', () => {
		expect( looksSame( text(), text( { sizes: [ 17 ] } ) ) ).toBe( true );
		expect( isIdentical( text(), text( { sizes: [ 17 ] } ) ) ).toBe(
			false
		);
		expect( isIdentical( text(), text() ) ).toBe( true );
	} );

	it( 'finds other sizes, colors, places and blocks', () => {
		expect( looksSame( text(), text( { sizes: [ 32 ] } ) ) ).toBe( false );
		expect( looksSame( text(), text( { look: 'red' } ) ) ).toBe( false );
		expect( looksSame( text(), text( { center: 90 } ) ) ).toBe( false );
		expect( looksSame( text(), [ ...text(), ...text() ] ) ).toBe( false );
	} );

	it( 'does not mind that the whole component is wider', () => {
		expect(
			looksSame(
				text( { width: 1600, isFull: true } ),
				text( { width: 1000, isFull: true } )
			)
		).toBe( true );
		expect(
			looksSame( text( { width: 1600 } ), text( { width: 1000 } ) )
		).toBe( false );
	} );
} );

describe( 'getSameVersions', () => {
	const sizes = getGroup( 'sizes', 'wide', 'Desktop', 'Tablet', 'Mobile' );
	const large = text( { sizes: [ 40 ] } );

	it( 'merges sizes with those next to them', () => {
		expect(
			getSameVersions(
				[ sizes ],
				{
					wide: text(),
					Desktop: text(),
					Tablet: large,
					Mobile: large,
				},
				'Desktop'
			)
		).toEqual( { wide: 'Desktop', Mobile: 'Tablet' } );
	} );

	it( 'does not merge over a size that looks different', () => {
		expect(
			getSameVersions(
				[ sizes ],
				{
					wide: large,
					Desktop: text(),
					Tablet: large,
					Mobile: text(),
				},
				'Desktop'
			)
		).toEqual( {} );
	} );

	it( 'always shows a size that someone designed', () => {
		expect(
			getSameVersions(
				[ sizes ],
				{
					wide: text(),
					Desktop: text(),
					Tablet: text(),
					Mobile: text(),
				},
				'Desktop',
				[ 'Tablet' ]
			)
		).toEqual( { wide: 'Desktop', Mobile: 'Tablet' } );
	} );

	it( 'finds states and choices that change nothing', () => {
		expect(
			getSameVersions(
				[ sizes, getGroup( 'states', 'open', 'current' ) ],
				{ Desktop: text(), open: text(), current: large },
				'Desktop'
			)
		).toEqual( { open: 'Desktop' } );
	} );
} );

describe( 'getScale', () => {
	const card = { width: 400, around: 48 };

	it( 'keeps the real size where it needs no other row', () => {
		expect( getScale( [ card, card ], 1000, 24, true ) ).toBe( 1 );
	} );

	it( 'is a little smaller to save a row', () => {
		expect( getScale( [ card, card, card ], 1200, 24, true ) ).toBe( 0.84 );
	} );

	it( 'does not get too small for that', () => {
		expect( getScale( Array( 5 ).fill( card ), 1000, 24, true ) ).toBe( 1 );
	} );

	it( 'fits a version that is wider than the space', () => {
		expect(
			getScale( [ { width: 1600, around: 0 } ], 320, 24, false )
		).toBe( 0.2 );
	} );
} );
