import { beforeEach, describe, expect, it, vi } from 'vitest';
import { act } from 'preact/test-utils';
import '../directives';
import { hydrateRegions } from '../hydration';
import { connectReactElement } from '../react-elements';
import { store } from '../store';

describe( 'React islands', () => {
	const stopped = vi.fn();
	const { state } = store( 'test/react', {
		state: { label: 'updated' },
		callbacks: { init: () => stopped },
	} );

	beforeEach( () => {
		stopped.mockClear();
		state.label = 'updated';
	} );

	it( 'stay as they are in interactive regions', async () => {
		document.body.innerHTML =
			'<div data-wp-interactive="test/react">before' +
			'<!--wp-react:a--><p>a<!-- -->b</p><!--$--><i data-wp-text="state.label">React</i><!--/$-->' +
			'<!--wp-react:b--><u></u><!--/&--><!--/wp-react:b-->' +
			'<b data-wp-interactive="test/react"><s data-wp-text="state.label"></s></b>' +
			'<!--/&--><!--/wp-react:a-->' +
			'after<!-- other --><em data-wp-text="state.label"></em></div>';
		const region = document.body.firstElementChild!;
		const paragraph = region.querySelector( 'p' )!;
		const inside = region.innerHTML.match(
			/<!--wp-react:a.*wp-react:a-->/
		)![ 0 ];

		await act( hydrateRegions );
		expect( region.innerHTML ).toBe(
			`before${ inside }after<em data-wp-text="state.label">updated</em>`
		);
		expect( region.querySelector( 'p' ) ).toBe( paragraph );

		await act( () => {
			state.label = 'again';
		} );
		expect( region.innerHTML ).toBe(
			`before${ inside }after<em data-wp-text="state.label">again</em>`
		);
	} );

	it( 'can have elements with directives, which inherit from those around', async () => {
		document.body.innerHTML =
			`<div data-wp-interactive="test/react" data-wp-context='{"text":"outer"}'>` +
			'<!--wp-react:a--><b data-wp-init="callbacks.init"><s data-wp-text="context.text"></s><u>React</u></b><!--/wp-react:a--></div>' +
			'<!--wp-react:c--><i data-wp-text="state.label"></i><!--/wp-react:c-->';
		const element = document.querySelector( 'b' )!;
		const component = element.querySelector( 'u' )!;
		const prepare = () => {
			component.before( document.createComment( 'wp-react:' ) );
			component.after( document.createComment( '/wp-react:' ) );
		};

		let stop = () => {};
		await act( async () => {
			await hydrateRegions();
			stop = connectReactElement( element, prepare );
			// There is nothing around this one that says what it belongs to.
			connectReactElement( document.querySelector( 'i' )!, () => {} );
		} );
		expect( element.querySelector( 's' )! ).toHaveTextContent( 'outer' );
		expect( document.querySelector( 'i' )! ).toBeEmptyDOMElement();
		expect( element.querySelector( 'u' ) ).toBe( component );
		expect( stopped ).not.toHaveBeenCalled();

		await act( () => stop() );
		expect( stopped ).toHaveBeenCalledTimes( 1 );
		expect( element.isConnected ).toBe( true );
		expect( component.parentNode ).toBe( element );
	} );
} );
