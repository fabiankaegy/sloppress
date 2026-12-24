import { describe, expect, it } from 'vitest';
import { act } from 'preact/test-utils';
import '../directives';
import { hydrateRegions } from '../hydration';
import { store } from '../store';

describe( 'React islands', () => {
	it( 'stay as they are in interactive regions', async () => {
		const { state } = store( 'test/react', {
			state: { label: 'updated' },
		} );
		document.body.innerHTML =
			'<div data-wp-interactive="test/react">before' +
			'<!--wp-react:a--><p>a<!-- -->b</p><!--$--><i data-wp-text="state.label">React</i><!--/$-->' +
			'<!--wp-react:b--><u></u><!--/&--><!--/wp-react:b-->' +
			'<b data-wp-interactive="test/react"><s data-wp-text="state.label"></s></b>' +
			'<!--/&--><!--/wp-react:a-->' +
			'after<!-- other --><em data-wp-text="state.label"></em></div>';
		const region = document.body.firstElementChild!;
		const paragraph = region.querySelector( 'p' )!;
		const inside = region.innerHTML.match( /<!--wp-react:a.*?<b/ )![ 0 ];

		await act( hydrateRegions );
		expect( region.innerHTML ).toContain( `before${ inside }` );
		expect( region.innerHTML ).toContain(
			'<!--/wp-react:a-->after<em data-wp-text="state.label">updated</em>'
		);
		expect( region.querySelector( 'p' ) ).toBe( paragraph );
		// An interactive block in a React component is a region of its own.
		expect( region.querySelector( 's' )! ).toHaveTextContent( 'updated' );

		await act( () => {
			state.label = 'again';
		} );
		expect( region.querySelector( 'em' )! ).toHaveTextContent( 'again' );
		expect( region.innerHTML ).toContain( `before${ inside }` );
	} );
} );
