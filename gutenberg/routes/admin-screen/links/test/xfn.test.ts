import { describe, expect, it } from 'vitest';
import { changeRel, ME } from '../xfn';

describe( 'changeRel', () => {
	it( 'adds and removes a word', () => {
		expect( changeRel( '', 'met', true ) ).toBe( 'met' );
		expect( changeRel( 'met  muse', 'met', false ) ).toBe( 'muse' );
		expect( changeRel( 'met', 'met', true ) ).toBe( 'met' );
	} );

	it( 'keeps only one answer when the others are wrong then', () => {
		expect( changeRel( 'friend met', 'contact', true ) ).toBe(
			'met contact'
		);
		expect( changeRel( 'muse', 'crush', true ) ).toBe( 'muse crush' );
	} );

	it( 'rules out everyone else for the own address', () => {
		expect( changeRel( 'friend met kin', ME, true ) ).toBe( ME );
	} );

	it( 'keeps words that are not from XFN', () => {
		expect( changeRel( 'nofollow friend', ME, true ) ).toBe(
			'nofollow me'
		);
	} );
} );
