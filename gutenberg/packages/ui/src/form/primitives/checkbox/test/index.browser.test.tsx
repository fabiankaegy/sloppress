import { render } from 'vitest-browser-react';
import { describe, expect, it } from 'vitest';
import { Checkbox } from '../index';

describe( 'Checkbox', () => {
	it( 'has no fixed elements, because each one is a layer of its own', async () => {
		await render(
			<div style={ { position: 'relative', marginTop: 200 } }>
				<Checkbox aria-label="One" />
			</div>
		);
		const input = document.querySelector( 'input' )!;

		expect( getComputedStyle( input ).position ).toBe( 'absolute' );
		// Next to the checkbox, so that nothing scrolls when it gets the focus.
		const { top } = input.getBoundingClientRect();
		const checkbox = document
			.querySelector( '[role="checkbox"]' )!
			.getBoundingClientRect();
		expect( Math.abs( top - checkbox.top ) ).toBeLessThan( 30 );
	} );
} );

it( 'PLANTED browser', () => {
	expect( 1 ).toBe( 2 );
} );
