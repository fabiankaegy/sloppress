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

	it( 'have the order of the server, also when the page has another one', async () => {
		const getHead = ( ...names: string[] ) =>
			names
				.map(
					( name ) =>
						`<style data-test>body { --test-${ name }: 1; --test-last: ${ name }; }</style>`
				)
				.join( '' );
		const getOrder = ( styles: Element[] ) =>
			Array.from( document.querySelectorAll( '[data-test]' ) )
				.filter( ( style ) => styles.includes( style ) )
				.map(
					( style ) => /last: (\w+)/.exec( style.textContent! )![ 1 ]
				);
		document.head.insertAdjacentHTML(
			'beforeend',
			getHead( 'app', 'core', 'plugin' )
		);
		const first = rememberStyles();
		document.head.insertAdjacentHTML(
			'beforeend',
			'<style data-test>body { --test-script: 1; }</style>'
		);

		// The app is after the others here, and there is something new before all of them.
		const second = await preloadStyles(
			parse( getHead( 'new', 'core', 'plugin', 'app' ) )
		);
		expect( getVariable( '--test-last' ) ).toBe( 'plugin' );
		showStyles( second );
		expect( getOrder( second ) ).toEqual( [
			'new',
			'core',
			'plugin',
			'app',
		] );
		expect( getVariable( '--test-last' ) ).toBe( 'app' );
		// What a script added is still after them.
		expect(
			document.head.querySelector( '[data-test]:last-of-type' )!
		).toHaveTextContent( /\-\-test\-script/ );

		// Both orders are in the page now, so nothing has to be added.
		const count = document.querySelectorAll( 'style' ).length;
		const third = await preloadStyles(
			parse( getHead( 'app', 'core', 'plugin' ) )
		);
		showStyles( third );
		expect( getOrder( third ) ).toEqual( [ 'app', 'core', 'plugin' ] );
		expect( getVariable( '--test-last' ) ).toBe( 'plugin' );
		expect( document.querySelectorAll( 'style' ) ).toHaveLength( count );
		expect( first ).toEqual( expect.arrayContaining( third ) );
	} );

	it( 'come back when a script has removed one', async () => {
		const html = '<style data-test>body { --test-removed: 1; }</style>';
		document.head.insertAdjacentHTML( 'beforeend', html );
		rememberStyles();
		document.querySelector( '[data-test]' )!.remove();

		showStyles( await preloadStyles( parse( html ) ) );
		expect( getVariable( '--test-removed' ) ).toBe( '1' );
	} );
} );
