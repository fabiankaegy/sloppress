import { describe, expect, it } from 'vitest';
import {
	formatStyleValue,
	getLocalStyle,
	getStylePath,
	getStyleValue,
	getSwatch,
} from '../style-values';

const features = {
	color: {
		palette: {
			theme: [ { slug: 'accent', name: 'Accent', color: '#ffee58' } ],
		},
	},
	spacing: { spacingSizes: [ { slug: '40', name: 'Medium' } ] },
};

describe( 'Values of styles', () => {
	it( 'finds the value of a control, also in an attribute of its own', () => {
		const style = getLocalStyle( {
			textColor: 'accent',
			style: { typography: { fontSize: '2rem' } },
		} );
		expect(
			getStyleValue( style, getStylePath( 'typography', 'Color' )! )
		).toBe( 'var:preset|color|accent' );
		expect(
			getStyleValue( style, getStylePath( 'typography', 'Size' )! )
		).toBe( '2rem' );
		expect(
			getStylePath( 'typography', 'Something else' )
		).toBeUndefined();
	} );

	it.each( [
		[ 'var:preset|color|accent', 'Accent' ],
		[ 'var(--wp--preset--color--accent)', 'Accent' ],
		[ 'var:preset|color|gone', 'gone' ],
		[ { top: '20px', bottom: '20px' }, '20px' ],
		[ { top: 'var:preset|spacing|40' }, 'Medium' ],
		[ { top: '20px', left: '10px' }, '20px / 10px' ],
		[ 1.4, '1.4' ],
	] )( 'says %j in words', ( value, text ) => {
		expect( formatStyleValue( value, features ) ).toBe( text );
	} );

	it.each( [
		[ { top: '20px', bottom: '10px', left: '5px' } ],
		[ 'clamp(1rem, 2vw, 2rem)' ],
		[ undefined ],
	] )( 'leaves out %j, which has no short name', ( value ) => {
		expect( formatStyleValue( value, features ) ).toBeUndefined();
	} );

	it( 'shows the color of a preset, and any other color', () => {
		expect( getSwatch( 'var:preset|color|accent', features ) ).toBe(
			'#ffee58'
		);
		expect( getSwatch( '#123456', features ) ).toBe( '#123456' );
	} );
} );
