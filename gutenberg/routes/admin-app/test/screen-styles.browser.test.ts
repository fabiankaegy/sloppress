import { afterEach, describe, expect, it } from 'vitest';
import { preloadStyles, rememberStyles, showStyles } from '../screen-styles';

const getVariable = ( name: string ) =>
	window.getComputedStyle( document.body ).getPropertyValue( name );

const parse = ( head: string ) =>
	new DOMParser().parseFromString(
		`<!DOCTYPE html><head>${ head }</head>`,
		'text/html'
	);

describe( 'the styles of a screen', () => {
	afterEach( () => {
		document
			.querySelectorAll( '[data-test], #test-styles' )
			.forEach( ( element ) => element.remove() );
	} );

	it( 'are only on while it is open, and those of scripts stay', async () => {
		document.head.insertAdjacentHTML(
			'beforeend',
			'<style data-test>body { --test-first: 1; }</style><style data-test>body { --test-both: 1; }</style>'
		);
		const first = rememberStyles();
		document.head.insertAdjacentHTML(
			'beforeend',
			'<style data-test>body { --test-script: 1; }</style>'
		);

		const second = await preloadStyles(
			parse(
				'<style data-test>body { --test-both: 1; }</style><style data-test>body { --test-second: 1; }</style>'
			)
		);
		expect( second ).toHaveLength( 2 );
		expect( first ).toContain( second[ 0 ] );
		expect( getVariable( '--test-second' ) ).toBe( '' );
		expect( getVariable( '--test-first' ) ).toBe( '1' );

		showStyles( second );
		expect( getVariable( '--test-second' ) ).toBe( '1' );
		expect( getVariable( '--test-first' ) ).toBe( '' );
		expect( getVariable( '--test-both' ) ).toBe( '1' );
		expect( getVariable( '--test-script' ) ).toBe( '1' );

		showStyles( first );
		expect( getVariable( '--test-second' ) ).toBe( '' );
		expect( getVariable( '--test-first' ) ).toBe( '1' );
	} );
} );
